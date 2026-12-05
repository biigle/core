<?php

namespace Biigle\Tests\Http\Controllers\Api;

use ApiTestCase;
use Biigle\AnnotationGuideline;
use Biigle\AnnotationGuidelineLabel;
use Biigle\Enums\Role;
use Biigle\Enums\Visibility;
use Biigle\LabelTree;
use Biigle\Tests\ImageAnnotationLabelTest;
use Biigle\Tests\LabelTest;
use Biigle\Tests\LabelTreeTest;
use Biigle\Tests\LabelTreeVersionTest;
use Biigle\Tests\ProjectTest;
use Cache;
use Storage;

class LabelTreeControllerTest extends ApiTestCase
{
    public function testIndex()
    {
        $this->doTestApiRoute('GET', '/api/v1/label-trees');

        $this->beUser();
        $tree = $this->labelTree();
        $this->get('/api/v1/label-trees')->assertJsonFragment([[
            'id' => $tree->id,
            'name' => $tree->name,
            'icon_name' => $tree->icon_name,
            'description' => $tree->description,
            'created_at' => $tree->created_at->toJson(),
            'updated_at' => $tree->updated_at->toJson(),
            'version' => null,
        ]]);
    }

    public function testIndexPrivate()
    {
        $tree = $this->labelTree();
        $tree->visibility = Visibility::PRIVATE;
        $tree->save();

        $this->beUser();
        $this->get('/api/v1/label-trees')->assertExactJson([]);
        $this->beGlobalAdmin();
        $this->get('/api/v1/label-trees')->assertJsonFragment([[
            'id' => $tree->id,
            'name' => $tree->name,
            'icon_name' => $tree->icon_name,
            'description' => $tree->description,
            'created_at' => $tree->created_at->toJson(),
            'updated_at' => $tree->updated_at->toJson(),
            'version' => null,
        ]]);
    }

    public function testIndexVersion()
    {
        $this->doTestApiRoute('GET', '/api/v1/label-trees');

        $this->beUser();
        $version = LabelTreeVersionTest::create();
        $tree = $this->labelTree();
        $tree->version_id = $version->id;
        $tree->save();
        $this->get('/api/v1/label-trees')->assertJsonFragment([[
            'id' => $tree->id,
            'name' => $tree->name,
            'icon_name' => $tree->icon_name,
            'description' => $tree->description,
            'created_at' => $tree->created_at->toJson(),
            'updated_at' => $tree->updated_at->toJson(),
            'version' => $version->toArray(),
        ]]);
    }

    public function testShow()
    {
        $tree = LabelTreeTest::create([
            'name' => '123',
            'description' => '123',
            'visibility' => Visibility::PRIVATE,
        ]);

        $label = LabelTest::create([
            'label_tree_id' => $tree->id,
        ]);

        $tree->addMember($this->editor(), Role::EDITOR);

        $this->doTestApiRoute('GET', "/api/v1/label-trees/{$tree->id}");

        $this->beUser();
        $response = $this->get("/api/v1/label-trees/{$tree->id}");
        $response->assertStatus(403);

        $this->beEditor();
        $response = $this
            ->get("/api/v1/label-trees/{$tree->id}")
            ->assertJsonFragment([
                'id' => $tree->id,
                'name' => $tree->name,
                'description' => $tree->description,
                'created_at' => $tree->created_at->toJson(),
                'updated_at' => $tree->updated_at->toJson(),
                'version' => null,
                'versions' => [],
            ])
            ->assertJsonFragment([
                'id' => $label->id,
                'name' => $label->name,
                'parent_id' => $label->parent_id,
                'label_tree_id' => $tree->id,
            ])
            ->assertJsonFragment([
                'id' => $this->editor()->id,
                'firstname' => $this->editor()->firstname,
                'lastname' => $this->editor()->lastname,
                'role' => Role::EDITOR->value,
            ]);
    }

