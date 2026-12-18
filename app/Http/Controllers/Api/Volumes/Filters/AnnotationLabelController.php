<?php

namespace Biigle\Http\Controllers\Api\Volumes\Filters;

use Biigle\Http\Controllers\Api\Controller;
use Biigle\ImageAnnotation;
use Biigle\Traits\FiltersFilesByCount;
use Biigle\VideoAnnotation;
use Biigle\Volume;
use Illuminate\Http\Request;

class AnnotationLabelController extends Controller
{
    use FiltersFilesByCount;

    /**
     * List the IDs of files having one or more annotations with the specified label.
     *
     * @api {get} volumes/:tid/files/filter/annotation-label/:lid Get files with a label
     * @apiGroup Volumes
     * @apiName VolumeFilesHasLabel
     * @apiPermission projectMember
     * @apiDescription Returns IDs of files having one or more annotations with the specified label. If `operator` and `count` are given, returns IDs of files whose number of annotations with the label matches the restriction instead. Files without any can be included, e.g. for `operator=eq` and `count=0`. If there is an active annotation session, annotations hidden by the session are ignored.
     *
     * @apiParam {Number} tid The volume ID
     * @apiParam {Number} lid The label ID
     * @apiParam (Optional arguments) {String} operator Restrict the number of annotations with the label per file. One of `lt` (less than), `eq` (equals) or `gt` (more than). Requires `count`.
     * @apiParam (Optional arguments) {Number} count Number of annotations to compare with `operator`. Must be an integer of at least 1 for `lt` and at least 0 otherwise. Requires `operator`.
     *
     * @apiParamExample {String} Request example:
     * operator: gt
     * count: 2
     *
     * @apiSuccessExample {json} Success response:
     * [1, 5, 6]
     *
     * @param Request $request
     * @param  int  $tid
     * @param  int  $lid
     * @return \Illuminate\Support\Collection
     */
    public function index(Request $request, $tid, $lid)
    {
        $volume = Volume::findOrFail($tid);
        $this->authorize('access', $volume);
        $restriction = $this->validateCountRestriction($request);

        $session = $volume->getActiveAnnotationSession($request->user());

        if ($volume->isImageVolume()) {
            $model = new ImageAnnotation;
        } else {
            $model = new VideoAnnotation;
        }

        if ($session) {
            $query = $model::allowedBySession($session, $request->user());
        } else {
            $query = $model::getQuery();
        }

        $fileRelation = $model->file();
        $ownerKeyName = $fileRelation->getQualifiedOwnerKeyName();
        $labelsRelation = $model->labels();

        $query = $query
            ->join($labelsRelation->getRelated()->getTable(), $labelsRelation->getQualifiedParentKeyName(), '=', $labelsRelation->getQualifiedForeignKeyName())
            ->where($labelsRelation->getRelated()->label()->getQualifiedForeignKeyName(), $lid)
            ->join($fileRelation->getRelated()->getTable(), $fileRelation->getQualifiedForeignKeyName(), '=', $ownerKeyName)
            ->where($fileRelation->getRelated()->volume()->getQualifiedForeignKeyName(), $tid);

        return $this->pluckFileIdsByCount($query, $volume, $ownerKeyName, $model->getQualifiedKeyName(), $restriction);
    }
}
