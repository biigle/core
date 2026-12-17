<?php

namespace Biigle;

use Biigle\Enums\ExportType;
use Biigle\Services\Export\LabelTreeExport;
use Biigle\Services\Export\UserExport;
use Biigle\Services\Export\VolumeExport;
use File;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use SplFileInfo;
use Storage;

class ExportFile extends Model
{
    protected static function booted(): void
    {
        static::deleted(fn (ExportFile $export) => $export->deleteFile());
    }

    protected function casts(): array
    {
        return [
            'user_id' => 'int',
            'type' => ExportType::class,
            'entity_ids' => 'array',
            'ready_at' => 'datetime',
        ];
    }

    /**
     * The user that requested the export.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getGenerator(): \Biigle\Services\Export\Export
    {
        return match ($this->type) {
            ExportType::VOLUMES => new VolumeExport($this->entity_ids),
            ExportType::LABEL_TREES => new LabelTreeExport($this->entity_ids),
            ExportType::USERS => new UserExport($this->entity_ids),
        };
    }

    public function getTypeName(): string
    {
        return $this->type->name();
    }

    public function getDownloadFilename(): string
    {
        return $this->type->filename();
    }

    /**
     * Generate the archive file for this export.
     */
    public function generate(): void
    {
        $path = $this->getGenerator()->getArchive();
        try {
            Storage::disk(config('sync.export_storage_disk'))
                ->putFileAs('', new SplFileInfo($path), $this->getStorageFilename());
        } finally {
            File::delete($path);
        }
    }

    public function deleteFile(): void
    {
        Storage::disk(config('sync.export_storage_disk'))
            ->delete($this->getStorageFilename());
    }

    public function getStorageFilename(): string
    {
        return "{$this->id}.zip";
    }
}