    public function testUpdate()
    {
        $tree = LabelTreeTest::create([
            'name' => '123',
            'description' => '123',
            'visibility' => Visibility::PRIVATE,
        ]);
        $id = $tree->id;
        $tree->addMember($this->editor(), Role::EDITOR);
        $tree->addMember($this->admin(), Role::ADMIN);

        $this->doTestApiRoute('PUT', "/api/v1/label-trees/{$id}");

        // non-admins are not allowed to update
        $this->beEditor();
        $response = $this->put("/api/v1/label-trees/{$id}");
        $response->assertStatus(403);

        $this->beAdmin();
        $response = $this->put('/api/v1/label-trees/-1');
        $response->assertStatus(404);

        $response = $this->json('PUT', "/api/v1/label-trees/{$id}", [
            'name' => '',
        ]);
        // name must not be empty if it is present
        $response->assertStatus(422);

        $response = $this->json('PUT', "/api/v1/label-trees/{$id}", [
            'visibility' => 999,
        ]);
        // visibility must exist
        $response->assertStatus(422);

        $response = $this->json('PUT', "/api/v1/label-trees/{$id}", [
            'icon_name' => null,
        ]);
        $response->assertStatus(422);

        $response = $this->json('PUT', "/api/v1/label-trees/{$id}", [
            'name' => 'my test',
        ]);
        $response->assertStatus(200);

        $this->assertSame('my test', $tree->fresh()->name);

        $iconName = config('label-trees.icons')[0];
        $otherTree = LabelTreeTest::create(['name' => 'other tree', 'icon_name' => $iconName]);
        $response = $this->json('PUT', "/api/v1/label-trees/{$id}", [
            'name' => $otherTree->name,
            'icon_name' => $otherTree->icon_name,
        ]);
        $response->assertStatus(422);

        $response = $this->json('PUT', "/api/v1/label-trees/{$id}", [
            'description' => 'this is my test',
        ]);
        $response->assertStatus(200);

        $this->assertSame('this is my test', $tree->fresh()->description);

        $response = $this->json('PUT', "/api/v1/label-trees/{$id}", [
            'visibility' => Visibility::PUBLIC->value,
        ]);
        $response->assertStatus(200);

        $this->assertSame(Visibility::PUBLIC, $tree->fresh()->visibility);
    }

    public function testUpdateFormRequest()
    {
        $tree = LabelTreeTest::create([
            'name' => '123',
            'description' => '123',
            'visibility' => Visibility::PRIVATE,
        ]);
        $id = $tree->id;
        $tree->addMember($this->user(), Role::ADMIN);
        $this->beUser();
        $this->get('/');
        $response = $this->put("/api/v1/label-trees/{$id}", [
            'name' => 'abc',
        ]);
        $this->assertSame('abc', $tree->fresh()->name);
        $response->assertRedirect('/');
        $response->assertSessionHas('saved', true);

        $response = $this->put("/api/v1/label-trees/{$id}", [
            'description' => 'abc',
            '_redirect' => 'settings',
        ]);
        $this->assertSame('abc', $tree->fresh()->description);
        $response->assertRedirect('/settings');
        $response->assertSessionHas('saved', true);
    }

    public function testUpdateVisibility()
    {
        $tree = LabelTreeTest::create([
            'name' => '123',
            'description' => '123',
            'visibility' => Visibility::PUBLIC,
        ]);
        $id = $tree->id;
        $tree->addMember($this->admin(), Role::ADMIN);
        $unauthorized = ProjectTest::create();
        $authorized = ProjectTest::create();
        $tree->authorizedProjects()->attach($authorized->id);
        $tree->projects()->attach([$authorized->id, $unauthorized->id]);

        $this->beAdmin();
        $response = $this->json('PUT', "/api/v1/label-trees/{$id}", [
            'visibility' => strval(Visibility::PRIVATE->value),
        ]);

        $this->assertSame($authorized->id, $tree->projects()->pluck('id')->first());
    }

