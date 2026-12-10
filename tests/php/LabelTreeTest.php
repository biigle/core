<?php

namespace Biigle\Tests;

use Biigle\AnnotationGuideline;
use Biigle\AnnotationGuidelineLabel;
use Biigle\Enums\Role;
use Biigle\Enums\Visibility;
use Biigle\LabelTree;
use Illuminate\Database\QueryException;
use ModelTestCase;
use Storage;

class LabelTreeTest extends ModelTestCase
{
    /**
     * The model class this class will test.
     */
    protected static $modelClass = LabelTree::class;

    public function testAttributes()
    {
        $this->assertNotNull($this->model->name);
        $this->assertNotNull($this->model->description);
        $this->assertNotNull($this->model->created_at);
        $this->assertNotNull($this->model->updated_at);
        $this->assertNotNull($this->model->uuid);
    }

    public function testNameRequired()
    {
        $this->model->name = null;
        $this->expectException(QueryException::class);
        $this->model->save();
    }

    public function testUuidRequired()
    {
        $this->model->uuid = null;
        $this->expectException(QueryException::class);
        $this->model->save();
    }

    public function testUuidUnique()
    {
        self::create(['uuid' => 'c796ccec-c746-308f-8009-9f1f68e2aa62']);
        $this->expectException(QueryException::class);
        self::create(['uuid' => 'c796ccec-c746-308f-8009-9f1f68e2aa62']);
    }

    public function testIconNameAndNameAreUniqueTogether()
    {
        $attributes = [
            'name' => 'Repeated name',
            'icon_name' => config('label-trees.icons')[0],
        ];
        self::create($attributes);

        $this->expectException(QueryException::class);
        self::create($attributes);
    }

    public function testMembers()
    {
        $user = UserTest::create();
        $this->model->members()->attach($user->id, ['role' => Role::ADMIN]);
        $this->assertNotNull($this->model->members()->find($user->id));
    }

    public function testLabels()
    {
        $this->assertFalse($this->model->labels()->exists());
        LabelTest::create(['label_tree_id' => $this->model->id]);
        $this->assertTrue($this->model->labels()->exists());
    }

    public function testCanBeDeletedImageAnnotationLabel()
    {
        $this->assertTrue($this->model->canBeDeleted());
        $label = LabelTest::create(['label_tree_id' => $this->model->id]);
        $this->assertTrue($this->model->canBeDeleted());
        ImageAnnotationLabelTest::create(['label_id' => $label->id]);
        $this->assertFalse($this->model->canBeDeleted());
    }

    public function testCanBeDeletedImageLabel()
    {
        $this->assertTrue($this->model->canBeDeleted());
        $label = LabelTest::create(['label_tree_id' => $this->model->id]);
        $this->assertTrue($this->model->canBeDeleted());
        ImageLabelTest::create(['label_id' => $label->id]);
        $this->assertFalse($this->model->canBeDeleted());
    }

    public function testCanBeDeletedVideoAnnotationLabel()
    {
        $this->assertTrue($this->model->canBeDeleted());
        $label = LabelTest::create(['label_tree_id' => $this->model->id]);
        $this->assertTrue($this->model->canBeDeleted());
        VideoAnnotationLabelTest::create(['label_id' => $label->id]);
        $this->assertFalse($this->model->canBeDeleted());
    }

    public function testCanBeDeletedVideoLabel()
    {
        $this->assertTrue($this->model->canBeDeleted());
        $label = LabelTest::create(['label_tree_id' => $this->model->id]);
        $this->assertTrue($this->model->canBeDeleted());
        VideoLabelTest::create(['label_id' => $label->id]);
        $this->assertFalse($this->model->canBeDeleted());
    }

    public function testCanBeDeletedVersionLabel()
    {
        $version = LabelTreeVersionTest::create();
        $this->model->version_id = $version->id;
        $this->model->save();
        ImageAnnotationLabelTest::create([
            'label_id' => LabelTest::create(['label_tree_id' => $this->model->id])->id,
        ]);
        $this->assertFalse($version->labelTree->canBeDeleted());
    }

    public function testAddMember()
    {
        $this->assertFalse($this->model->members()->exists());
        $this->model->addMember(UserTest::create(), Role::ADMIN);
        $this->assertSame(Role::ADMIN, $this->model->members()->first()->role);
    }

