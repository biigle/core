<?php

namespace Biigle\Tests\Http\Controllers\Api\Annotations\Filters;

use ApiTestCase;
use Biigle\Enums\MediaType;
use Biigle\Tests\AnnotationSessionTest;
use Biigle\Tests\ImageAnnotationLabelTest;
use Biigle\Tests\ImageAnnotationTest;
use Biigle\Tests\ImageTest;
use Biigle\Tests\VideoAnnotationLabelTest;
use Biigle\Tests\VideoAnnotationTest;
use Biigle\Tests\VideoTest;
use Carbon\Carbon;

class AnnotationControllerTest extends ApiTestCase
{
    public function testIndexImage()
    {
        $id = $this->volume()->id;

        $image = ImageTest::create(['volume_id' => $id]);
        ImageAnnotationTest::create(['image_id' => $image->id]);
        // this image shouldn't appear
        ImageTest::create(['volume_id' => $id, 'filename' => 'b.jpg']);

        $this->doTestApiRoute('GET', "/api/v1/volumes/{$id}/files/filter/annotations");

        $this->beUser();
        $response = $this->get("/api/v1/volumes/{$id}/files/filter/annotations");
        $response->assertStatus(403);

        $this->beGuest();
        $response = $this->get("/api/v1/volumes/{$id}/files/filter/annotations")
            ->assertExactJson([$image->id]);
        $response->assertStatus(200);
    }

    public function testIndexAnnotationSessionImage()
    {
        $id = $this->volume()->id;

        $image = ImageTest::create(['volume_id' => $id]);
        $a = ImageAnnotationTest::create([
            'image_id' => $image->id,
            'created_at' => '2010-01-01',
        ]);
        ImageAnnotationLabelTest::create([
            'annotation_id' => $a->id,
            'user_id' => $this->guest()->id,
        ]);

        $session = AnnotationSessionTest::create([
            'volume_id' => $id,
            'starts_at' => Carbon::today(),
            'ends_at' => Carbon::tomorrow(),
            'hide_own_annotations' => true,
            'hide_other_users_annotations' => false,
        ]);

        $this->beGuest();
        $response = $this->get("/api/v1/volumes/{$id}/files/filter/annotations")
            ->assertJsonMissing([]);

        $session->users()->attach($this->guest());
        $response = $this->get("/api/v1/volumes/{$id}/files/filter/annotations")
            ->assertExactJson([]);

        $a = ImageAnnotationTest::create([
            'image_id' => $image->id,
            'created_at' => Carbon::today(),
        ]);
        ImageAnnotationLabelTest::create([
            'annotation_id' => $a->id,
            'user_id' => $this->guest()->id,
        ]);

        $response = $this->get("/api/v1/volumes/{$id}/files/filter/annotations")
            ->assertExactJson([$image->id]);
    }

    public function testIndexVideo()
    {
        $id = $this->volume(['media_type' => MediaType::VIDEO])->id;

        $video = VideoTest::create(['volume_id' => $id]);
        VideoAnnotationTest::create(['video_id' => $video->id]);
        // this video shouldn't appear
        VideoTest::create(['volume_id' => $id, 'filename' => 'b.mp4']);

        $this->beGuest();
        $this->getJson("/api/v1/volumes/{$id}/files/filter/annotations")
            ->assertStatus(200)
            ->assertExactJson([$video->id]);
    }

    public function testIndexAnnotationSessionVideo()
    {
        $id = $this->volume(['media_type' => MediaType::VIDEO])->id;

        $video = VideoTest::create(['volume_id' => $id]);
        $a = VideoAnnotationTest::create([
            'video_id' => $video->id,
            'created_at' => Carbon::today(),
        ]);
        VideoAnnotationLabelTest::create([
            'annotation_id' => $a->id,
            'user_id' => $this->guest()->id,
        ]);

        $session = AnnotationSessionTest::create([
            'volume_id' => $id,
            'starts_at' => Carbon::today(),
            'ends_at' => Carbon::tomorrow(),
            'hide_own_annotations' => true,
            'hide_other_users_annotations' => false,
        ]);
        $session->users()->attach($this->guest());

        $this->beGuest();

        $response = $this->get("/api/v1/volumes/{$id}/files/filter/annotations")
            ->assertExactJson([$video->id]);
    }

    public function testIndexCountRestrictionImage()
    {
        $id = $this->volume()->id;

        $image1 = ImageTest::create(['volume_id' => $id, 'filename' => 'a.jpg']);
        ImageAnnotationTest::create(['image_id' => $image1->id]);
        ImageAnnotationTest::create(['image_id' => $image1->id]);
        ImageAnnotationTest::create(['image_id' => $image1->id]);

        // An annotation with multiple labels counts as one annotation.
        $image2 = ImageTest::create(['volume_id' => $id, 'filename' => 'b.jpg']);
        $annotation = ImageAnnotationTest::create(['image_id' => $image2->id]);
        ImageAnnotationLabelTest::create(['annotation_id' => $annotation->id]);
        ImageAnnotationLabelTest::create(['annotation_id' => $annotation->id]);

        $image3 = ImageTest::create(['volume_id' => $id, 'filename' => 'c.jpg']);

        $url = "/api/v1/volumes/{$id}/files/filter/annotations";
        $this->beGuest();

        $this->get("{$url}?operator=gt&count=2")->assertExactJson([$image1->id]);
        $this->get("{$url}?operator=eq&count=1")->assertExactJson([$image2->id]);
        $this->get("{$url}?operator=eq&count=0")->assertExactJson([$image3->id]);
        $response = $this->get("{$url}?operator=lt&count=3");
        $this->assertEqualsCanonicalizing([$image2->id, $image3->id], $response->json());
        $this->getJson("{$url}?operator=gt")->assertStatus(422);
    }

    public function testIndexCountRestrictionVideo()
    {
        $id = $this->volume(['media_type' => MediaType::VIDEO])->id;

        $video1 = VideoTest::create(['volume_id' => $id, 'filename' => 'a.mp4']);
        VideoAnnotationTest::create(['video_id' => $video1->id]);
        VideoAnnotationTest::create(['video_id' => $video1->id]);

        $video2 = VideoTest::create(['volume_id' => $id, 'filename' => 'b.mp4']);

        $url = "/api/v1/volumes/{$id}/files/filter/annotations";
        $this->beGuest();

        $this->get("{$url}?operator=gt&count=1")->assertExactJson([$video1->id]);
        $this->get("{$url}?operator=lt&count=2")->assertExactJson([$video2->id]);
    }
}