    public function testUpdateVisibilityDeletesGuidelineLabels()
    {
        config(['projects.annotation_guideline_disk' => 'annotation_storage']);
        Storage::fake('annotation_storage');

        $master = LabelTreeTest::create(['visibility' => Visibility::PUBLIC]);
        $master->addMember($this->admin(), Role::ADMIN);
        $version = LabelTreeVersionTest::create(['label_tree_id' => $master->id]);
        $versionTree = LabelTreeTest::create([
            'version_id' => $version->id,
            'visibility' => Visibility::PUBLIC,
        ]);
        $masterLabel = LabelTest::create(['label_tree_id' => $master->id]);
        $versionLabel = LabelTest::create(['label_tree_id' => $versionTree->id]);

        $unauthorized = ProjectTest::create();
        $master->projects()->attach($unauthorized->id);
        $versionTree->projects()->attach($unauthorized->id);
        $unauthorizedGuideline = AnnotationGuideline::factory()->create([
            'project_id' => $unauthorized->id,
        ]);
        $masterPivot = AnnotationGuidelineLabel::factory()->create([
            'annotation_guideline_id' => $unauthorizedGuideline->id,
            'label_id' => $masterLabel->id,
            'reference_image_path' => "{$unauthorizedGuideline->id}/image.jpg",
        ]);
        Storage::disk('annotation_storage')->put("{$unauthorizedGuideline->id}/image.jpg", 'image');
        $versionPivot = AnnotationGuidelineLabel::factory()->create([
            'annotation_guideline_id' => $unauthorizedGuideline->id,
            'label_id' => $versionLabel->id,
        ]);

        $authorized = ProjectTest::create();
        $master->authorizedProjects()->attach($authorized->id);
        $master->projects()->attach($authorized->id);
        $authorizedPivot = AnnotationGuidelineLabel::factory()->create([
            'annotation_guideline_id' => AnnotationGuideline::factory()->create([
                'project_id' => $authorized->id,
            ])->id,
            'label_id' => $masterLabel->id,
        ]);

        $this->beAdmin();
        $this
            ->putJson("/api/v1/label-trees/{$master->id}", [
                'visibility' => Visibility::PRIVATE->value,
            ])
            ->assertSuccessful();

        $this->assertModelMissing($masterPivot);
        $this->assertModelMissing($versionPivot);
        $this->assertModelExists($authorizedPivot);
        Storage::disk('annotation_storage')->assertMissing("{$unauthorizedGuideline->id}/image.jpg");
    }

    public function testUpdatePropagateVisibility()
    {
        $master = LabelTreeTest::create(['visibility' => Visibility::PRIVATE]);
        $version = LabelTreeVersionTest::create(['label_tree_id' => $master->id]);
        $tree = LabelTreeTest::create([
            'version_id' => $version->id,
            'visibility' => Visibility::PRIVATE,
        ]);
        $master->addMember($this->admin(), Role::ADMIN);
        $this->beAdmin();
        $this
            ->putJson("/api/v1/label-trees/{$master->id}", [
                'visibility' => Visibility::PUBLIC->value,
            ])
            ->assertStatus(200);

        $this->assertSame(Visibility::PUBLIC, $tree->fresh()->visibility);
    }

    public function testUpdatePropagateName()
    {
        $master = LabelTreeTest::create(['name' => 'My Tree']);
        $version = LabelTreeVersionTest::create(['label_tree_id' => $master->id]);
        $tree = LabelTreeTest::create([
            'version_id' => $version->id,
            'name' => 'My Tree',
        ]);
        $master->addMember($this->admin(), Role::ADMIN);
        $this->beAdmin();
        $this
            ->putJson("/api/v1/label-trees/{$master->id}", [
                'name' => 'My Cool Tree',
            ])
            ->assertStatus(200);

        $this->assertSame('My Cool Tree', $tree->fresh()->name);
    }

