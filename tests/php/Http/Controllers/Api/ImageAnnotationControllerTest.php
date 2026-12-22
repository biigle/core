<?php

namespace Biigle\Tests\Http\Controllers\Api;

use ApiTestCase;
use Biigle\AnnotationGuideline;
use Biigle\AnnotationGuidelineLabel;
use Biigle\Enums\Role;
use Biigle\Enums\Shape;
use Biigle\ImageAnnotationLabelFeatureVector;
use Biigle\Tests\AnnotationSessionTest;
use Biigle\Tests\ImageAnnotationLabelTest;
use Biigle\Tests\ImageAnnotationTest;
use Biigle\Tests\ImageTest;
use Biigle\Tests\LabelTest;
use Biigle\Tests\ProjectTest;
use Cache;
use Carbon\Carbon;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

class ImageAnnotationControllerTest extends ApiTestCase
{
    private $image;

    public function setUp(): void
    {
        parent::setUp();
        $this->image = ImageTest::create([
            'volume_id' => $this->volume()->id,
        ]);

        $this->annotation = ImageAnnotationTest::create([
            'image_id' => $this->image->id,
            'points' => [10, 20, 30, 40],
        ]);
    }

    public function testIndex()
    {
        $label = LabelTest::create([
            'name' => 'My label',
            'color' => 'bada55',
        ]);

        ImageAnnotationLabelTest::create([
            'label_id' => $label->id,
            'annotation_id' => $this->annotation->id,
            'user_id' => $this->editor()->id,
        ]);

        $this->doTestApiRoute('GET', "/api/v1/images/{$this->image->id}/annotations");

        $this->beUser();
        $response = $this->get("/api/v1/images/{$this->image->id}/annotations");
        $response->assertStatus(403);

        $this->beGuest();
        $response = $this->getJson("/api/v1/images/{$this->image->id}/annotations")->assertStatus(200);

        ob_start();
        $response->sendContent();
        $content = ob_get_clean();
        $response = new TestResponse(
            new Response(
                $content,
                $response->baseResponse->getStatusCode(),
                $response->baseResponse->headers->all()
            )
        );

        $response->assertJsonFragment(['points' => [10, 20, 30, 40]])
            ->assertJsonFragment(['color' => 'bada55'])
            ->assertJsonFragment(['name' => 'My label']);
    }

    public function testIndexAnnotationSessionHideOwn()
    {
        $session = AnnotationSessionTest::create([
            'volume_id' => $this->volume()->id,
            'starts_at' => Carbon::today(),
            'ends_at' => Carbon::tomorrow(),
            'hide_own_annotations' => true,
            'hide_other_users_annotations' => false,
        ]);

        $a1 = ImageAnnotationTest::create([
            'image_id' => $this->image->id,
            'created_at' => Carbon::yesterday(),
            'points' => [10, 20],
        ]);

        $al1 = ImageAnnotationLabelTest::create([
            'user_id' => $this->editor()->id,
            'annotation_id' => $a1->id,
        ]);

        $a2 = ImageAnnotationTest::create([
            'image_id' => $this->image->id,
            'created_at' => Carbon::today(),
            'points' => [20, 30],
        ]);

        $al2 = ImageAnnotationLabelTest::create([
            'user_id' => $this->editor()->id,
            'annotation_id' => $a2->id,
        ]);

        $this->beEditor();
        $response = $this->getJson("/api/v1/images/{$this->image->id}/annotations")->assertStatus(200);

        ob_start();
        $response->sendContent();
        $content = ob_get_clean();
        $response = new TestResponse(
            new Response(
                $content,
                $response->baseResponse->getStatusCode(),
                $response->baseResponse->headers->all()
            )
        );

        $response->assertJsonFragment(['points' => [10, 20]])
            ->assertJsonFragment(['points' => [20, 30]]);


        $session->users()->attach($this->editor());
        Cache::flush();

        $response = $this->getJson("/api/v1/images/{$this->image->id}/annotations")->assertStatus(200);

        ob_start();
        $response->sendContent();
        $content = ob_get_clean();
        $response = new TestResponse(
            new Response(
                $content,
                $response->baseResponse->getStatusCode(),
                $response->baseResponse->headers->all()
            )
        );

        $response->assertJsonMissing(['points' => [10, 20]])
            ->assertJsonFragment(['points' => [20, 30]]);

    }

