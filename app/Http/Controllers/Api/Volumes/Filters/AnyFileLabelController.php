<?php

namespace Biigle\Http\Controllers\Api\Volumes\Filters;

use Biigle\Http\Controllers\Api\Controller;
use Biigle\Traits\FiltersFilesByCount;
use Biigle\Volume;
use Illuminate\Http\Request;

class AnyFileLabelController extends Controller
{
    use FiltersFilesByCount;

    /**
     * List the IDs of images/videos having one or more labels attached.
     *
     * @api {get} volumes/:id/files/filter/labels Get files with image labels
     * @apiGroup Volumes
     * @apiName VolumeFilesHasFileLabels
     * @apiPermission projectMember
     * @apiDescription Returns IDs of images/videos having one or more image/video labels attached. If `operator` and `count` are given, returns IDs of files whose number of image/video labels matches the restriction instead. Files without any can be included, e.g. for `operator=eq` and `count=0`.
     *
     * @apiParam {Number} id The volume ID
     * @apiParam (Optional arguments) {String} operator Restrict the number of image/video labels per file. One of `lt` (less than), `eq` (equals) or `gt` (more than). Requires `count`.
     * @apiParam (Optional arguments) {Number} count Number of image/video labels to compare with `operator`. Must be an integer of at least 1 for `lt` and at least 0 otherwise. Requires `operator`.
     *
     * @apiParamExample {String} Request example:
     * operator: gt
     * count: 2
     *
     * @apiSuccessExample {json} Success response:
     * [1, 5, 6]
     *
     * @param Request $request
     * @param  int  $id
     * @return \Illuminate\Support\Collection
     */
    public function index(Request $request, $id)
    {
        $volume = Volume::findOrFail($id);
        $this->authorize('access', $volume);
        $restriction = $this->validateCountRestriction($request);

        if (is_null($restriction)) {
            return $volume->files()->has('labels')->pluck('id');
        }

        $relation = $volume->files()->getRelated()->labels();
        $fileKey = $relation->getQualifiedParentKeyName();
        $query = $volume->files()
            ->join($relation->getRelated()->getTable(), $fileKey, '=', $relation->getQualifiedForeignKeyName());

        return $this->pluckFileIdsByCount($query, $volume, $fileKey, $relation->getRelated()->getQualifiedKeyName(), $restriction);
    }
}
