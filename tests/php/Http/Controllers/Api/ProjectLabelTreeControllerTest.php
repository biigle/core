<?php

namespace Biigle\Tests\Http\Controllers\Api;

use ApiTestCase;
use Biigle\AnnotationGuideline;
use Biigle\AnnotationGuidelineLabel;
use Biigle\Enums\Visibility;
use Biigle\Project;
use Biigle\Tests\LabelTreeTest;
use Biigle\Tests\LabelTreeVersionTest;
use Storage;

class ProjectLabelTreeControllerTest extends ApiTestCase
{
    public function testIndex()
    {
        $p = $this->project();
        $t = $this->labelTree();
        $label = $this->labelRoot();
        $version = LabelTreeVersionTest::create();
        $versionTree = LabelTreeTest::create(['version_id' => $version->id]);
        $p->labelTrees()->attach($versionTree->id);

        $this->doTestApiRoute('GET', "/api/v1/projects/{$p->id}/label-trees");

        $this->beUser();
        $response = $this->get("/api/v1/projects/{$p->id}/label-trees");
        $response->assertStatus(403);

        $this->beGuest();
        $response = $this->get("/api/v1/projects/{$p->id}/label-trees");
        $response->assertStatus(200);
        $response->assertJsonFragment([
            'id' => $t->id,
            'name' => $t->name,
            'description' => $t->description,
        ]);
        $response->assertJsonFragment([
            'id' => $label->id,
            'name' => $label->name,
            'color' => $label->color,
            'parent_id' => $label->parent_id,
        ]);
        $response->assertJsonFragment([
            'id' => $versionTree->id,
            'icon_name' => $version->labelTree->icon_name,
        ]);
    }

    public function testAvailable()
    {
        $p = $this->project();

        $private = LabelTreeTest::create(['visibility' => Visibility::PRIVATE, 'name' => 'Test']);

        $authorized = LabelTreeTest::create(['visibility' => Visibility::PRIVATE, 'name' => 'Test']);
        $authorized->authorizedProjects()->attach($p->id);
        $authorized2 = LabelTreeTest::create(['visibility' => Visibility::PRIVATE, 'name' => 'Tree']);
        $authorized2->authorizedProjects()->attach($p->id);

        $public = LabelTreeTest::create(['visibility' => Visibility::PUBLIC, 'name' => 'Test']);
        $version = LabelTreeVersionTest::create();
        $public->version_id = $version->id;
        $public->save();
        $public2 = LabelTreeTest::create(['visibility' => Visibility::PUBLIC, 'name' => 'Tree']);
        $version2 = LabelTreeVersionTest::create();
        $public2->version_id = $version2->id;
        $public2->save();

        $this->doTestApiRoute('GET', "/api/v1/projects/{$p->id}/label-trees/available/test");

        $this->beUser();
        $response = $this->get("/api/v1/projects/{$p->id}/label-trees/available/test");
        $response->assertStatus(403);

        $this->beGuest();
        $response = $this->get("/api/v1/projects/{$p->id}/label-trees/available/test");
        $response->assertStatus(200);
        $this->assertCount(2, $response->decodeResponseJson());
        $response->assertJsonFragment([[
            'id' => $authorized->id,
            'name' => $authorized->name,
            'icon_name' => $authorized->icon_name,
            'description' => $authorized->description,
            'version' => null,
        ]]);
        $response->assertJsonFragment([[
            'id' => $public->id,
            'name' => $public->name,
            'icon_name' => $public->icon_name,
            'description' => $public->description,
            'version' => $version->toArray(),
        ]]);
        $response->assertJsonMissing([[
            'id' => $private->id,
            'name' => $private->name,
            'description' => $private->description,
            'version' => null,
        ]]);
    }