    public function testShow()
    {
        $this->show('api/v1/image-annotations');
    }

    public function testShowLegacy()
    {
        $this->show('api/v1/annotations');
    }

    public function show($url)
    {
        $id = $this->annotation->id;
        $this->annotation->points = [10, 10, 20, 20];
        $this->annotation->save();
        $this->doTestApiRoute('GET', "{$url}/{$id}");

        $this->beEditor();
        $response = $this->get("{$url}/{$id}");
        $response->assertStatus(200);

        $this->beGuest();
        $response = $this->get("{$url}/{$id}");
        $response->assertStatus(200);

        $this->beUser();
        $response = $this->get("{$url}/{$id}");
        $response->assertStatus(403);

        $this->beAdmin();
        $response = $this->get("{$url}/{$id}")
            ->assertJsonFragment(['points' => [10, 10, 20, 20]]);
        // the labels should be fetched separately
        $this->assertStringNotContainsString('labels', $response->getContent());
        // image and volume objects from projectIds() call shouldn't be
        // included in the output
        $this->assertStringNotContainsString('"image"', $response->getContent());
        $this->assertStringNotContainsString('volume', $response->getContent());
    }

    public function testShowAnnotationSession()
    {
        $this->showAnnotationSession('api/v1/image-annotations');
    }

    public function testShowAnnotationSessionLegacy()
    {
        $this->showAnnotationSession('api/v1/annotations');
    }

    public function showAnnotationSession($url)
    {
        $this->annotation->created_at = Carbon::yesterday();
        $this->annotation->save();

        $session = AnnotationSessionTest::create([
            'volume_id' => $this->annotation->image->volume_id,
            'starts_at' => Carbon::today(),
            'ends_at' => Carbon::tomorrow(),
            'hide_own_annotations' => true,
            'hide_other_users_annotations' => true,
        ]);

        $this->beAdmin();
        $response = $this->get("{$url}/{$this->annotation->id}");
        $response->assertStatus(200);

        $session->users()->attach($this->admin());
        Cache::flush();

        $response = $this->get("{$url}/{$this->annotation->id}");
        $response->assertStatus(403);
    }

    public function testStore()
    {
        $this->annotation->delete();
        $label = LabelTest::create();

        $this->doTestApiRoute('POST', "/api/v1/images/{$this->image->id}/annotations");

        $this->beGuest();
        $response = $this->post("/api/v1/images/{$this->image->id}/annotations");
        $response->assertStatus(403);

        $this->beEditor();
        $response = $this->json('POST', "/api/v1/images/{$this->image->id}/annotations");
        // missing arguments
        $response->assertStatus(422);

        $response = $this->json('POST', "/api/v1/images/{$this->image->id}/annotations", [
            'shape' => 99999,
            'points' => '',
        ]);
        // shape does not exist
        $response->assertStatus(422);

        $response = $this->json('POST', "/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::LINE->value,
            'label_id' => 99999,
        ]);
        // label is required
        $response->assertStatus(422);

