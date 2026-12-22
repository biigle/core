<?php

namespace Biigle\Http\Controllers\Api\Annotations\Filters;

use Biigle\Http\Controllers\Api\Controller;
use Biigle\ImageAnnotation;
use Biigle\Traits\FiltersFilesByCount;
use Biigle\VideoAnnotation;
use Biigle\Volume;
use Illuminate\Http\Request;

class AnnotationController extends Controller
{
    use FiltersFilesByCount;

    /**
     * List the IDs of files having one or more annotations.
     *
     * @api {get} volumes/:id/files/filter/annotations Get files having annotations
     * @apiGroup Volumes
     * @apiName VolumeFilesHasAnnotation
     * @apiPermission projectMember
     * @apiDescription Returns IDs of files having one or more annotations. If `operator` and `count` are given, returns IDs of files whose number of annotations matches the restriction instead. Files without any can be included, e.g. for `operator=eq` and `count=0`. If there is an active annotation session, annotations hidden by the session are ignored.
     *
     * @apiParam {Number} id The volume ID
     * @apiParam (Optional arguments) {String} operator Restrict the number of annotations per file. One of `lt` (less than), `eq` (equals) or `gt` (more than). Requires `count`.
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
     * @param  int  $id
     * @return \Illuminate\Support\Collection<int|string, mixed>
     */
    public function index(Request $request, $id)
    {
        $volume = Volume::findOrFail($id);
        $this->authorize('access', $volume);
        $restriction = $this->validateCountRestriction($request);

        $user = $request->user();
        $session = $volume->getActiveAnnotationSession($user);

        if ($volume->isImageVolume()) {
            $model = new ImageAnnotation;
        } else {
            $model = new VideoAnnotation;
        }

        if ($session) {
            $query = $model::allowedBySession($session, $user);
        } else {
            $query = $model::getQuery();
        }

        $fileRelation = $model->file();
        $ownerKeyName = $fileRelation->getQualifiedOwnerKeyName();

        $query = $query->join($fileRelation->getRelated()->getTable(), $fileRelation->getQualifiedForeignKeyName(), '=', $ownerKeyName)
            ->where($fileRelation->getRelated()->volume()->getQualifiedForeignKeyName(), $id);

        return $this->pluckFileIdsByCount($query, $volume, $ownerKeyName, $model->getQualifiedKeyName(), $restriction);
    }
}