    public function testAddMemberUserExists()
    {
        $user = UserTest::create();
        $this->model->addMember($user, Role::ADMIN);
        $this->expectException(QueryException::class);
        $this->model->addMember($user, Role::ADMIN);
    }

    public function testMemberCanBeRemoved()
    {
        $editor = UserTest::create();
        $admin = UserTest::create();
        $this->model->addMember($admin, Role::ADMIN);
        $this->model->addMember($editor, Role::EDITOR);
        $this->assertFalse($this->model->memberCanBeRemoved($admin));
        $this->assertTrue($this->model->memberCanBeRemoved($editor));
        $this->model->addMember(UserTest::create(), Role::ADMIN);
        $this->assertTrue($this->model->memberCanBeRemoved($admin));
    }

    public function testUpdateMember()
    {
        $user = UserTest::create();
        $this->model->addMember($user, Role::EDITOR);
        $this->assertSame(Role::EDITOR, $this->model->members()->first()->role);
        $this->model->updateMember($user, Role::ADMIN);
        $this->assertSame(Role::ADMIN, $this->model->members()->first()->role);
    }

    public function testProjects()
    {
        // label trees without users are attached by default
        $project = ProjectTest::create();
        $this->assertNotNull($this->model->projects()->find($project->id));
    }

    public function testAuthorizedProjects()
    {
        $project = ProjectTest::create();
        $this->model->authorizedProjects()->attach($project->id);
        $this->assertNotNull($this->model->authorizedProjects()->find($project->id));
    }

    public function testPublicScope()
    {
        $public = static::create(['visibility' => Visibility::PUBLIC]);
        $private = static::create(['visibility' => Visibility::PRIVATE]);

        $ids = LabelTree::publicTrees()->pluck('id');
        $this->assertContains($public->id, $ids);
        $this->assertNotContains($private->id, $ids);
    }

    public function testPrivateScope()
    {
        $public = static::create(['visibility' => Visibility::PUBLIC]);
        $private = static::create(['visibility' => Visibility::PRIVATE]);

        $ids = LabelTree::privateTrees()->pluck('id');
        $this->assertContains($private->id, $ids);
        $this->assertNotContains($public->id, $ids);
    }

    public function testDetachUnauthorizedProjects()
    {
        $tree = self::create();
        $unauthorized = ProjectTest::create();
        $authorized = ProjectTest::create();
        // label trees without users are attached by default
        $tree->authorizedProjects()->attach($authorized->id);
        $tree->detachUnauthorizedProjects();
        $this->assertSame([$authorized->id], array_map('intval', $tree->projects()->pluck('id')->all()));
    }

    public function testDetachUnauthorizedProjectsPropagateToVersions()
    {
        $version = LabelTreeVersionTest::create();
        $this->model->version_id = $version->id;
        $this->model->save();
        // The master label tree is global and attached by default.
        $unauthorized = ProjectTest::create();
        $unauthorized->labelTrees()->attach($this->model->id);
        $authorized = ProjectTest::create();
        $authorized->labelTrees()->attach($this->model->id);
        $version->labelTree->authorizedProjects()->attach($authorized->id);
        $this->model->authorizedProjects()->attach($authorized->id);
        $version->labelTree->detachUnauthorizedProjects();
        $this->assertSame([$authorized->id], $this->model->projects()->pluck('id')->all());
    }

    public function testOrderLabelsByName()
    {
        LabelTest::create([
            'label_tree_id' => $this->model->id,
            'name' => 'z',
        ]);
        LabelTest::create([
            'label_tree_id' => $this->model->id,
            'name' => 'a',
        ]);

        $this->assertSame('a', $this->model->labels()->first()->name);
    }

    public function testScopeAccessibleBy()
    {
        $this->model->delete();
        $user = UserTest::create();
        $tree = self::create(['visibility' => Visibility::PUBLIC]);
        $tree2 = self::create(['visibility' => Visibility::PRIVATE]);
        $tree3 = self::create(['visibility' => Visibility::PRIVATE]);

        $ids = LabelTree::accessibleBy($user)->pluck('id')->toArray();
        $this->assertSame([$tree->id], $ids);

        $tree2->addMember($user, Role::EDITOR);

        $ids = LabelTree::accessibleBy($user)->pluck('id')->toArray();
        $this->assertSame([$tree->id, $tree2->id], $ids);

        $project = ProjectTest::create(['creator_id' => $user->id]);
        $project->labelTrees()->attach($tree3);

        $ids = LabelTree::accessibleBy($user)->orderBy('id')->pluck('id')->toArray();
        $this->assertEquals([$tree->id, $tree2->id, $tree3->id], $ids);

    }

