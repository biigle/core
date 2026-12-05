<?php

namespace Biigle\Http\Controllers\Api;

use Biigle\AnnotationGuidelineLabel;
use Biigle\Enums\Role;
use Biigle\Enums\Visibility;
use Biigle\Http\Requests\DestroyLabelTree;
use Biigle\Http\Requests\StoreLabelTree;
use Biigle\Http\Requests\UpdateLabelTree;
use Biigle\LabelTree;
use DB;
use Illuminate\Http\Request;
use Ramsey\Uuid\Uuid;

class LabelTreeController extends Controller
{
    /**
     * Shows all label trees the user has access to.
     *
     * @api {get} label-trees Get accessible label trees
     * @apiGroup Label Trees
     * @apiName IndexLabelTrees
     * @apiPermission user
     *
     * @apiSuccessExample {json} Success response:
     * [
     *    {
     *       "id": 1,
     *       "name": "Global",
     *       "icon_name": "leaf",
     *       "description": "The global label category tree.",
     *       "created_at": "2015-02-10 09:45:30",
     *       "updated_at": "2015-02-10 09:45:30"
     *    }
     * ]
     *
     * @param Request $request
     * @return \Illuminate\Database\Eloquent\Collection<int, LabelTree>
     */
    public function index(Request $request)
    {
        return LabelTree::accessibleBy($request->user())
            ->orderByDesc('id')
            ->select('id', 'name', 'icon_name', 'description', 'created_at', 'updated_at', 'version_id')
            ->with('version')
            ->get();
    }

    /**
     * Get icons that are unavailable for a label tree name.
     *
     * The client supplies the current name because it may differ from the persisted name while editing.
     * When editing, tree_id identifies the tree so it and its versions are excluded from collisions.
     *
     * @param Request $request
     * @return array{unavailable: array<int, string>}
     */
    public function iconAvailability(Request $request)
    {
        $validated = $request->validate([
            'name' => 'nullable|string|max:256',
            'tree_id' => 'nullable|integer',
        ]);

        $tree = null;
        $excludedIds = [];
        $unavailableIcons = [];

        if (isset($validated['tree_id'])) {
            $tree = LabelTree::findOrFail($validated['tree_id']);
            $this->authorize('update', $tree);

            $versions = LabelTree::whereIn('version_id', $tree->versions()->pluck('id'))
                ->get(['id', 'icon_name']);
            $excludedIds = $versions->pluck('id')->push($tree->id)->all();
            $unavailableIcons = $versions->pluck('icon_name')->filter()->all();
        } else {
            $this->authorize('create', LabelTree::class);
        }

        $name = $validated['name'] ?? '';
        if ($name !== '') {
            $unavailableIcons = array_merge(
                $unavailableIcons,
                LabelTree::where('name', $name)
                    ->when($excludedIds, fn ($query) => $query->whereNotIn('id', $excludedIds))
                    ->pluck('icon_name')
                    ->filter()
                    ->all()
            );
        }

        return [
            'unavailable' => array_values(array_intersect(
                config('label-trees.icons'),
                array_unique(array_filter($unavailableIcons))
            )),
        ];
    }

    /**
     * Shows a label tree.
     *
     * @api {get} label-trees/:id Show a label tree
     * @apiGroup Label Trees
     * @apiName ShowLabelTrees
     * @apiPermission labelTreeMemberIfPrivate
     *
     * @apiParam {Number} id The label tree ID
     *
     * @apiDescription The `role` of the members is their role in this label tree and not their global role.
     *
     * @apiSuccessExample {json} Success response:
     *
     * {
     *    "id": 1,
     *    "name": "My Label Tree",
     *    "icon_name": "leaf",
     *    "description": "My private label tree.",
     *    "visibility": 2,
     *    "created_at": "2015-02-10 09:45:30",
     *    "updated_at": "2015-02-10 09:45:30",
     *    "labels": [
     *       {
     *          "id": 1,
     *          "name": "Trash",
     *          "color": "bada55",
     *          "parent_id": null,
     *          "label_tree_id": 1,
     *          "source_id": null,
     *          "label_source_id": null
     *       }
     *    ],
     *    "members": [
     *       {
     *          "id": 1,
     *          "firstname": "Cesar",
     *          "lastname": "Beier",
     *          "role": 2
     *       }
     *    ],
     *    "version": {
     *       "id": 1,
     *       "name": "v1.0",
     *       "description": null
     *    },
     *    "versions": []
     * }
     *
     *
     * @return LabelTree
     */
    public function show($id)
    {
        $tree = LabelTree::findOrFail($id);
        $this->authorize('access', $tree);

        $tree->load(['labels', 'members', 'version', 'versions']);

        return $tree;
    }

