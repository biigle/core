<?php

namespace Biigle\Tests\Http\Controllers\Api\Volumes\Filters;

use ApiTestCase;
use Biigle\Enums\MediaType;
use Biigle\Tests\ImageLabelTest;
use Biigle\Tests\ImageTest;
use Biigle\Tests\VideoLabelTest;
use Biigle\Tests\VideoTest;

class AnyFileLabelControllerTest extends ApiTestCase
{
    public function testIndexImage()
    {
        $id = $this->volume()->id;

        $image = ImageTest::create(['volume_id' => $id]);
        ImageLabelTest::create(['image_id' => $image->id]);
        // this image shouldn't appear
        ImageTest::create(['volume_id' => $id, 'filename' => 'b.jpg']);

        $this->doTestApiRoute('GET', "/api/v1/volumes/{$id}/files/filter/labels");

        $this->beUser();
        $response = $this->get("/api/v1/volumes/{$id}/files/filter/labels");
        $response->assertStatus(403);

        $this->beGuest();
        $this->get("/api/v1/volumes/{$id}/files/filter/labels")
            ->assertStatus(200)
            ->assertExactJson([$image->id]);
    }

    public function testIndexVideo()
    {
        $id = $this->volume(['media_type' => MediaType::VIDEO])->id;

        $video = VideoTest::create(['volume_id' => $id]);
        VideoLabelTest::create(['video_id' => $video->id]);
        // this video shouldn't appear
        VideoTest::create(['volume_id' => $id, 'filename' => 'b.jpg']);

        $this->beGuest();
        $this->get("/api/v1/volumes/{$id}/files/filter/labels")
            ->assertStatus(200)
            ->assertExactJson([$video->id]);
    }

    public function testIndexCountRestrictionImage()
    {
        $id = $this->volume()->id;

        $image1 = ImageTest::create(['volume_id' => $id, 'filename' => 'a.jpg']);
        ImageLabelTest::create(['image_id' => $image1->id]);
        ImageLabelTest::create(['image_id' => $image1->id]);

        $image2 = ImageTest::create(['volume_id' => $id, 'filename' => 'b.jpg']);
        ImageLabelTest::create(['image_id' => $image2->id]);

        $image3 = ImageTest::create(['volume_id' => $id, 'filename' => 'c.jpg']);

        $url = "/api/v1/volumes/{$id}/files/filter/labels";
        $this->beGuest();

        $this->get("{$url}?operator=gt&count=1")->assertExactJson([$image1->id]);
        $this->get("{$url}?operator=eq&count=1")->assertExactJson([$image2->id]);
        $this->get("{$url}?operator=eq&count=0")->assertExactJson([$image3->id]);
        $response = $this->get("{$url}?operator=lt&count=2");
        $this->assertEqualsCanonicalizing([$image2->id, $image3->id], $response->json());
        $this->getJson("{$url}?operator=foo&count=1")->assertStatus(422);
    }

    public function testIndexCountRestrictionVideo()
    {
        $id = $this->volume(['media_type' => MediaType::VIDEO])->id;

        $video1 = VideoTest::create(['volume_id' => $id, 'filename' => 'a.mp4']);
        VideoLabelTest::create(['video_id' => $video1->id]);
        VideoLabelTest::create(['video_id' => $video1->id]);

        $video2 = VideoTest::create(['volume_id' => $id, 'filename' => 'b.mp4']);

        $url = "/api/v1/volumes/{$id}/files/filter/labels";
        $this->beGuest();

        $this->get("{$url}?operator=gt&count=1")->assertExactJson([$video1->id]);
        $this->get("{$url}?operator=lt&count=1")->assertExactJson([$video2->id]);
    }
}
