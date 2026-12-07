<?php

namespace Biigle\Http\Requests;

use Biigle\Enums\Visibility;
use Biigle\LabelTree;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateLabelTree extends FormRequest
{
    /**
     * The label tree to update.
     *
     * @var LabelTree
     */
    public $tree;

    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        $this->tree = LabelTree::findOrFail($this->route('id'));

        return $this->user()->can('update', $this->tree);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'name' => 'filled|max:256',
            'icon_name' => ['sometimes', 'required', Rule::in(config('label-trees.icons'))],
            'visibility' => ['integer', Rule::enum(Visibility::class)],
        ];
    }

    /**
     * Validate icon availability for the tree's effective name and versions.
     *
     * A name change is propagated to every version, so check that the
     * resulting name and icons do not conflict with other trees or with the
     * tree's own versions. Assign an available icon if the effective icon is
     * null, and report conflicts as validation errors before saving. The
     * database constraint remains the final safeguard against concurrent
     * requests.
     *
     * @param \Illuminate\Validation\Validator $validator
     * @return void
     */
    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $name = $this->input('name', $this->tree->name);
            $versionIds = $this->tree->versions()->pluck('id');
            $versionTrees = LabelTree::whereIn('version_id', $versionIds)->get(['id', 'icon_name']);
            $relatedIds = $versionTrees->pluck('id')->push($this->tree->id)->all();
            $versionIcons = $versionTrees->pluck('icon_name')->filter()->all();
            $externalIcons = LabelTree::where('name', $name)
                ->whereNotIn('id', $relatedIds)
                ->pluck('icon_name')
                ->filter()
                ->all();
            $blockedIcons = array_values(array_unique(array_merge($versionIcons, $externalIcons)));
            $availableIcons = array_values(array_diff(config('label-trees.icons'), $blockedIcons));
            $iconName = $this->input('icon_name', $this->tree->icon_name);

            if (is_null($iconName)) {
                if (count($availableIcons) === 0) {
                    $validator->errors()->add('icon_name', 'No unused icons remain for this name. Choose a different name for the label tree.');
                    return;
                }

                $iconName = $availableIcons[array_rand($availableIcons)];
                $this->merge(['icon_name' => $iconName]);
            }

            $versionNameConflict = count(array_intersect($versionIcons, $externalIcons)) > 0;

            if ($versionNameConflict || in_array($iconName, $blockedIcons, true)) {
                if ($versionNameConflict) {
                    $message = 'This name conflicts with a label tree version. Choose a different name for the label tree.';
                } elseif (count($availableIcons) === 0) {
                    $message = 'No unused icons remain for this name. Choose a different name for the label tree.';
                } else {
                    $message = 'This icon is already used by a label tree with this name.';
                }
                $validator->errors()->add('icon_name', $message);
            }
        });
    }
}
