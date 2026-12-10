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
    * Validate icon availability for the tree's effective name.
     *
    * Version trees inherit their icon from the master and therefore do not
    * participate in icon uniqueness. Assign an available icon if the master
    * has none, and report conflicts as validation errors before saving. The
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
            $externalIcons = LabelTree::where('name', $name)
                ->whereNull('version_id')
                ->where('id', '!=', $this->tree->id)
                ->pluck('icon_name')
                ->filter()
                ->all();
            $availableIcons = array_values(array_diff(config('label-trees.icons'), $externalIcons));
            $iconName = $this->input('icon_name', $this->tree->icon_name);

            if (is_null($iconName)) {
                if (count($availableIcons) === 0) {
                    $validator->errors()->add('icon_name', 'No unused icons remain for this name. Choose a different name for the label tree.');
                    return;
                }

                $iconName = $availableIcons[array_rand($availableIcons)];
                $this->merge(['icon_name' => $iconName]);
            }

            if (in_array($iconName, $externalIcons, true)) {
                $message = count($availableIcons) === 0
                    ? 'No unused icons remain for this name. Choose a different name for the label tree.'
                    : 'This icon is already used by a label tree with this name.';
                $validator->errors()->add('icon_name', $message);
            }
        });
    }
}
