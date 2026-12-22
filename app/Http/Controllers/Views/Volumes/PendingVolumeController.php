<?php

namespace Biigle\Http\Controllers\Views\Volumes;

use Biigle\Enums\MediaType;
use Biigle\Enums\Role;
use Biigle\Http\Controllers\Views\Controller;
use Biigle\LabelTree;
use Biigle\Modules\UserDisks\UserDisk;
use Biigle\Modules\UserStorage\UserStorageServiceProvider;
use Biigle\PendingVolume;
use Biigle\Project;
use Biigle\User;
use Biigle\Volume;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PendingVolumeController extends Controller
{
    /**
     * Shows the pending volume page to continue/finish a new volume.
     *
     * @param Request $request
     */
    public function show(Request $request)
    {
        $pv = PendingVolume::with('project')->findOrFail($request->route('id'));
        $this->authorize('access', $pv);

        // If the volume was already created, we have to redirect to one of the subsequent
        // steps.
        if (!is_null($pv->volume_id)) {
            if ($pv->import_annotations && empty($pv->only_annotation_labels) && empty($pv->only_file_labels) && empty($pv->label_map) && empty($pv->user_map)) {
                $redirect = redirect()->route('pending-volume-annotation-labels', $pv->id);
            } elseif ($pv->import_file_labels && empty($pv->only_file_labels) && empty($pv->label_map) && empty($pv->user_map)) {
                $redirect = redirect()->route('pending-volume-file-labels', $pv->id);
            } elseif (empty($pv->label_map) && empty($pv->user_map)) {
                $redirect = redirect()->route('pending-volume-label-map', $pv->id);
            } else {
                $redirect = redirect()->route('pending-volume-user-map', $pv->id);
            }

            return $redirect
                ->with('message', 'This is a pending volume that you did not finish before.')
                ->with('messageType', 'info');
        }

        $disks = collect([]);
        $user = $request->user();

        if ($user->can('sudo')) {
            $disks = $disks->concat(config('volumes.admin_storage_disks'));
        } elseif ($user->role === Role::EDITOR || $user->role === Role::ADMIN) {
            // Also check admin role because admins could have disabled their sudo mode.
            $disks = $disks->concat(config('volumes.editor_storage_disks'));
        }

        // Limit to disks that actually exist.
        $disks = $disks->intersect(array_keys(config('filesystems.disks')))->values();

        // Use the disk keys as names, too. UserDisks can have different names
        // (see below).
        $disks = $disks->combine($disks)->map(fn ($name) => ucfirst($name));

        if (class_exists(UserDisk::class)) {
            $userDisks = UserDisk::where('user_id', $user->id)
                ->pluck('name', 'id')
                ->mapWithKeys(fn ($name, $id) => ["disk-{$id}" => $name]);

            $disks = $disks->merge($userDisks);
        }

        $offlineMode = config('biigle.offline_mode');

        if (class_exists(UserStorageServiceProvider::class)) {
            $userDisk = "user-{$user->id}";
        } else {
            $userDisk = null;
        }

        $isImageMediaType = $pv->media_type === MediaType::IMAGE;
        $mediaType = $isImageMediaType ? 'image' : 'video';

        $metadata = null;
        $oldName = '';
        $oldUrl = '';
        $oldHandle = '';
        if ($pv->hasMetadata()) {
            $metadata = $pv->getMetadata();
            $oldName = $metadata->name;
            $oldUrl = $metadata->url;
            $oldHandle = $metadata->handle;
        }

        $oldName = old('name', $oldName);
        $oldUrl = old('url', $oldUrl);
        $oldHandle = old('handle', $oldHandle);

        $filenamesFromMeta = false;
        if ($filenames = old('files')) {
            // Keep quotes because they are required for filenames with commas.
            $filenames = str_replace(["\r", "\n"], '', old('files'));
        } elseif ($metadata) {
            $filenames = Volume::joinFilesQueryString(
                $metadata->getFiles()->pluck('name')->all()
            );
            $filenamesFromMeta = !empty($filenames);
        }

        $hasAnnotations = $metadata && $metadata->hasAnnotations();
        $hasFileLabels = $metadata && $metadata->hasFileLabels();

        return view('volumes.create.step2', [
            'pv' => $pv,
            'project' => $pv->project,
            'disks' => $disks,
            'hasDisks' => $disks->isNotEmpty(),
            'filenames' => $filenames,
            'offlineMode' => $offlineMode,
            'userDisk' => $userDisk,
            'mediaType' => $mediaType,
            'isImageMediaType' => $isImageMediaType,
            'oldName' => $oldName,
            'oldUrl' => $oldUrl,
            'oldHandle' => $oldHandle,
            'filenamesFromMeta' => $filenamesFromMeta,
            'hasAnnotations' => $hasAnnotations,
            'hasFileLabels' => $hasFileLabels,
        ]);
    }

    /**
     * Show the form to select labels of metadata annotations to import.
     *
     * @param Request $request
     */
    public function showAnnotationLabels(Request $request)
    {
        $pv = PendingVolume::findOrFail($request->route('id'));
        $this->authorize('update', $pv);

        if (is_null($pv->volume_id)) {
            return redirect()->route('pending-volume', $pv->id);
        }

        if (!$pv->hasMetadata()) {
            abort(Response::HTTP_NOT_FOUND);
        }

        $metadata = $pv->getMetadata();

        if (!$metadata->hasAnnotations()) {
            abort(Response::HTTP_NOT_FOUND);
        }

        // Use values() for a more compact JSON representation.
        $labels = collect($metadata->getAnnotationLabels())->values();

        return view('volumes.create.annotationLabels', [
            'pv' => $pv,
            'labels' => $labels,
            'enforcedGuidelineProjects' => $this->getEnforcedGuidelineProjects($request->user(), $pv),
        ]);
    }

    /**
     * Show the form to select labels of metadata file labels to import.
     *
     * @param Request $request
     */
    public function showFileLabels(Request $request)
    {
        $pv = PendingVolume::findOrFail($request->route('id'));
        $this->authorize('update', $pv);

        if (is_null($pv->volume_id)) {
            return redirect()->route('pending-volume', $pv->id);
        }

        if (!$pv->hasMetadata()) {
            abort(Response::HTTP_NOT_FOUND);
        }

        $metadata = $pv->getMetadata();

        if (!$metadata->hasFileLabels()) {
            abort(Response::HTTP_NOT_FOUND);
        }

        // Use values() for a more compact JSON representation.
        $labels = collect($metadata->getFileLabels())->values();

        return view('volumes.create.fileLabels', [
            'pv' => $pv,
            'labels' => $labels,
            'enforcedGuidelineProjects' => $this->getEnforcedGuidelineProjects($request->user(), $pv),
        ]);
    }

    /**
     * Show the form to select the label map for the metadata import.
     *
     * @param Request $request
     */
    public function showLabelMap(Request $request)
    {
        $pv = PendingVolume::findOrFail($request->route('id'));
        $this->authorize('update', $pv);

        if (is_null($pv->volume_id)) {
            return redirect()->route('pending-volume', $pv->id);
        }

        if (!$pv->hasMetadata()) {
            abort(Response::HTTP_NOT_FOUND);
        }

        $metadata = $pv->getMetadata();

        $onlyLabels = ($pv->only_annotation_labels ?? []) + ($pv->only_file_labels ?? []);
        $labelMap = collect($metadata->getMatchingLabels(onlyLabels: $onlyLabels));

        if ($labelMap->isEmpty()) {
            abort(Response::HTTP_NOT_FOUND);
        }

        // Merge with previously selected map on error.
        $oldMap = collect(old('label_map', []))->map(fn ($v) => intval($v));
        $labelMap = $oldMap->union($labelMap);

        $labels = [];

        if ($pv->import_file_labels) {
            $labels += $metadata->getFileLabels($pv->only_file_labels);
        }

        if ($pv->import_annotations) {
            $labels += $metadata->getAnnotationLabels($pv->only_annotation_labels);
        }

        $labels = collect($labels)->values();

        $project = $pv->project;

        // These label trees are required to display the pre-mapped labels.
        $labelTrees =
            LabelTree::whereIn(
                'id',
                fn ($query) =>
                $query->select('label_tree_id')
                    ->from('labels')
                    ->whereIn('id', $labelMap->values()->unique()->filter())
            )->get()->keyBy('id');

        // These trees can also be used for manual mapping.
        $labelTrees = $labelTrees->union($project->labelTrees->keyBy('id'))->values();

        $labelTrees->load('labels');

        // Hide attributes for a more compact JSON representation.
        $labelTrees->each(function ($tree) {
            $tree->makeHidden(['visibility', 'created_at', 'updated_at']);
            $tree->labels->each(function ($label) {
                $label->makeHidden(['source_id', 'label_source_id', 'label_tree_id', 'parent_id']);
            });
        });

        return view('volumes.create.labelMap', [
            'pv' => $pv,
            'labelMap' => $labelMap,
            'labels' => $labels,
            'labelTrees' => $labelTrees,
        ]);
    }

    /**
     * Show the form to select the user map for the metadata import.
     *
     * @param Request $request
     */
    public function showUserMap(Request $request)
    {
        $pv = PendingVolume::findOrFail($request->route('id'));
        $this->authorize('update', $pv);

        if (is_null($pv->volume_id)) {
            return redirect()->route('pending-volume', $pv->id);
        }

        if (!$pv->hasMetadata()) {
            abort(Response::HTTP_NOT_FOUND);
        }

        $metadata = $pv->getMetadata();

        $onlyLabels = ($pv->only_annotation_labels ?? []) + ($pv->only_file_labels ?? []);
        $userMap = collect($metadata->getMatchingUsers(onlyLabels: $onlyLabels));

        if ($userMap->isEmpty()) {
            abort(Response::HTTP_NOT_FOUND);
        }

        // Merge with previously selected map on error.
        $oldMap = collect(old('user_map', []))->map(fn ($v) => intval($v));
        $userMap = $oldMap->union($userMap);

        $users = collect($metadata->getUsers($onlyLabels))
            ->values()
            ->pluck('name', 'id');

        return view('volumes.create.userMap', [
            'pv' => $pv,
            'userMap' => $userMap,
            'users' => $users,
        ]);
    }

    /**
     * Show the view to finish the metadata import.
     *
     * @param Request $request
     */
    public function showFinish(Request $request)
    {
        $pv = PendingVolume::findOrFail($request->route('id'));
        $this->authorize('update', $pv);

        if (is_null($pv->volume_id)) {
            return redirect()->route('pending-volume', $pv->id);
        }

        if (!$pv->hasMetadata()) {
            abort(Response::HTTP_NOT_FOUND);
        }

        $metadata = $pv->getMetadata();

        if (empty($metadata->getUsers())) {
            abort(Response::HTTP_NOT_FOUND);
        }

        $onlyLabels = ($pv->only_annotation_labels ?? []) + ($pv->only_file_labels ?? []);

        $labelMap = $metadata->getMatchingLabels($pv->label_map, $onlyLabels);
        $labelMapOk = !empty($labelMap) && array_search(null, $labelMap) === false;

        $userMap = $metadata->getMatchingUsers($pv->user_map, $onlyLabels);
        $userMapOk = !empty($userMap) && array_search(null, $userMap) === false;

        return view('volumes.create.finish', [
            'pv' => $pv,
            'labelMapOk' => $labelMapOk,
            'userMapOk' => $userMapOk,
        ]);
    }

    /**
     * Get the names of the projects of the volume that have an enforced annotation
     * guideline. The metadata import is exempt from the guideline (users are only
     * notified).
     *
     * All projects are checked (not only the project of the pending volume) because
     * metadata can also be imported for an existing volume that belongs to multiple
     * projects. Only projects of the user are checked (unless global admin) to not
     * reveal other project names.
     *
     * @param User $user
     * @param PendingVolume $pv
     *
     * @return \Illuminate\Support\Collection<int, string>
     */
    protected function getEnforcedGuidelineProjects(User $user, PendingVolume $pv)
    {
        if ($user->can('sudo')) {
            $query = $pv->volume->projects();
        } else {
            $query = Project::inCommon($user, $pv->volume_id);
        }

        return $query
            ->whereHas('annotationGuideline', fn ($query) => $query->where('enforced', true))
            ->orderBy('name')
            ->pluck('name');
    }
}
