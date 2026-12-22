<?php

namespace Biigle\Http\Controllers\Api\Volumes\Filters;

use Biigle\Http\Controllers\Api\Controller;
use Biigle\Volume;

class FilenameController extends Controller
{
    /**
     * List the IDs of files with a filename matching the given pattern.
     *
     * @api {get} volumes/:id/files/filter/filename/:pattern Get files with matching filename
     * @apiGroup Volumes
     * @apiName VolumeFilesFilterFilename
     * @apiPermission projectMember
     *
     * @apiParam {Number} id The volume ID
     * @apiParam {String} pattern The filename pattern. May be a full filename like `abcde.jpg` or a pattern like `a*.jpg` where `*` matches any string of zero or more characters. Example: `a*.jpg` will match `abcde.jpg` as well as `a.jpg`. Example 2: `*3.jpg` will match `123.jpg` as well as `3.jpg`. Alternatively, a comma separated list of exact filenames (without wildcards) may be given, e.g. `a.jpg,b.jpg`. Filenames that contain a comma must be enclosed in double quotes, e.g. `"a,b.jpg"`. A single filename in double quotes is matched exactly, too (case-sensitive and without wildcards).
     *
     * @apiSuccessExample {json} Success response:
     * [1, 5, 6]
     *
     * @param  int  $id
     * @param  string  $pattern
     * @return \Illuminate\Support\Collection
     */
    public function index($id, $pattern)
    {
        $volume = Volume::findOrFail($id);
        $this->authorize('access', $volume);

        // Escape trailing backslashes, else there would be an error with ilike.
        $pattern = preg_replace('/\\\\$/', '\\\\\\\\', $pattern);

        // Do exact matches for multiple files or files that contain a comma in the name.
        // A single quoted filename must be handled here, too, because the quotes would
        // be matched literally otherwise.
        if (str_contains($pattern, ',') || preg_match('/^\s*".+"\s*$/', $pattern)) {
            $files = collect(Volume::parseFilesQueryString($pattern));

            return $files->chunk(1000)->flatMap(fn ($chunk)
                => $volume->files()->whereIn('filename', $chunk)->pluck('id'));
        }

        return $volume->files()
            ->where('filename', 'ilike', str_replace('*', '%', $pattern))
            ->pluck('id');
    }
}