    /**
     * Creates a new label tree.
     *
     * @api {post} label-trees Create a new label tree
     * @apiGroup Label Trees
     * @apiName StoreLabelTrees
     * @apiPermission editor
     * @apiDescription The user creating a new label tree will automatically become label tree admin.
     *
     * @apiParam (Required attributes) {String} name Name of the new label tree.
     * @apiParam (Required attributes) {Number} visibility ID of the visibility of the new label tree (public or private).
     *
     * @apiParam (Optional attributes) {String} description Description of the new label tree.
     * @apiParam (Optional attributes) {Number} project_id Target project for the new label tree. If this attribute is set and the user is an admin of the project, the new label tree will be immediately attached to this project.
     * @apiParam (Optional attributes) {Number} upstream_label_tree_id ID of a label tree to fork. All labels of the upstream label tree will be copied to the new label tree.
     * @apiParam (Optional attributes) {String} icon_name Font Awesome 5 icon name. A suitable icon is assigned automatically when omitted.
     *
     * @apiSuccessExample {json} Success response:
     *
     * {
     *    "id": 1,
     *    "name": "Global",
     *    "icon_name": "leaf",
     *    "description": "The global label category tree.",
     *    "visibility": 1,
     *    "created_at": "2015-02-10 09:45:30",
     *    "updated_at": "2015-02-10 09:45:30"
     * }
     *
     * @param StoreLabelTree $request
     * @return LabelTree|\Illuminate\Http\RedirectResponse
     */
    public function store(StoreLabelTree $request)
    {
        $tree = DB::transaction(function () use ($request) {
            $tree = new LabelTree;
            $tree->name = $request->input('name');
            $tree->icon_name = $request->input('icon_name');
            $tree->visibility = $request->input('visibility');
            $tree->description = $request->input('description');
            $tree->uuid = Uuid::uuid4();
            $tree->save();
            $tree->addMember($request->user(), Role::ADMIN);

            if (isset($request->project)) {
                $tree->projects()->attach($request->project);
                $tree->authorizedProjects()->attach($request->project);
            }

            if (isset($request->upstreamLabelTree)) {
                $tree->replicateLabelsOf($request->upstreamLabelTree);
                $tree->load('labels');
            }

            return $tree;
        });

        if ($this->isAutomatedRequest()) {
            return $tree;
        }

        return $this->fuzzyRedirect('label-trees', $tree->id)
            ->with('message', 'Label tree created.')
            ->with('messageType', 'success');
    }

    /**
     * Updates the attributes of the specified label tree.
     *
     * @api {put} label-trees/:id Update a label tree
     * @apiGroup Label Trees
     * @apiName UpdateLabelTrees
     * @apiPermission labelTreeAdmin
     * @apiDescription If the visibility is set to private, the label tree will be removed from all projects that are not authorized to use them.
     *
     * @apiParam {Number} id The label tree ID
     *
     * @apiParam (Attributes that can be updated) {String} name Name of the label tree.
     * @apiParam (Attributes that can be updated) {String} icon_name Font Awesome 5 icon name.
     * @apiParam (Attributes that can be updated) {String} description Description of the label tree.
     * @apiParam (Attributes that can be updated) {Number} visibility ID of the new visibility of the label tree (public or private).
     *
     * @param UpdateLabelTree $request
     * @return \Illuminate\Http\RedirectResponse|void
     */
    public function update(UpdateLabelTree $request)
    {
        $tree = $request->tree;
        $tree->name = $request->input('name', $tree->name);
        $tree->icon_name = $request->input('icon_name', $tree->icon_name);
        $tree->description = $request->input('description', $tree->description);
        $tree->visibility = $request->input('visibility', $tree->visibility);

        DB::transaction(function () use ($tree) {
            if ($tree->isDirty('visibility')) {
                // Propoagate the visibility change to all versions of the label tree.
                LabelTree::join('label_tree_versions', 'label_trees.version_id', '=', 'label_tree_versions.id')
                    ->where('label_tree_versions.label_tree_id', $tree->id)
                    ->update(['visibility' => $tree->visibility]);

                if ($tree->visibility === Visibility::PRIVATE) {
                    $treeIds = $tree->versions()
                        ->join('label_trees', 'label_trees.version_id', '=', 'label_tree_versions.id')
                        ->pluck('label_trees.id')
                        ->concat([$tree->id]);

                    // The labels can no longer be used in unauthorized projects. Delete
                    // the guideline labels through the model so the reference images are
                    // cleaned up, too. Select only the pivot columns because the joined
                    // table has columns with the same names. Use lazyById() because
                    // offset pagination of each() would skip rows that are deleted in
                    // the loop.
                    AnnotationGuidelineLabel::select('annotation_guideline_label.*')
                        ->join('annotation_guidelines', 'annotation_guidelines.id', '=', 'annotation_guideline_label.annotation_guideline_id')
                        ->whereIn('label_id', fn ($q) => $q->select('id')->from('labels')->whereIn('label_tree_id', $treeIds))
                        ->whereNotIn('annotation_guidelines.project_id', fn ($q) => $q->select('project_id')
                            ->from('label_tree_authorized_project')
                            ->where('label_tree_id', $tree->id))
                        ->lazyById(1000, 'annotation_guideline_label.id', 'id')
                        ->each
                        ->delete();

                    $tree->detachUnauthorizedProjects();
                }
            }

            if ($tree->isDirty('name')) {
                // Propoagate the name change to all versions of the label tree.
                LabelTree::join('label_tree_versions', 'label_trees.version_id', '=', 'label_tree_versions.id')
                    ->where('label_tree_versions.label_tree_id', $tree->id)
                    ->update(['name' => $tree->name]);
            }

            $tree->save();
        });


        if (!$this->isAutomatedRequest()) {
            return $this->fuzzyRedirect()
                ->with('saved', true)
                ->with('message', 'Label tree updated.')
                ->with('messageType', 'success');
        }
    }

    /**
     * Removes the specified label tree.
     *
     * @api {delete} label-trees/:id Delete a label tree
     * @apiGroup Label Trees
     * @apiName DestroyLabelTrees
     * @apiPermission labelTreeAdmin
     * @apiDescription A label tree cannot be deleted if it or any of its versions contain labels that are still used.
     *
     * @apiParam {Number} id The label tree ID.
     *
     * @param DestroyLabelTree $request
     * @return \Illuminate\Http\RedirectResponse|void
     */
    public function destroy(DestroyLabelTree $request)
    {
        $request->tree->delete();

        if (!$this->isAutomatedRequest()) {
            return $this->fuzzyRedirect()
                ->with('deleted', true)
                ->with('message', 'Label tree deleted.')
                ->with('messageType', 'success');
        }
    }
}