    public function testAvailableFuzzySearch()
    {
        $p = $this->project();

        $private = LabelTreeTest::create(['visibility' => Visibility::PRIVATE, 'name' => 'My Test']);

        $authorized = LabelTreeTest::create(['visibility' => Visibility::PRIVATE, 'name' => 'My Test']);
        $authorized->authorizedProjects()->attach($p->id);
        $authorized2 = LabelTreeTest::create(['visibility' => Visibility::PRIVATE, 'name' => 'Tree']);
        $authorized2->authorizedProjects()->attach($p->id);

        $public = LabelTreeTest::create(['visibility' => Visibility::PUBLIC, 'name' => 'My Test']);
        $version = LabelTreeVersionTest::create();
        $public->version_id = $version->id;
        $public->save();
        $public2 = LabelTreeTest::create(['visibility' => Visibility::PUBLIC, 'name' => 'Tree']);
        $version2 = LabelTreeVersionTest::create();
        $public2->version_id = $version2->id;
        $public2->save();

        $this->doTestApiRoute('GET', "/api/v1/projects/{$p->id}/label-trees/available/test");

        $this->beUser();
        $response = $this->get("/api/v1/projects/{$p->id}/label-trees/available/test");
        $response->assertStatus(403);

        $this->beGuest();
        $response = $this->get("/api/v1/projects/{$p->id}/label-trees/available/test");
        $response->assertStatus(200);
        $this->assertCount(2, $response->decodeResponseJson());
        $response->assertJsonFragment([[
            'id' => $authorized->id,
            'name' => $authorized->name,
            'icon_name' => $authorized->icon_name,
            'description' => $authorized->description,
            'version' => null,
        ]]);
        $response->assertJsonFragment([[
            'id' => $public->id,
            'name' => $public->name,
            'icon_name' => $public->icon_name,
            'description' => $public->description,
            'version' => $version->toArray(),
        ]]);
        $response->assertJsonMissing([[
            'id' => $private->id,
            'name' => $private->name,
            'icon_name' => $private->icon_name,
            'description' => $private->description,
            'version' => null,
        ]]);
    }

    public function testStore()
    {
        $p = $this->project();
        $private = LabelTreeTest::create(['visibility' => Visibility::PRIVATE]);
        $authorized = LabelTreeTest::create(['visibility' => Visibility::PRIVATE]);
        $authorized->authorizedProjects()->attach($p->id);
        $public = LabelTreeTest::create(['visibility' => Visibility::PUBLIC]);

        $this->doTestApiRoute('POST', "/api/v1/projects/{$p->id}/label-trees");

        $this->beGuest();
        $response = $this->json('POST', "/api/v1/projects/{$p->id}/label-trees");
        $response->assertStatus(403);

        $this->beEditor();
        $response = $this->json('POST', "/api/v1/projects/{$p->id}/label-trees");
        $response->assertStatus(403);

        $this->beAdmin();
        $response = $this->json('POST', "/api/v1/projects/{$p->id}/label-trees");
        // label tree id required
        $response->assertStatus(422);

        $response = $this->json('POST', "/api/v1/projects/{$p->id}/label-trees", [
            'id' => 999,
        ]);
        // label tree id does not exist
        $response->assertStatus(422);

        $response = $this->json('POST', "/api/v1/projects/{$p->id}/label-trees", [
            'id' => $private->id,
        ]);
        // project is not authorized
        $response->assertStatus(422);

        $count = $p->labelTrees()->count();
        $response = $this->json('POST', "/api/v1/projects/{$p->id}/label-trees", [
            'id' => $authorized->id,
        ]);
        $response->assertStatus(200);
        $this->assertSame($count + 1, $p->labelTrees()->count());

        $response = $this->json('POST', "/api/v1/projects/{$p->id}/label-trees", [
            'id' => $public->id,
        ]);
        $response->assertStatus(200);
        $this->assertSame($count + 2, $p->labelTrees()->count());

        // if the tree is already attached, ignore and respond with success
        $response = $this->json('POST', "/api/v1/projects/{$p->id}/label-trees", [
            'id' => $public->id,
        ]);
        $response->assertStatus(200);
        $this->assertSame($count + 2, $p->labelTrees()->count());
    }

