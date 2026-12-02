<?php

namespace Biigle\Http\Requests;

use Biigle\Enums\Visibility;
use Biigle\LabelTree;
use Biigle\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLabelTree extends FormRequest
{
    /**
     * The project to which the new label tree should be attached (if any).
     *
     * @var Project|null
     */
    public $project;

    /**
     * The upstream label tree that should be forked (if any)
     *
     * @var LabelTree|null
     */
    public $upstreamLabelTree;

    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return $this->user()->can('create', LabelTree::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'name' => 'required|max:256',
            'icon_name' => ['sometimes', 'required', Rule::in(config('label-trees.icons'))],
            'visibility' => ['required', 'integer', Rule::enum(Visibility::class)],
            'project_id' => 'integer|exists:projects,id',
            'upstream_label_tree_id' => 'integer|exists:label_trees,id',
        ];
    }

    /**
     * Configure the validator instance.
     *
     * @param  \Illuminate\Validation\Validator  $validator
     * @return void
     */
    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            // Only run these checks if all other validation rules passed.
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($this->filled('project_id')) {
                $this->project = Project::find($this->input('project_id'));

                if (!$this->project || !$this->user()->can('update', $this->project)) {
                    $validator->errors()->add('project_id', 'You have no permission to create a label tree for this project.');
                }
            }

            if ($this->filled('upstream_label_tree_id')) {
                $this->upstreamLabelTree = LabelTree::find($this->input('upstream_label_tree_id'));

                if (!$this->upstreamLabelTree || !$this->user()->can('access', $this->upstreamLabelTree)) {
                    $validator->errors()->add('upstream_label_tree_id', 'You have no permission to fork this label tree.');
                }
            }

            $iconName = $this->input('icon_name');
            $availableIcons = LabelTree::availableIconNames($this->input('name'));

            if (is_null($iconName)) {
                if ($this->upstreamLabelTree) {
                    $availableIcons = array_values(array_diff($availableIcons, [$this->upstreamLabelTree->icon_name]));
                }

                if (count($availableIcons) === 0) {
                    $validator->errors()->add('icon_name', 'No unused icons remain for this name. Choose a different name for the label tree.');
                    return;
                }

                $iconName = $availableIcons[array_rand($availableIcons)];
                $this->merge(['icon_name' => $iconName]);
            }

            if ($this->upstreamLabelTree && $iconName === $this->upstreamLabelTree->icon_name) {
                $validator->errors()->add('icon_name', 'Choose a different icon than the source label tree.');
                return;
            }

            if (LabelTree::where('name', $this->input('name'))->where('icon_name', $iconName)->exists()) {
                $message = count(LabelTree::availableIconNames($this->input('name'))) === 0
                    ? 'No unused icons remain for this name. Choose a different name for the label tree.'
                    : 'This icon is already used by a label tree with this name.';
                $validator->errors()->add('icon_name', $message);
            }
        });
    }
}