    public function testUpdateRejectsNameCollisionWithVersionIcon()
    {
        $icons = config('label-trees.icons');
        $master = LabelTreeTest::create(['name' => 'Original', 'icon_name' => $icons[0]]);
        $version = LabelTreeVersionTest::create(['label_tree_id' => $master->id]);
        LabelTreeTest::create([
            'name' => 'Original',
            'icon_name' => $icons[1],
            'version_id' => $version->id,
        ]);
        LabelTreeTest::create(['name' => 'Target', 'icon_name' => $icons[1]]);
        $master->addMember($this->admin(), Role::ADMIN);

        $this->beAdmin();
        $response = $this->putJson("/api/v1/label-trees/{$master->id}", [
            'name' => 'Target',
            'icon_name' => $icons[0],
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors('icon_name');
        $this->assertStringContainsString('Choose a different name', $response->json('errors.icon_name.0'));
    }

    public function testIconAvailability()
    {
        $icons = config('label-trees.icons');
        LabelTreeTest::create(['name' => 'Taken name', 'icon_name' => $icons[0]]);

        $this->beUser();
        $this->getJson('/api/v1/label-trees/icon-availability?name=Taken%20name')
            ->assertOk()
            ->assertJsonPath('unavailable', [$icons[0]]);
    }

    public function testIconAvailabilityForTreeUpdate()
    {
        $icons = config('label-trees.icons');
        $tree = LabelTreeTest::create(['name' => 'Current name', 'icon_name' => $icons[0]]);
        $version = LabelTreeVersionTest::create(['label_tree_id' => $tree->id]);
        LabelTreeTest::create([
            'name' => 'Current name',
            'icon_name' => $icons[1],
            'version_id' => $version->id,
        ]);
        LabelTreeTest::create(['name' => 'Target name', 'icon_name' => $icons[2]]);
        $tree->addMember($this->admin(), Role::ADMIN);

        $this->beAdmin();
        $this->getJson('/api/v1/label-trees/icon-availability?name=Target%20name&tree_id='.$tree->id)
            ->assertOk()
            ->assertJsonPath('unavailable', [$icons[1], $icons[2]]);

        LabelTreeTest::create(['name' => 'Fork source', 'icon_name' => $icons[3]]);
        $this->getJson('/api/v1/label-trees/icon-availability?name=Fork%20source')
            ->assertOk()
            ->assertJsonPath('unavailable', [$icons[3]]);

        $this->getJson('/api/v1/label-trees/icon-availability?name=Renamed%20fork')
            ->assertOk()
            ->assertJsonPath('unavailable', []);
    }

    public function testStore()
    {
        $this->doTestApiRoute('POST', '/api/v1/label-trees');

        $this->beUser();
        $response = $this->json('POST', '/api/v1/label-trees');
        // creating an empty project is an error
        $response->assertStatus(422);

        $response = $this->json('POST', '/api/v1/label-trees', [
            'name' => 'abc',
        ]);
        // visibility is required
        $response->assertStatus(422);

        $response = $this->json('POST', '/api/v1/label-trees', [
            'visibility' => Visibility::PUBLIC->value,
        ]);
        // name is required
        $response->assertStatus(422);

        $response = $this->json('POST', '/api/v1/label-trees', [
            'name' => 'abc',
            'visibility' => 9999,
        ]);
        // visibility must exist
        $response->assertStatus(422);

        $this->assertSame(0, LabelTree::count());

        $response = $this->json('POST', '/api/v1/label-trees', [
            'name' => 'abc',
            'visibility' => Visibility::PUBLIC->value,
        ]);
        // description is optional
        $response->assertSuccessful();

        $this->assertSame(1, LabelTree::count());

        $response = $this->json('POST', '/api/v1/label-trees', [
            'name' => 'abc',
            // make ID a string so seeJsonEquals works
            'visibility' => ''.Visibility::PUBLIC->value,
            'description' => 'my description',
        ]);
        $response->assertSuccessful();

        $this->assertSame(2, LabelTree::count());

        $tree = LabelTree::orderBy('id', 'desc')->first();
        $this->assertContains($tree->icon_name, config('label-trees.icons'));
        $this->assertNotNull($tree->uuid);
        $response->assertExactJson($tree->toArray());

        // creator gets first label tree admin
        $member = $tree->members()->find($this->user()->id);
        $this->assertNotNull($member);
        $this->assertSame(Role::ADMIN, $member->role);
    }

    public function testStoreAuthorization()
    {
        $this->beGlobalGuest();
        $this->json('POST', '/api/v1/label-trees', [
            'name' => 'abc',
            'visibility' => Visibility::PUBLIC->value,
        ])->assertStatus(403);

        $this->beUser();
        $this->json('POST', '/api/v1/label-trees', [
            'name' => 'abc',
            'visibility' => Visibility::PUBLIC->value,
        ])->assertSuccessful();

        $this->beGlobalAdmin();
        $this->json('POST', '/api/v1/label-trees', [
            'name' => 'abc',
            'visibility' => Visibility::PUBLIC->value,
        ])->assertSuccessful();
    }

    public function testStoreRejectsDuplicateIconAndName()
    {
        $iconName = config('label-trees.icons')[0];
        LabelTreeTest::create(['name' => 'Repeated name', 'icon_name' => $iconName]);

        $this->beUser();
        $this->postJson('/api/v1/label-trees', [
            'name' => 'Repeated name',
            'icon_name' => $iconName,
            'visibility' => Visibility::PUBLIC->value,
        ])->assertStatus(422)->assertJsonValidationErrors('icon_name');
    }

    public function testStoreAsksForDifferentNameWhenIconPoolIsExhausted()
    {
        foreach (config('label-trees.icons') as $iconName) {
            LabelTreeTest::create(['name' => 'Full icon pool', 'icon_name' => $iconName]);
        }

        $this->beUser();
        $response = $this->postJson('/api/v1/label-trees', [
            'name' => 'Full icon pool',
            'icon_name' => config('label-trees.icons')[0],
            'visibility' => Visibility::PUBLIC->value,
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors('icon_name');
        $this->assertStringContainsString('Choose a different name', $response->json('errors.icon_name.0'));
    }

    public function testStoreTargetProject()
    {
        $this->beEditor();
        $response = $this->json('POST', '/api/v1/label-trees', [
            'name' => 'abc',
            'visibility' => Visibility::PUBLIC->value,
            'description' => 'my description',
            'project_id' => $this->project()->id,
        ]);
        // User has no permission to create a tree for that project. Thus the project_id
        // is 'invalid'.
        $response->assertStatus(422);

        $this->beAdmin();
        $response = $this->json('POST', '/api/v1/label-trees', [
            'name' => 'abc',
            'visibility' => Visibility::PUBLIC->value,
            'description' => 'my description',
            'project_id' => 999,
        ]);
        $response->assertStatus(422);

        $response = $this->json('POST', '/api/v1/label-trees', [
            'name' => 'abc',
            'visibility' => Visibility::PUBLIC->value,
            'description' => 'my description',
            'project_id' => $this->project()->id,
        ]);
        $response->assertSuccessful();
        $tree = LabelTree::first();
        $this->assertSame($this->project()->id, $tree->projects()->first()->id);
        $this->assertSame($this->project()->id, $tree->authorizedProjects()->first()->id);
    }

    public function testStoreFormRequest()
    {
        $this->beUser();
        $this->get('/');
        $response = $this->post('/api/v1/label-trees', [
            'name' => 'abc',
            'visibility' => Visibility::PUBLIC->value,
            'description' => 'my description',
        ]);
        $this->assertSame(1, LabelTree::count());

        $response = $this->post('/api/v1/label-trees', [
            'name' => 'abc',
            'visibility' => Visibility::PUBLIC->value,
            'description' => 'my description',
            '_redirect' => 'settings',
        ]);
        $this->assertSame(2, LabelTree::count());
        $response->assertRedirect('/settings');
    }

    public function testStoreFork()
    {
        $baseTree = LabelTreeTest::create([
            'name' => 'Fork source',
            'visibility' => Visibility::PRIVATE,
        ]);
        $baseParent = LabelTest::create(['label_tree_id' => $baseTree->id]);
        $baseChild = LabelTest::create([
            'label_tree_id' => $baseTree->id,
            'parent_id' => $baseParent->id,
        ]);

        $this->beEditor();
        $this
            ->postJson('/api/v1/label-trees', [
                'upstream_label_tree_id' => $baseTree->id,
                'name' => 'abc',
                'visibility' => Visibility::PUBLIC->value,
                'description' => 'my description',
            ])
            // No access to private label tree.
            ->assertStatus(422);

        $baseTree->addMember($this->editor(), Role::EDITOR);
        Cache::flush();

        $this
            ->postJson('/api/v1/label-trees', [
                'upstream_label_tree_id' => $baseTree->id,
                'name' => 'abc',
                'icon_name' => $baseTree->icon_name,
                'visibility' => Visibility::PUBLIC->value,
                'description' => 'my description',
            ])
            // Members can fork private trees.
            ->assertSuccessful();
        $this->assertSame($baseTree->icon_name, LabelTree::orderBy('id', 'desc')->first()->icon_name);

        $this->beGuest();
        $baseTree->visibility = Visibility::PUBLIC;
        $baseTree->save();
        $this
            ->postJson('/api/v1/label-trees', [
                'upstream_label_tree_id' => $baseTree->id,
                'name' => 'abc',
                'visibility' => Visibility::PUBLIC->value,
                'description' => 'my description',
            ])
            // Everybody can fork public trees.
            ->assertSuccessful();

        $tree = LabelTree::orderBy('id', 'desc')->first();
        $this->assertSame('abc', $tree->name);
        $this->assertNotSame($baseTree->icon_name, $tree->icon_name);
        $this->assertSame('my description', $tree->description);
        $this->assertTrue($tree->members()->where('id', $this->guest()->id)->exists());
        $parent = $tree->labels()->where('name', $baseParent->name)->first();
        $this->assertNotNull($parent);
        $child = $tree->labels()->where('name', $baseChild->name)->first();
        $this->assertNotNull($child);
        $this->assertSame($parent->id, $child->parent_id);
    }

    public function testDestroy()
    {
        $tree = $this->labelTree();
        $id = $tree->id;
        $tree->addMember($this->editor(), Role::EDITOR);
        $tree->addMember($this->admin(), Role::ADMIN);

        $this->doTestApiRoute('DELETE', "/api/v1/label-trees/{$id}");

        // non-admins are not allowed to update
        $this->beEditor();
        $response = $this->json('DELETE', "/api/v1/label-trees/{$id}");
        $response->assertStatus(403);

        // make sure the tree has a label that is used somewhere
        $a = ImageAnnotationLabelTest::create(['label_id' => $this->labelRoot()->id]);

        $this->beAdmin();
        $response = $this->json('DELETE', "/api/v1/label-trees/{$id}");
        // can't be deleted if a label is still in use
        $response->assertStatus(403);

        $a->delete();

        $this->assertNotNull($tree->fresh());
        $response = $this->json('DELETE', "/api/v1/label-trees/{$id}");
        $response->assertStatus(200);
        $this->assertNull($tree->fresh());
    }

    public function testDestroyFormRequest()
    {
        $tree = LabelTreeTest::create();
        $id = $tree->id;
        $tree->addMember($this->admin(), Role::ADMIN);

        $this->beAdmin();
        $this->get('/');
        $response = $this->delete("/api/v1/label-trees/{$id}");
        $this->assertNull($tree->fresh());
        $response->assertRedirect('/');
        $response->assertSessionHas('deleted', true);

        $tree = LabelTreeTest::create();
        $id = $tree->id;
        $tree->addMember($this->admin(), Role::ADMIN);

        $response = $this->delete("/api/v1/label-trees/{$id}", [
            '_redirect' => 'settings',
        ]);
        $this->assertNull($tree->fresh());
        $response->assertRedirect('/settings');
        $response->assertSessionHas('deleted', true);
    }

    public function testDestroyVersion()
    {
        $version = LabelTreeVersionTest::create();
        $version->labelTree->addMember($this->admin(), Role::ADMIN);
        $tree = LabelTreeTest::create(['version_id' => $version->id]);
        $this->beAdmin();
        $this->deleteJson("/api/v1/label-trees/{$tree->id}")
            ->assertStatus(403);
    }

    public function testDestroyVersions()
    {
        $version = LabelTreeVersionTest::create();
        $version->labelTree->addMember($this->admin(), Role::ADMIN);
        $tree = LabelTreeTest::create(['version_id' => $version->id]);
        $this->beAdmin();
        $this->deleteJson("/api/v1/label-trees/{$version->labelTree->id}")
            ->assertStatus(200);
        $this->assertNull($tree->fresh());
    }
}