    public function testStoreFormRequest()
    {
        $p = $this->project();
        $public = LabelTreeTest::create(['visibility' => Visibility::PUBLIC]);

        $this->beAdmin();
        $this->get('/');
        $response = $this->post("/api/v1/projects/{$p->id}/label-trees", [
            'id' => $public->id,
        ]);
        $response->assertRedirect('/');
        $response->assertSessionHas('saved', true);

        $response = $this->post("/api/v1/projects/{$p->id}/label-trees", [
            'id' => $public->id,
            '_redirect' => 'settings',
        ]);
        $response->assertRedirect('/settings');
        $response->assertSessionHas('saved', true);
    }

    public function testDestroy()
    {
        $p = $this->project();
        $t = LabelTreeTest::create();
        $t->projects()->attach($p);

        $this->doTestApiRoute('DELETE', "/api/v1/projects/{$p->id}/label-trees/{$t->id}");

        $this->beUser();
        $response = $this->json('DELETE', "/api/v1/projects/{$p->id}/label-trees/{$t->id}");
        $response->assertStatus(403);

        $this->beGuest();
        $response = $this->json('DELETE', "/api/v1/projects/{$p->id}/label-trees/{$t->id}");
        $response->assertStatus(403);

        $this->beEditor();
        $response = $this->json('DELETE', "/api/v1/projects/{$p->id}/label-trees/{$t->id}");
        $response->assertStatus(403);

        $this->beAdmin();
        $response = $this->json('DELETE', "/api/v1/projects/{$p->id}/label-trees/999");
        // trying to detach anything that is not attached is ok
        $response->assertStatus(200);

        $this->assertTrue($p->labelTrees()->where('id', $t->id)->exists());
        $response = $this->json('DELETE', "/api/v1/projects/{$p->id}/label-trees/{$t->id}");
        $response->assertStatus(200);
        $this->assertFalse($p->labelTrees()->where('id', $t->id)->exists());
    }

    public function testDestroyFormRequest()
    {
        $p = $this->project();
        $t = LabelTreeTest::create();
        $t->projects()->attach($p);

        $this->beAdmin();
        $this->get('/');
        $response = $this->delete("/api/v1/projects/{$p->id}/label-trees/{$t->id}");
        $response->assertRedirect('/');
        $response->assertSessionHas('deleted', true);

        $response = $this->delete("/api/v1/projects/{$p->id}/label-trees/{$t->id}", [
            '_redirect' => 'settings',
        ]);
        $response->assertRedirect('/settings');
        // should be false because nothing was deleted
        $response->assertSessionHas('deleted', false);
    }

    public function testDestroyRequiresForceWithGuidelineLabels()
    {
        $p = $this->project();
        $t = $this->labelTree();
        $label = $this->labelRoot();

        $guideline = AnnotationGuideline::factory()->create(['project_id' => $p->id]);
        AnnotationGuidelineLabel::factory()->create([
            'annotation_guideline_id' => $guideline->id,
            'label_id' => $label->id,
        ]);

        $this->beAdmin();
        $this->json('DELETE', "/api/v1/projects/{$p->id}/label-trees/{$t->id}")
            ->assertStatus(409);

        $this->assertTrue($p->labelTrees()->where('id', $t->id)->exists());
    }

    public function testDestroyDeletesGuidelineLabels()
    {
        config(['projects.annotation_guideline_disk' => 'annotation_storage']);
        $disk = Storage::fake('annotation_storage');

        $p = $this->project();
        $t = $this->labelTree();
        $label = $this->labelRoot();

        $guideline = AnnotationGuideline::factory()->create(['project_id' => $p->id]);
        $guidelineLabel = AnnotationGuidelineLabel::factory()->create([
            'annotation_guideline_id' => $guideline->id,
            'label_id' => $label->id,
        ]);
        $disk->put("{$guideline->id}/image.jpg", 'content');
        $guidelineLabel->update(['reference_image_path' => "{$guideline->id}/image.jpg"]);

        $this->beAdmin();
        $this->json('DELETE', "/api/v1/projects/{$p->id}/label-trees/{$t->id}", ['force' => true])
            ->assertStatus(200);

        $this->assertNull($guidelineLabel->fresh());
        $disk->assertMissing("{$guideline->id}/image.jpg");
    }
}