        $response = $this->json('POST', "/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::POINT->value,
            'label_id' => $label->id,
        ]);
        // confidence required
        $response->assertStatus(422);

        $response = $this->json('POST', "/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::POINT->value,
            'label_id' => $label->id,
            'confidence' => 2,
        ]);
        // confidence must be between 0 and 1
        $response->assertStatus(422);

        $response = $this->json('POST', "/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::POINT->value,
            'label_id' => $label->id,
            'confidence' => -1,
        ]);
        // confidence must be between 0 and 1
        $response->assertStatus(422);

        $response = $this->json('POST', "/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::POINT->value,
            'label_id' => $label->id,
            'confidence' => 0.5,
            'points' => [],
        ]);
        // at least one point required
        $response->assertStatus(422);

        $response = $this->post("/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::POINT->value,
            'label_id' => $label->id,
            'confidence' => 0.5,
            'points' => [10, 11],
        ]);
        // label does not belong to a label tree of the project of the image
        $response->assertStatus(403);

        $this->project()->labelTrees()->attach($label->label_tree_id);
        // policies are cached
        Cache::flush();

        $response = $this->json('POST', "/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::RECTANGLE->value,
            'label_id' => $label->id,
            'confidence' => 1,
            'points' => [844.69, 1028.44, 844.69, 1028.44, 844.69, 1028.44, 844.69, 1028.44],
        ]);
        // shape is invalid
        $response->assertStatus(422);

        $response = $this->json('POST', "/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::LINE->value,
            'label_id' => $label->id,
            'confidence' => 1,
            'points' => [844.69, 1028.44, 844.69, 1028.44, 844.69, 1028.44, 844.69, 1028.44],
        ]);
        // shape is invalid
        $response->assertStatus(422);

        $response = $this->post("/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::POINT->value,
            'label_id' => $label->id,
            'confidence' => 0.5,
            'points' => [10, 11],
        ]);

        $response->assertSuccessful();

        $response->assertJsonFragment(['points' => [10, 11]]);
        $response->assertJsonFragment(['name' => $label->name]);
        $response->assertJsonFragment(['color' => $label->color]);

        $annotation = $this->image->annotations->first();
        $this->assertNotNull($annotation);
        $this->assertSame(2, sizeof($annotation->points));
        $this->assertSame(1, $annotation->labels()->count());
    }

    public function testStoreWithFeatureVectorWithoutHNSW()
    {
        $this->beEditor();

        // Test label
        $label = LabelTest::create();
        // Label must be attached to a label tree
        $this->project()->labelTrees()->attach($label->label_tree_id);
        // Save it in DB
        ImageAnnotationLabelFeatureVector::factory()->create([
            'volume_id' => $this->volume()->id,
            'label_id' => $label->id,
            'label_tree_id' => $label->label_tree_id,
            'vector' => range(1, 384),
        ]);

        $response = $this->json('POST', "/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::POINT->value,
            'confidence' => 0.5,
            'points' => [10, 11],
        ]);
        // A label or a feature vector must be provided
        $response->assertStatus(422);

        $response = $this->json('POST', "/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::POINT->value,
            'feature_vector' => range(1, 10),
            'confidence' => 0.5,
            'points' => [10, 11],
        ]);
        // Invalid feature vector dimension
        $response->assertStatus(422);

        $response = $this->json('POST', "/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::POINT->value,
            'feature_vector' => range(1, 384),
            'confidence' => 0.5,
            'points' => [10, 11],
        ]);
        $response->assertSuccessful();

        // Since we saved just one label in DB we get it as the result
        // of the vector search
        $response->assertJsonFragment(['label_id' => $label->id]);

        // Save multiple labels in DB
        $differentLabel = LabelTest::create();
        $this->project()->labelTrees()->attach($differentLabel->label_tree_id);
        ImageAnnotationLabelFeatureVector::factory()->create([
            'volume_id' => $this->volume()->id,
            'label_id' => $differentLabel->id,
            'label_tree_id' => $differentLabel->label_tree_id,
            'vector' => range(384, 384 * 2 - 1),
        ]);

        $anotherDifferentLabel = LabelTest::create();
        $this->project()->labelTrees()->attach($anotherDifferentLabel->label_tree_id);
        ImageAnnotationLabelFeatureVector::factory()->create([
            'volume_id' => $this->volume()->id,
            'label_id' => $anotherDifferentLabel->id,
            'label_tree_id' => $anotherDifferentLabel->label_tree_id,
            'vector' => range(384 * 2, 384 * 3 - 1),
        ]);

        $response = $this->json('POST', "/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::POINT->value,
            'feature_vector' => range(1, 384),
            'confidence' => 0.5,
            'points' => [10, 11],
        ]);

        $response->assertSuccessful();
        // The feature vector of differentLabel is more similar to the input feature vector
        // than feature vector of anotherDifferentLabel, so it is ranked higher.
        $response->assertJson([
            'labelBOTLabels' => [
                ['id' => $label->id],
                ['id' => $differentLabel->id],
                ['id' => $anotherDifferentLabel->id],
            ]
        ]);
    }

    public function testStoreWithFeatureVectorIgnoreLabelTrees()
    {
        $this->beEditor();

        $label1 = LabelTest::create();
        $this->project()->labelTrees()->attach($label1->label_tree_id);
        ImageAnnotationLabelFeatureVector::factory()->create([
            'volume_id' => $this->volume()->id,
            'label_id' => $label1->id,
            'label_tree_id' => $label1->label_tree_id,
            'vector' => range(1, 384),
        ]);

        $label2 = LabelTest::create();
        $this->project()->labelTrees()->attach($label2->label_tree_id);
        ImageAnnotationLabelFeatureVector::factory()->create([
            'volume_id' => $this->volume()->id,
            'label_id' => $label2->id,
            'label_tree_id' => $label2->label_tree_id,
            'vector' => range(384, 384 * 2 - 1),
        ]);

        $label3 = LabelTest::create();
        $this->project()->labelTrees()->attach($label3->label_tree_id);
        ImageAnnotationLabelFeatureVector::factory()->create([
            'volume_id' => $this->volume()->id,
            'label_id' => $label3->id,
            'label_tree_id' => $label3->label_tree_id,
            'vector' => range(384, 384 * 2 - 1),
        ]);

        // Test handling of spaces before IDs, too.
        config(['labelbot.ignore_label_trees' => [' '.$label3->label_tree_id]]);

        $response = $this->json('POST', "/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::POINT->value,
            'feature_vector' => range(1, 384),
            'confidence' => 0.5,
            'points' => [10, 11],
        ]);

        $response->assertSuccessful();
        $response->assertJsonPath('labelBOTLabels.0.id', $label1->id);
        $response->assertJsonPath('labelBOTLabels.1.id', $label2->id);
        $response->assertJsonMissingPath('labelBOTLabels.2');
    }

    public function testStoreWithFeatureVectorWithEmptyDB()
    {
        $this->beEditor();

        // Query an empty DB
        $response = $this->post("/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::POINT->value,
            'feature_vector' => range(1, 384),
            'confidence' => 0.5,
            'points' => [10, 11],
        ]);
        // We expect no content
        $response->assertStatus(204);
        $this->assertFalse($this->image->annotations()->whereNot('id', $this->annotation->id)->exists());
    }

    public function testStoreValidatePoints()
    {
        $this->beEditor();
        $response = $this->json('POST', "/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::POINT->value,
            'label_id' => $this->labelRoot()->id,
            'confidence' => 0.5,
            'points' => [10, 11, 12, 13],
        ]);
        // invalid number of points
        $response->assertStatus(422);
    }

    public function testStoreDenyWholeFrameShape()
    {
        $this->beEditor();
        $this->json('POST', "/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::WHOLE_FRAME->value,
            'label_id' => $this->labelRoot()->id,
            'confidence' => 0.5,
            // Points that would be valid for any other shape, so the request can only
            // fail because of the shape.
            'points' => [10, 11],
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('shape');
    }

    public function testStoreGuidelineRequired()
    {
        $guideline = $this->createGuideline(['enforced' => true]);

        $this->beEditor();
        $this->json('POST', "/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::POINT->value,
            'label_id' => $this->labelRoot()->id,
            'confidence' => 0.5,
            'points' => [10, 11],
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('guideline_id');

        $this->json('POST', "/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::POINT->value,
            'label_id' => $this->labelRoot()->id,
            'confidence' => 0.5,
            'points' => [10, 11],
            'guideline_id' => $guideline->id,
        ])
            ->assertSuccessful();
    }

    public function testStoreGuidelineOptional()
    {
        $this->createGuideline(['enforced' => true]);
        // The editor can annotate in this project, too, and it has no guideline.
        $project = ProjectTest::create();
        $project->addVolumeId($this->volume()->id);
        $project->addUserId($this->editor()->id, Role::EDITOR);

        $this->beEditor();
        $this->json('POST', "/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::POINT->value,
            'label_id' => $this->labelRoot()->id,
            'confidence' => 0.5,
            'points' => [10, 11],
        ])
            ->assertSuccessful();
    }

    public function testStoreGuidelineNotExists()
    {
        $this->beEditor();
        $this->json('POST', "/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::POINT->value,
            'label_id' => $this->labelRoot()->id,
            'confidence' => 0.5,
            'points' => [10, 11],
            'guideline_id' => -1,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('guideline_id');
    }

    public function testStoreGuidelineNotEnforced()
    {
        $guideline = $this->createGuideline(['enforced' => false]);

        $this->beEditor();
        $this->json('POST', "/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::POINT->value,
            'label_id' => $this->labelRoot()->id,
            'confidence' => 0.5,
            'points' => [10, 11],
            'guideline_id' => $guideline->id,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('guideline_id');

        $this->json('POST', "/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::POINT->value,
            'label_id' => $this->labelRoot()->id,
            'confidence' => 0.5,
            'points' => [10, 11],
        ])
            ->assertSuccessful();
    }

    public function testStoreGuidelineOtherProject()
    {
        // The editor is no member of this project.
        $project = ProjectTest::create();
        $project->addVolumeId($this->volume()->id);
        $guideline = AnnotationGuideline::factory()->create([
            'project_id' => $project->id,
            'enforced' => true,
        ]);

        $this->beEditor();
        $this->json('POST', "/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::POINT->value,
            'label_id' => $this->labelRoot()->id,
            'confidence' => 0.5,
            'points' => [10, 11],
            'guideline_id' => $guideline->id,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('guideline_id');
    }

    public function testStoreGuidelineGuestProject()
    {
        $project = ProjectTest::create();
        $project->addVolumeId($this->volume()->id);
        $project->addUserId($this->editor()->id, Role::GUEST);
        $guideline = AnnotationGuideline::factory()->create([
            'project_id' => $project->id,
            'enforced' => true,
        ]);

        $this->beEditor();
        $this->json('POST', "/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::POINT->value,
            'label_id' => $this->labelRoot()->id,
            'confidence' => 0.5,
            'points' => [10, 11],
            'guideline_id' => $guideline->id,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('guideline_id');
    }

    public function testStoreGuidelineLabel()
    {
        $guideline = $this->createGuideline(['enforced' => true]);
        AnnotationGuidelineLabel::factory()->create([
            'annotation_guideline_id' => $guideline->id,
            'label_id' => $this->labelRoot()->id,
        ]);

        $this->beEditor();
        $this->json('POST', "/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::POINT->value,
            'label_id' => $this->labelChild()->id,
            'confidence' => 0.5,
            'points' => [10, 11],
            'guideline_id' => $guideline->id,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('label_id');

        $this->json('POST', "/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::POINT->value,
            'label_id' => $this->labelRoot()->id,
            'confidence' => 0.5,
            'points' => [10, 11],
            'guideline_id' => $guideline->id,
        ])
            ->assertSuccessful();
    }

    public function testStoreGuidelineOnlyShapes()
    {
        $guideline = $this->createGuideline([
            'enforced' => true,
            'only_shapes' => [Shape::CIRCLE->value],
        ]);

        $this->beEditor();
        $this->json('POST', "/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::POINT->value,
            'label_id' => $this->labelRoot()->id,
            'confidence' => 0.5,
            'points' => [10, 11],
            'guideline_id' => $guideline->id,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('shape');

        $this->json('POST', "/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::CIRCLE->value,
            'label_id' => $this->labelRoot()->id,
            'confidence' => 0.5,
            'points' => [10, 11, 5],
            'guideline_id' => $guideline->id,
        ])
            ->assertSuccessful();
    }

    public function testStoreGuidelineLabelShape()
    {
        $guideline = $this->createGuideline(['enforced' => true]);
        AnnotationGuidelineLabel::factory()->create([
            'annotation_guideline_id' => $guideline->id,
            'label_id' => $this->labelRoot()->id,
            'shape' => Shape::CIRCLE->value,
        ]);

        $this->beEditor();
        $this->json('POST', "/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::POINT->value,
            'label_id' => $this->labelRoot()->id,
            'confidence' => 0.5,
            'points' => [10, 11],
            'guideline_id' => $guideline->id,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('shape');

        $this->json('POST', "/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::CIRCLE->value,
            'label_id' => $this->labelRoot()->id,
            'confidence' => 0.5,
            'points' => [10, 11, 5],
            'guideline_id' => $guideline->id,
        ])
            ->assertSuccessful();
    }

    public function testStoreWithFeatureVectorGuideline()
    {
        [$label1, $label2] = $this->createLabelBotLabels();
        $guideline = $this->createGuideline(['enforced' => true]);
        AnnotationGuidelineLabel::factory()->create([
            'annotation_guideline_id' => $guideline->id,
            'label_id' => $label2->id,
        ]);

        $this->beEditor();
        $this->json('POST', "/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::POINT->value,
            'feature_vector' => range(1, 384),
            'confidence' => 0.5,
            'points' => [10, 11],
            'guideline_id' => $guideline->id,
        ])
            ->assertSuccessful()
            // label1 is the best match but not allowed by the guideline.
            ->assertJsonPath('labels.0.label_id', $label2->id)
            ->assertJsonPath('labelBOTLabels.0.id', $label1->id)
            ->assertJsonPath('labelBOTLabels.1.id', $label2->id)
            ->assertJsonMissingPath('labelBOTLabels.2');
    }

    public function testStoreWithFeatureVectorGuidelineShape()
    {
        [$label1, $label2] = $this->createLabelBotLabels();
        $guideline = $this->createGuideline(['enforced' => true]);
        AnnotationGuidelineLabel::factory()->create([
            'annotation_guideline_id' => $guideline->id,
            'label_id' => $label1->id,
            'shape' => Shape::CIRCLE->value,
        ]);
        AnnotationGuidelineLabel::factory()->create([
            'annotation_guideline_id' => $guideline->id,
            'label_id' => $label2->id,
        ]);

        $this->beEditor();
        $this->json('POST', "/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::POINT->value,
            'feature_vector' => range(1, 384),
            'confidence' => 0.5,
            'points' => [10, 11],
            'guideline_id' => $guideline->id,
        ])
            ->assertSuccessful()
            // label1 is the best match but requires another shape.
            ->assertJsonPath('labels.0.label_id', $label2->id);
    }

    public function testStoreWithFeatureVectorGuidelineNoneAllowed()
    {
        $this->createLabelBotLabels();
        $guideline = $this->createGuideline(['enforced' => true]);
        AnnotationGuidelineLabel::factory()->create([
            'annotation_guideline_id' => $guideline->id,
            'label_id' => $this->labelRoot()->id,
        ]);

        $this->beEditor();
        $this->json('POST', "/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::POINT->value,
            'feature_vector' => range(1, 384),
            'confidence' => 0.5,
            'points' => [10, 11],
            'guideline_id' => $guideline->id,
        ])
            ->assertStatus(404);

        $this->assertSame(1, $this->image->annotations()->count());
    }

    public function testStoreWithFeatureVectorGuidelineOnlyShapes()
    {
        $this->createLabelBotLabels();
        $guideline = $this->createGuideline([
            'enforced' => true,
            'only_shapes' => [Shape::CIRCLE->value],
        ]);

        $this->beEditor();
        $this->json('POST', "/api/v1/images/{$this->image->id}/annotations", [
            'shape' => Shape::POINT->value,
            'feature_vector' => range(1, 384),
            'confidence' => 0.5,
            'points' => [10, 11],
            'guideline_id' => $guideline->id,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('shape');
    }

    public function testUpdateDenyWholeFrameShape()
    {
        $this->beAdmin();
        $this->annotation->points = [10, 11];
        $this->annotation->shape = Shape::POINT;
        $this->annotation->save();

        $this->putJson("api/v1/image-annotations/{$this->annotation->id}", [
            'shape' => Shape::WHOLE_FRAME->value,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('shape');

        $this->putJson("api/v1/image-annotations/{$this->annotation->id}", [
            'shape' => Shape::WHOLE_FRAME->value,
            'points' => [],
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('shape');

        $this->annotation->refresh();
        $this->assertSame(Shape::POINT, $this->annotation->shape);
    }

    public function testUpdateGuidelineRequired()
    {
        $guideline = $this->createGuideline(['enforced' => true]);
        $this->annotation->points = [10, 11];
        $this->annotation->shape = Shape::POINT;
        $this->annotation->save();

        $this->beEditor();
        $this->putJson("api/v1/image-annotations/{$this->annotation->id}", [
            'shape' => Shape::CIRCLE->value,
            'points' => [10, 11, 5],
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('guideline_id');

        $this->putJson("api/v1/image-annotations/{$this->annotation->id}", [
            'shape' => Shape::CIRCLE->value,
            'points' => [10, 11, 5],
            'guideline_id' => $guideline->id,
        ])
            ->assertStatus(200);
    }

    public function testUpdateGuidelinePointsOnly()
    {
        $this->createGuideline(['enforced' => true]);
        $this->annotation->points = [10, 11];
        $this->annotation->shape = Shape::POINT;
        $this->annotation->save();

        $this->beEditor();
        // New points of the same shape don't require a guideline.
        $this->putJson("api/v1/image-annotations/{$this->annotation->id}", [
            'points' => [20, 21],
        ])
            ->assertStatus(200);

        $this->putJson("api/v1/image-annotations/{$this->annotation->id}", [
            'shape' => Shape::POINT->value,
            'points' => [30, 31],
        ])
            ->assertStatus(200);
    }

    public function testUpdateGuidelineOnlyShapes()
    {
        $guideline = $this->createGuideline([
            'enforced' => true,
            'only_shapes' => [Shape::CIRCLE->value],
        ]);
        $this->annotation->points = [10, 20, 30, 40];
        $this->annotation->shape = Shape::LINE;
        $this->annotation->save();
        ImageAnnotationLabelTest::create([
            'annotation_id' => $this->annotation->id,
            'label_id' => $this->labelRoot()->id,
        ]);

        $this->beEditor();
        $this->putJson("api/v1/image-annotations/{$this->annotation->id}", [
            'shape' => Shape::POINT->value,
            'points' => [10, 11],
            'guideline_id' => $guideline->id,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('shape');

        $this->putJson("api/v1/image-annotations/{$this->annotation->id}", [
            'shape' => Shape::CIRCLE->value,
            'points' => [10, 11, 5],
            'guideline_id' => $guideline->id,
        ])
            ->assertStatus(200);
    }

    public function testUpdateGuidelineLabelShape()
    {
        $guideline = $this->createGuideline(['enforced' => true]);
        AnnotationGuidelineLabel::factory()->create([
            'annotation_guideline_id' => $guideline->id,
            'label_id' => $this->labelRoot()->id,
            'shape' => Shape::CIRCLE->value,
        ]);
        $this->annotation->points = [10, 20, 30, 40];
        $this->annotation->shape = Shape::LINE;
        $this->annotation->save();
        ImageAnnotationLabelTest::create([
            'annotation_id' => $this->annotation->id,
            'label_id' => $this->labelRoot()->id,
        ]);
        ImageAnnotationLabelTest::create([
            'annotation_id' => $this->annotation->id,
            'label_id' => $this->labelChild()->id,
        ]);

        $this->beEditor();
        $this->putJson("api/v1/image-annotations/{$this->annotation->id}", [
            'shape' => Shape::POINT->value,
            'points' => [10, 11],
            'guideline_id' => $guideline->id,
        ])
            // The shape of labelRoot does not match.
            ->assertStatus(422)
            ->assertJsonValidationErrors('shape');

        $this->putJson("api/v1/image-annotations/{$this->annotation->id}", [
            'shape' => Shape::CIRCLE->value,
            'points' => [10, 11, 5],
            'guideline_id' => $guideline->id,
        ])
            ->assertStatus(200);
    }

    public function testUpdate()
    {
        $this->update('api/v1/image-annotations');
    }

    public function testUpdateLegacy()
    {
        $this->update('api/v1/annotations');
    }

    public function update($url)
    {
        $id = $this->annotation->id;

        $this->doTestApiRoute('PUT', "{$url}/{$id}");

        $this->beUser();
        $response = $this->put("{$url}/{$id}");
        $response->assertStatus(403);

        $this->annotation->points = [10, 10];
        $this->annotation->save();

        $this->beAdmin();
        $response = $this->put("{$url}/{$id}", ['points' => [10, 15]]);
        $response->assertStatus(200);

        $this->annotation = $this->annotation->fresh();

        $this->assertSame(2, sizeof($this->annotation->points));
        $this->assertSame(15, $this->annotation->points[1]);

        $response = $this->json('PUT', "{$url}/{$id}", ['points' => [20, 25]]);
        $response->assertStatus(200);

        $this->annotation = $this->annotation->fresh();

        $this->assertSame(2, sizeof($this->annotation->points));
        $this->assertSame(25, $this->annotation->points[1]);
        // The shape is kept if only the points are updated.
        $this->assertSame(Shape::POINT, $this->annotation->shape);
    }

    public function testUpdateInvalidPoints()
    {
        $this->beAdmin();

        $this->annotation->points = [0, 1, 2, 3, 4, 5, 6, 7];
        $this->annotation->shape = Shape::RECTANGLE;
        $this->annotation->save();

        $response = $this->json('PUT', "api/v1/image-annotations/{$this->annotation->id}", ['points' => [844.69, 1028.44, 844.69, 1028.44, 844.69, 1028.44, 844.69, 1028.44]]);
        $response->assertStatus(422);

        $this->annotation->points = [0, 1, 2, 3, 4, 5, 6, 7];
        $this->annotation->shape = Shape::LINE;
        $this->annotation->save();

        $response = $this->json('PUT', "api/v1/image-annotations/{$this->annotation->id}", ['points' => [844.69, 1028.44, 844.69, 1028.44, 844.69, 1028.44, 844.69, 1028.44]]);
        $response->assertStatus(422);
    }

    public function testUpdateValidatePoints()
    {
        $this->updateValidatePoints('api/v1/image-annotations');
    }

    public function testUpdateValidatePointsLegacy()
    {
        $this->updateValidatePoints('api/v1/annotations');
    }

    public function updateValidatePoints($url)
    {
        $id = $this->annotation->id;
        $this->annotation->shape = Shape::POINT;
        $this->annotation->save();

        $this->beAdmin();
        $response = $this->json('PUT', "{$url}/{$id}", ['points' => [10, 15, 100, 200]]);
        // invalid number of points
        $response->assertStatus(422);

        // Points must be array.
        $this->json('PUT', "{$url}/{$id}")
            ->assertStatus(422);
    }

    public function testUpdateChangeShape()
    {
        $this->updateChangeShape('api/v1/image-annotations');
    }

    public function testUpdateChangeShapeLegacy()
    {
        $this->updateChangeShape('api/v1/annotations');
    }

    public function updateChangeShape($url)
    {
        $id = $this->annotation->id;
        $this->annotation->points = [100, 200];
        $this->annotation->shape = Shape::POINT;
        $this->annotation->save();

        $this->beEditor();
        // invalid points for a circle
        $this->putJson("{$url}/{$id}", ['shape' => Shape::CIRCLE->value])
            ->assertStatus(422);

        $this
            ->putJson("{$url}/{$id}", [
                'shape' => Shape::CIRCLE->value,
                'points' => [100, 200, 300],
            ])
            ->assertStatus(200);

        $this->annotation->refresh();
        $this->assertSame(Shape::CIRCLE, $this->annotation->shape);

        // Form-encoded requests send the shape as string.
        $this
            ->put("{$url}/{$id}", [
                'shape' => (string) Shape::POINT->value,
                'points' => [100, 200],
            ])
            ->assertStatus(200);

        $this->annotation->refresh();
        $this->assertSame(Shape::POINT, $this->annotation->shape);
    }

    public function testDestroy()
    {
        $this->destroy('api/v1/image-annotations');
    }

    public function testDestroyLegacy()
    {
        $this->destroy('api/v1/annotations');
    }

    public function destroy($url)
    {
        $id = $this->annotation->id;

        $this->doTestApiRoute('DELETE', "{$url}/{$id}");

        $this->beUser();
        $response = $this->delete("{$url}/{$id}");
        $response->assertStatus(403);

        $this->assertNotNull($this->annotation->fresh());

        $this->beAdmin();
        $response = $this->delete("{$url}/{$id}");
        $response->assertStatus(200);

        $this->assertNull($this->annotation->fresh());

        $this->annotation = ImageAnnotationTest::create();
        $this->project()->volumes()->attach($this->annotation->image->volume);
        $id = $this->annotation->id;

        $this->beUser();
        $response = $this->delete("{$url}/{$id}");
        $response->assertStatus(403);

        $this->beGuest();
        $response = $this->delete("{$url}/{$id}");
        $response->assertStatus(403);

        $this->beEditor();
        $response = $this->delete("{$url}/{$id}");
        $response->assertStatus(200);

        // admin could delete but the annotation was already deleted
        $this->beAdmin();
        $response = $this->delete("{$url}/{$id}");
        $response->assertStatus(404);
    }

    protected function createGuideline(array $attrs = []): AnnotationGuideline
    {
        return AnnotationGuideline::factory()->create(array_merge([
            'project_id' => $this->project()->id,
        ], $attrs));
    }

    /**
     * Create two labels with feature vectors where the first is the best LabelBOT match
     * for the feature vector range(1, 384).
     */
    protected function createLabelBotLabels(): array
    {
        $label1 = LabelTest::create();
        $this->project()->labelTrees()->attach($label1->label_tree_id);
        ImageAnnotationLabelFeatureVector::factory()->create([
            'volume_id' => $this->volume()->id,
            'label_id' => $label1->id,
            'label_tree_id' => $label1->label_tree_id,
            'vector' => range(1, 384),
        ]);

        $label2 = LabelTest::create();
        $this->project()->labelTrees()->attach($label2->label_tree_id);
        ImageAnnotationLabelFeatureVector::factory()->create([
            'volume_id' => $this->volume()->id,
            'label_id' => $label2->id,
            'label_tree_id' => $label2->label_tree_id,
            'vector' => range(384, 384 * 2 - 1),
        ]);

        return [$label1, $label2];
    }
}
