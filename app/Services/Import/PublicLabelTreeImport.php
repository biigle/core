<?php

namespace Biigle\Services\Import;

use Biigle\Enums\Visibility;
use Biigle\Label;
use Biigle\LabelTree;
use DB;
use Illuminate\Support\Collection;
use Ramsey\Uuid\Uuid;
use SplFileObject;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class PublicLabelTreeImport extends Import
{
    /**
     * Caches the decoded label tree import file.
     *
     * @var Collection|null
     */
    protected $importLabelTree;

    /**
     * Perform the import.
     */
    public function perform()
    {
        return DB::transaction(function () {
            $importTree = $this->getImportLabelTree();
            $tree = new LabelTree;
            $tree->name = $importTree['name'];
            $tree->icon_name = $this->getImportIconName();
            $tree->description = $importTree['description'];
            $tree->uuid = Uuid::uuid4();
            $tree->visibility = Visibility::PRIVATE;
            $tree->save();
            $this->importLabels($tree);

            return $tree;
        });
    }

    /**
     * Get the icon name from the archive and reject an existing name+icon pair.
     *
     * @return string|null
     */
    protected function getImportIconName()
    {
        $importTree = $this->getImportLabelTree();
        $icon = $importTree['icon_name'] ?? null;
        if (is_null($icon)) {
            return null;
        }

        if (!in_array($icon, LabelTree::availableIconNames($importTree['name']))) {
            throw new UnprocessableEntityHttpException("A label tree with the name '{$importTree['name']}' and icon '{$icon}' already exists. Choose a different icon.");
        }

        return $icon;
    }

    /**
     * Checks if the label tree of the import already exists.
     *
     * @return bool
     */
    public function treeExists()
    {
        $tree = $this->getImportLabelTree();

        return LabelTree::where('uuid', $tree['uuid'])->exists();
    }

    /**
     * Get the contents of the label tree import file.
     *
     * @return Collection
     */
    protected function getImportLabelTree()
    {
        if (!$this->importLabelTree) {
            $this->importLabelTree = $this->collectJson('label_tree.json');
        }

        return $this->importLabelTree;
    }

    /**
     * {@inheritdoc}
     */
    protected function expectedFiles()
    {
        return [
            'labels.csv',
            'label_tree.json',
        ];
    }

    /**
     * {@inheritdoc}
     */
    protected function validateFile($basename)
    {
        switch ($basename) {
            case 'labels.csv':
                return $this->expectColumnsInCsv('labels.csv', [
                    'id',
                    'name',
                    'parent_id',
                    'color',
                    'label_tree_id',
                    'source_id',
                ]);
            case 'label_tree.json':
                return $this->expectKeysInJson('label_tree.json', [
                    'id',
                    'name',
                    'description',
                    'uuid',
                ], false);
        }

        return parent::validateFile($basename);
    }

    /**
     * Import the labels of this import.
     *
     * @param LabelTree $tree
     */
    protected function importLabels(LabelTree $tree)
    {
        $importTree = $this->getImportLabelTree();
        $idMap = [];
        $parentIdMap = [];
        $csv = new SplFileObject("{$this->path}/labels.csv");
        $csv->fgetcsv();
        while ($line = $csv->fgetcsv()) {
            if (!is_null($line[0]) && intval($line[4]) === $importTree['id']) {
                $label = new Label;
                $label->name = $line[1];
                $label->color = $line[3];
                $label->source_id = $line[5];
                $label->label_tree_id = $tree->id;
                $label->uuid = Uuid::uuid4();
                $label->save();

                $idMap[$line[0]] = $label->id;
                if ($line[2]) {
                    $parentIdMap[$label->id] = $line[2];
                }
            }
        }

        foreach ($parentIdMap as $labelId => $oldParentId) {
            Label::where('id', $labelId)->update(['parent_id' => $idMap[$oldParentId]]);
        }
    }
}
