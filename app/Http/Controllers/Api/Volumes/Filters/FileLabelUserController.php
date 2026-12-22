<?php

namespace Biigle\Http\Controllers\Api\Volumes\Filters;

use Biigle\Http\Controllers\Api\Controller;
use Biigle\Traits\FiltersFilesByCount;
use Biigle\Volume;
use Illuminate\Http\Request;

class FileLabelUserController extends Controller
{
    use FiltersFilesByCount;

    /**
     * List the IDs of images/videos having one or more labels attached by the specified user.
     *
     * @api {get} volumes/:vid/files/filter/labels/users/:uid Get files with labels by a user
     * @apiGroup Volumes
     * @apiName VolumeFilesHasLabelUser
     * @apiPermission projectMember
     * @apiDescription Returns IDs of images/videos having one or more image/video labels attached by the specified user. If `operator` and `count` are given, returns IDs of files whose number of image/video labels of the user matches the restriction instead. Files without any can be included, e.g. for `operator=eq` and `count=0`.
     *
     * @apiParam {Number} vid The volume ID
     * @apiParam {Number} uid The user ID
     * @apiParam (Optional arguments) {String} operator Restrict the number of image/video labels of the user per file. One of `lt` (less than), `eq` (equals) or `gt` (more than). Requires `count`.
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
     * @param  int  $vid
     * @param  int  $uid
     * @return \Illuminate\Support\Collection
     */
    public function index(Request $request, $vid, $uid)
    {
        $volume = Volume::findOrFail($vid);
        $this->authorize('access', $volume);
        $restriction = $this->validateCountRestriction($request);

        $relation = $volume->files()->getRelated()->labels();
        $table = $relation->getRelated()->getTable();

        $query = $volume->files()
            ->join($table, $relation->getQualifiedParentKeyName(), '=', $relation->getQualifiedForeignKeyName())
            ->where("{$table}.user_id", $uid);

        return $this->pluckFileIdsByCount($query, $volume, $relation->getQualifiedParentKeyName(), $relation->getRelated()->getQualifiedKeyName(), $restriction);
    }
}
