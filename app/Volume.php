<?php

namespace Biigle;

use Biigle\Enums\MediaType;
use Biigle\Observers\VolumeObserver;
use Biigle\Traits\HasJsonAttributes;
use Biigle\Traits\HasMetadataFile;
use Cache;
use Carbon\Carbon;
use DB;
use Exception;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A volume is a collection of images. Volumes belong to one or many
 * projects.
 * @property MediaType $media_type
 */
#[Fillable(['name', 'url', 'media_type', 'handle', 'creator_id', 'metadata_file_path', 'metadata_parser'])]
#[Hidden(['pivot', 'attrs'])]
#[ObservedBy(VolumeObserver::class)]
class Volume extends Model
{
    use HasJsonAttributes, HasFactory, HasMetadataFile;

    /**
     * Regular expression that matches the supported image file extensions.
     * This regex allows optional HTTP query parameters after the file names, too.
     * Example "image.jpg?raw=1".
     * This may be required for remote images with services like Dropbox.
     *
     * @var string
     */
    const IMAGE_FILE_REGEX = '/\.(jpe?g|png|tif?f|webp)(\?.+)?$/i';

    /**
     * Regular expression that matches the supported video file extensions.
     * This regex allows optional HTTP query parameters after the file names, too.
     * Example "video.mp4?raw=1".
     * This may be required for remote files with services like Dropbox.
     *
     * @var string
     */
    const VIDEO_FILE_REGEX = '/\.(mpe?g|mp4|webm|mov)(\?.+)?$/i';

    /**
     * Number of seconds the volume thumbnails are cached.
     *
     * @var int
     */
    const THUMBNAILS_CACHE_TTL = 3600;

    /**
     * Number of volumes whose thumbnails are read from the cache at once in
     * preloadThumbnails().
     *
     * @var int
     */
    const THUMBNAILS_PRELOAD_CHUNK = 100;