    public function testScopeAccessibleByAdmin()
    {
        $user = UserTest::create(['role' => Role::ADMIN]);
        $tree = self::create(['visibility' => Visibility::PRIVATE]);

        $ids = LabelTree::accessibleBy($user)->pluck('id')->toArray();
        $this->assertContains($tree->id, $ids);
    }

    public function testVersion()
    {
        $version = LabelTreeVersionTest::create();
        $this->assertFalse($this->model->version()->exists());
        $this->model->version_id = $version->id;
        $this->assertTrue($this->model->version()->exists());
    }

    public function testVersions()
    {
        $this->assertSame(0, $this->model->versions()->count());
        $version = LabelTreeVersionTest::create(['label_tree_id' => $this->model->id]);
        $this->assertSame(1, $this->model->versions()->count());
    }

    public function testCascadeDeleteMaster()
    {
        $version = LabelTreeVersionTest::create();
        $this->model->version_id = $version->id;
        $this->model->save();
        $version->labelTree()->delete();
        $this->assertNull($version->fresh());
        $this->assertNull($this->model->fresh());
    }

    public function testRestrictDeleteMasterIfLabelIsUsed()
    {
        $version = LabelTreeVersionTest::create();
        $this->model->version_id = $version->id;
        $this->model->save();
        ImageAnnotationLabelTest::create([
            'label_id' => LabelTest::create(['label_tree_id' => $this->model->id])
        ]);
        $this->expectException(QueryException::class);
        $version->labelTree()->delete();
    }

    public function testScopeWithoutVersions()
    {
        $version = LabelTreeVersionTest::create();
        $this->model->version_id = $version->id;
        $this->model->save();
        $this->assertSame([$version->label_tree_id], LabelTree::withoutVersions()->pluck('id')->all());
    }

    public function testScopeGlobal()
    {
        $version = LabelTreeVersionTest::create();
        $this->model->version_id = $version->id;
        $this->model->save();

        $ids = LabelTree::global()->pluck('id')->all();
        $this->assertSame([$version->label_tree_id], $ids);
        $version->labelTree->addMember(UserTest::create(), Role::ADMIN);
        $this->assertFalse(LabelTree::global()->exists());
    }

    public function testGetVersionedNameAttribute()
    {
        $version = LabelTreeVersionTest::create([
            'name' => 'v1.0',
            'label_tree_id' => static::create(['name' => 'master tree'])->id
        ]);
        $this->model->name = 'versioned tree';
        $this->model->version_id = $version->id;
        $this->model->save();

        $this->assertSame('master tree', $version->labelTree->versionedName);
        $this->assertSame('versioned tree @ v1.0', $this->model->versionedName);
    }

    public function testDeleteLabelTreeDeletesGuidelineLabelReferenceImages()
    {
        config(['projects.annotation_guideline_disk' => 'annotation_storage']);
        Storage::fake('annotation_storage');

        $label = LabelTest::create(['label_tree_id' => $this->model->id]);
        $guideline = AnnotationGuideline::factory()->create();
        $pivot = AnnotationGuidelineLabel::factory()->create([
            'annotation_guideline_id' => $guideline->id,
            'label_id' => $label->id,
        ]);
        Storage::disk('annotation_storage')->put("{$guideline->id}/image.jpg", 'image');
        $pivot->update(['reference_image_path' => "{$guideline->id}/image.jpg"]);

        $this->model->delete();

        Storage::disk('annotation_storage')->assertMissing("{$guideline->id}/image.jpg");
    }

    public function testReplicateLabelsOf()
    {
        $parent = LabelTest::create(['label_tree_id' => $this->model->id]);
        $child = LabelTest::create([
            'label_tree_id' => $this->model->id,
            'parent_id' => $parent->id,
        ]);

        $tree = static::create();
        $tree->replicateLabelsOf($this->model);

        $newParent = $tree->labels()->where('name', $parent->name)->first();
        $this->assertNotNull($newParent);
        $newChild = $tree->labels()->where('name', $child->name)->first();
        $this->assertNotNull($newChild);
        $this->assertSame($newParent->id, $newChild->parent_id);
    }
}