    /**
     * Thumbnail URLs that were loaded with preloadThumbnails().
     *
     * @var \Illuminate\Support\Collection|null
     */
    protected $preloadedThumbnailUrls = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attrs' => 'array',
            'media_type' => MediaType::class,
        ];
    }

    /**
     * Parses a comma separated list of filenames to an array.
     *
     * Filenames that contain a comma can be enclosed in double quotes like in a CSV
     * file, e.g. `"a,b.jpg", c.jpg`.
     *
     * @param string $string
     *
     * @return array
     */
    public static function parseFilesQueryString(string $string)
    {
        $files = array_map(
            // Remove whitespace as well as enclosing '' or "".
            fn ($file) => trim($file ?? '', " \t\n\r\0\x0B'\""),
            str_getcsv($string, ',', '"', '')
        );

        return array_values(array_filter($files, fn ($file) => $file !== ''));
    }

    /**
     * Joins filenames to a comma separated list that can be parsed with
     * parseFilesQueryString().
     *
     * @param array $files
     *
     * @return string
     */
    public static function joinFilesQueryString(array $files)
    {
        $files = array_map(function ($file) {
            if (str_contains($file, ',') || str_contains($file, '"')) {
                return '"'.str_replace('"', '""', $file).'"';
            }

            return $file;
        }, $files);

        return implode(',', $files);
    }

    /**
     * Scope a query to all volumes that are accessible by a user.
     *
     * @param \Illuminate\Database\Eloquent\Builder $query
     * @param User $user
     *
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeAccessibleBy($query, User $user)
    {
        if ($user->can('sudo')) {
            return $query;
        }

        return $query->whereIn('id', fn ($query) => $query->select('project_volume.volume_id')
            ->from('project_volume')
            ->join('project_user', 'project_user.project_id', '=', 'project_volume.project_id')
            ->where('project_user.user_id', $user->id)
            ->distinct());
    }

    /**
     * The user that created the volume.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<User, $this>
     */
    public function creator()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The images belonging to this volume.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<Image, $this>
     */
    public function images()
    {
        return $this->hasMany(Image::class);
    }

    /**
     * The videos belonging to this volume.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<Video, $this>
     */
    public function videos()
    {
        return $this->hasMany(Video::class);
    }

    /**
     * The images or videos belonging to this volume.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<covariant VolumeFile, $this>
     */
    public function files()
    {
        if ($this->isImageVolume()) {
            return $this->images();
        }

        return $this->videos();
    }

    /**
     * The images belonging to this volume ordered by filename (ascending).
     *
     * @deprecated Use `orderedFiles` instead.
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<covariant VolumeFile, $this>
     */
    public function orderedImages()
    {
        return $this->orderedFiles();
    }

    /**
     * The images belonging to this volume ordered by filename (ascending).
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<covariant VolumeFile, $this>
     */
    public function orderedFiles()
    {
        return $this->files()->orderBy('filename', 'asc');
    }

    /**
     * Return a query for all users associated to this volume through projects.
     *
     * @return  \Illuminate\Database\Eloquent\Builder
     */
    public function users()
    {
        return User::whereIn('id', function ($query) {
            $query->select('user_id')
                ->distinct()
                ->from('project_user')
                ->whereIn('project_id', function ($query) {
                    $query->select('project_id')
                        ->from('project_volume')
                        ->where('volume_id', $this->id);
                });
        });
    }

    /**
     * The project(s), this volume belongs to.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsToMany<Project, $this>
     */
    public function projects()
    {
        return $this->belongsToMany(Project::class);
    }

    /**
     * The annotation sessions of this volume.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<AnnotationSession, $this>
     */
    public function annotationSessions()
    {
        return $this->hasMany(AnnotationSession::class)->with('users');
    }

    /**
     * The active annotation sessions of this volume (if any).
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne<AnnotationSession, $this>
     */
    public function activeAnnotationSession()
    {
        $now = Carbon::now();

        return $this->hasOne(AnnotationSession::class)
            ->where('starts_at', '<=', $now)
            ->where('ends_at', '>', $now)
            ->limit(1);
    }

    /**
     * Returns the active annotation session of this volume for the given user.
     *
     * An annotation session may be active for a volume but it is only also active for
     * a user, if the user belongs to the set of restricted users of the annotation
     * session.
     *
     * @param User $user
     * @return AnnotationSession|null
     */
    public function getActiveAnnotationSession(User $user)
    {
        return $this->activeAnnotationSession()
            ->whereExists(function ($query) use ($user) {
                $query->select(DB::raw(1))
                    ->from('annotation_session_user')
                    ->where('annotation_session_user.user_id', $user->id)
                    ->whereRaw('annotation_session_user.annotation_session_id = annotation_sessions.id');
            })->first();
    }

    /**
     * Check if the given annotation session is in conflict with existing ones.
     *
     * A conflict exists if the active time period of two sessions overlaps.
     *
     * @param AnnotationSession $session The annotation session to check
     *
     * @return bool
     */
    public function hasConflictingAnnotationSession(AnnotationSession $session)
    {
        return $this->annotationSessions()
            ->when($session->id, fn ($query) => $query->where('id', '!=', $session->id))
            ->where(function ($query) use ($session) {
                $query->where(function ($query) use ($session) {
                    $query->where('starts_at', '<=', $session->starts_at)
                        ->where('ends_at', '>', $session->starts_at);
                });
                $query->orWhere(function ($query) use ($session) {
                    // ends_at is exclusive so it may equal starts_at of another session
                    $query->where('starts_at', '<', $session->ends_at)
                        ->where('ends_at', '>=', $session->ends_at);
                });
                $query->orWhere(function ($query) use ($session) {
                    $query->where('starts_at', '>=', $session->starts_at)
                        ->where('ends_at', '<=', $session->ends_at);
                });
            })
            ->exists();
    }

    /**
     * Check if the images of this volume come from a remote URL.
     *
     * @return bool
     */
    public function isRemote()
    {
        return strpos($this->url, 'http') === 0;
    }

    /**
     * An image that can be used as unique thumbnail for this volume.
     *
     * @return Image|null
     */
    public function getThumbnailAttribute()
    {
        $thumbnails = $this->thumbnails;

        return $thumbnails->get(intdiv($thumbnails->count() - 1, 2));
    }

    /**
     * URL to the thumbnail image of this volume.
     *
     * @return string|null
     */
    public function getThumbnailUrlAttribute()
    {
        if (!is_null($this->preloadedThumbnailUrls)) {
            $urls = $this->preloadedThumbnailUrls;

            // Same file as in getThumbnailAttribute().
            return $urls->get(intdiv($urls->count() - 1, 2));
        }

        return $this->thumbnail?->thumbnailUrl;
    }

    /**
     * Several images or videos that can be used for the preview thumbnail of a volume.
     *
     * @return \Illuminate\Support\Collection
     */
    public function getThumbnailsAttribute()
    {
        // We can cache this for 1 hour because it's unlikely to change as long as the
        // volume exists.
        return Cache::remember(
            $this->getThumbnailsCacheKey(),
            self::THUMBNAILS_CACHE_TTL,
            fn () => $this->computeThumbnails()
        );
    }

    /**
     * Load the thumbnail URLs of many volumes with few cache reads.
     *
     * The cache entries are read in chunks with one call each. Thumbnails that are
     * not cached yet are computed and cached. Afterwards, the thumbnailUrl and
     * thumbnailsUrl attributes of the volumes don't read from the cache again. Only
     * the URLs are kept so the file models can be freed.
     *
     * @param iterable<Volume> $volumes
     */
    public static function preloadThumbnails(iterable $volumes)
    {
        foreach (collect($volumes)->chunk(self::THUMBNAILS_PRELOAD_CHUNK) as $chunk) {
            $cached = Cache::many(
                $chunk->map(fn ($volume) => $volume->getThumbnailsCacheKey())->values()->all()
            );

            foreach ($chunk as $volume) {
                $key = $volume->getThumbnailsCacheKey();
                $thumbnails = $cached[$key] ?? null;
                if (is_null($thumbnails)) {
                    $thumbnails = $volume->computeThumbnails();
                    Cache::put($key, $thumbnails, self::THUMBNAILS_CACHE_TTL);
                }

                $volume->preloadedThumbnailUrls = $thumbnails->map(fn ($file) => $file->thumbnailUrl);
            }

            unset($cached, $thumbnails);
        }
    }

    /**
     * Select the files that are used as thumbnails of this volume.
     *
     * @return \Illuminate\Support\Collection
     */
    protected function computeThumbnails()
    {
        $number = 10;
        $total = $this->files()->count();
        $query = $this->orderedFiles();
        $step = intdiv($total, $number);

        return $this->orderedFiles()
            // The query must use the row number instead of the ID because in some
            // cases no ID may be divisible by the step (e.g. if the step is even)
            // and only odd IDs are there.
            ->when($step > 1, function ($query) use ($step) {
                $tableName = $query->getModel()->getTable();
                $query->whereIn(
                    'id',
                    fn ($query) =>
                    $query->select('id')
                        ->fromSub(function ($query) use ($tableName) {
                            $query->selectRaw('id, ROW_NUMBER() OVER (ORDER BY filename ASC) as row_num')
                                ->from($tableName)
                                ->where('volume_id', $this->id);
                        }, 'numbered_files')
                        ->whereRaw("(row_num - 1) % ? = 0", [$step])
                );
            })
            ->limit($number)
            ->get();
    }

    /**
     * URLs to the thumbnail images of this volume.
     *
     * @return \Illuminate\Support\Collection
     */
    public function getThumbnailsUrlAttribute()
    {
        if (!is_null($this->preloadedThumbnailUrls)) {
            return $this->preloadedThumbnailUrls;
        }

        return $this->thumbnails->map(fn ($file) => $file->thumbnailUrl);
    }

    /**
     * Flush the cache that stores the volume thumbnail.
     */
    public function flushThumbnailCache()
    {
        $this->preloadedThumbnailUrls = null;
        Cache::forget($this->getThumbnailsCacheKey());
    }

    /**
     * Check if the volume has some images with GPS coordinates.
     *
     * @return bool
     */
    public function hasGeoInfo()
    {
        return Cache::remember($this->getGeoInfoCacheKey(), 3600, fn () => $this->images()->whereNotNull('lng')->whereNotNull('lat')->exists());
    }

    /**
     * Flush the cached information if this volume has images with GPS coordinates.
     */
    public function flushGeoInfoCache()
    {
        Cache::forget($this->getGeoInfoCacheKey());
        $this->projects->each(function ($p) {
            $p->flushGeoInfoCache();
        });
    }

    /**
     * Set the url attribute of this volume.
     */
    public function setUrlAttribute(?string $value)
    {
        // Do not trim the slashes defining the protocol/storage disk.
        if (is_string($value) && !str_ends_with($value, '://')) {
            $value = rtrim($value, '/');
        }

        return $this->attributes['url'] = $value;
    }

    /**
     * Set the creating_async attribute of this volume.
     *
     * @param bool $value
     */
    public function setCreatingAsyncAttribute($value)
    {
        $value = $value === false ? null : $value;

        return $this->setJsonAttr('creating_async', $value);
    }

    /**
     * Get the creating_async attribute of this volume.
     *
     * @return bool
     */
    public function getCreatingAsyncAttribute()
    {
        return (bool) $this->getJsonAttr('creating_async', false);
    }

    /**
     * Return the dynamic attribute for the export area.
     *
     * @return ?array
     */
    public function getExportAreaAttribute()
    {
        return $this->getJsonAttr('export_area');
    }

    /**
     * Set or update the dynamic attribute for the export area.
     */
    public function setExportAreaAttribute(?array $value)
    {
        if ($value !== null) {
            if (sizeof($value) !== 4) {
                throw new Exception('Malformed export area coordinates!');
            }

            foreach ($value as $coordinate) {
                if (!is_int($coordinate)) {
                    throw new Exception('Malformed export area coordinates!');
                }
            }
        }

        $this->setJsonAttr('export_area', $value);
    }

    /**
     * Check if the there are tiled images in this volume.
     *
     * @return bool
     */
    public function hasTiledImages()
    {
        // Cache this for a single request because it may be called lots of times.
        return Cache::store('array')->remember("volume-{$this->id}-has-tiled", 60, fn () => $this->images()->where('tiled', true)->exists());
    }

    /**
     * Specifies whether the volume is an image volume.
     *
     * @return boolean
     */
    public function isImageVolume()
    {
        return $this->media_type === MediaType::IMAGE;
    }

    /**
     * Specifies whether the volume is a video volume.
     *
     * @return boolean
     */
    public function isVideoVolume()
    {
        return $this->media_type === MediaType::VIDEO;
    }

    /**
     * {@inheritdoc}
     */
    public function getMetadataFileDisk(): string
    {
        return config('volumes.metadata_storage_disk');
    }

    /**
     * Get the cache key for volume thumbnails.
     *
     * @return string
     */
    protected function getThumbnailsCacheKey()
    {
        return "volume-thumbnails-{$this->id}";
    }

    /**
     * Get the cache key for volume geo info.
     *
     * @return string
     */
    protected function getGeoInfoCacheKey()
    {
        return "volume-{$this->id}-has-geo-info";
    }
}
