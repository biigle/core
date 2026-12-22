<?php

namespace Biigle\Tests\Http\Controllers\Api\Volumes\Filters;

use ApiTestCase;
use Biigle\Enums\MediaType;
use Biigle\Tests\ImageLabelTest;
use Biigle\Tests\ImageTest;
use Biigle\Tests\VideoLabelTest;
use Biigle\Tests\VideoTest;

class FileLabelUserControllerTest extends ApiTestCase
{
    public function testIndexImage()
    {
        $vid = $this->volume()->id;

        $image = ImageTest::create(['volume_id' => $vid]);
        $label = ImageLabelTest::create([
            'image_id' => $image->id,
            'user_id' => $this->editor()->id,
        ]);
        $uid = $this->editor()->id;

        // this image shouldn't appear
        $image2 = ImageTest::create(['volume_id' => $vid, 'filename' => 'b.jpg']);
        $label = ImageLabelTest::create([
            'image_id' => $image->id,
            'user_id' => $this->admin()->id,
        ]);

        $this->doTestApiRoute('GET', "/api/v1/volumes/{$vid}/files/filter/labels/users/{$uid}");

        $this->beUser();
        $this->get("/api/v1/volumes/{$vid}/files/filter/labels/users/{$uid}")
            ->assertStatus(403);

        $this->beGuest();
        $this->get("/api/v1/volumes/{$vid}/files/filter/labels/users/{$uid}")
            ->assertStatus(200)
            ->assertExactJson([$image->id]);
    }

    public function testIndexVideo()
    {
        $vid = $this->volume(['media_type' => MediaType::VIDEO])->id;

        $video = VideoTest::create(['volume_id' => $vid]);
        $label = VideoLabelTest::create([
            'video_id' => $video->id,
            'user_id' => $this->editor()->id,
        ]);
        $uid = $this->editor()->id;

        // this video shouldn't appear
        $video2 = VideoTest::create(['volume_id' => $vid, 'filename' => 'b.jpg']);
        $label = VideoLabelTest::create([
            'video_id' => $video->id,
            'user_id' => $this->admin()->id,
        ]);

        $this->doTestApiRoute('GET', "/api/v1/volumes/{$vid}/files/filter/labels/users/{$uid}");

        $this->beUser();
        $this->get("/api/v1/volumes/{$vid}/files/filter/labels/users/{$uid}")
            ->assertStatus(403);

        $this->beGuest();
        $this->get("/api/v1/volumes/{$vid}/files/filter/labels/users/{$uid}")
            ->assertStatus(200)
            ->assertExactJson([$video->id]);
    }

    public function testIndexCountRestrictionImage()
    {
        $vid = $this->volume()->id;
        $uid = $this->editor()->id;

        $image1 = ImageTest::create(['volume_id' => $vid, 'filename' => 'a.jpg']);
        ImageLabelTest::create(['image_id' => $image1->id, 'user_id' => $uid]);
        ImageLabelTest::create(['image_id' => $image1->id, 'user_id' => $uid]);

        $image2 = ImageTest::create(['volume_id' => $vid, 'filename' => 'b.jpg']);
        ImageLabelTest::create(['image_id' => $image2->id, 'user_id' => $uid]);
        ImageLabelTest::create(['image_id' => $image2->id, 'user_id' => $this->admin()->id]);

        $image3 = ImageTest::create(['volume_id' => $vid, 'filename' => 'c.jpg']);

        $url = "/api/v1/volumes/{$vid}/files/filter/labels/users/{$uid}";
        $this->beGuest();

        $this->get("{$url}?operator=gt&count=1")->assertExactJson([$image1->id]);
        $this->get("{$url}?operator=eq&count=1")->assertExactJson([$image2->id]);
        $response = $this->get("{$url}?operator=lt&count=2");
        $this->assertEqualsCanonicalizing([$image2->id, $image3->id], $response->json());
        $this->getJson("{$url}?operator=lt&count=-1")->assertStatus(422);
    }

    public function testIndexCountRestrictionVideo()
    {
        $vid = $this->volume(['media_type' => MediaType::VIDEO])->id;
        $uid = $this->editor()->id;

        $video1 = VideoTest::create(['volume_id' => $vid, 'filename' => 'a.mp4']);
        VideoLabelTest::create(['video_id' => $video1->id, 'user_id' => $uid]);
        VideoLabelTest::create(['video_id' => $video1->id, 'user_id' => $uid]);

        $video2 = VideoTest::create(['volume_id' => $vid, 'filename' => 'b.mp4']);
        VideoLabelTest::create(['video_id' => $video2->id, 'user_id' => $uid]);

        $video3 = VideoTest::create(['volume_id' => $vid, 'filename' => 'c.mp4']);

        $url = "/api/v1/volumes/{$vid}/files/filter/labels/users/{$uid}";
        $this->beGuest();

        $this->get("{$url}?operator=gt&count=1")->assertExactJson([$video1->id]);
        $response = $this->get("{$url}?operator=lt&count=2");
        $this->assertEqualsCanonicalizing([$video2->id, $video3->id], $response->json());
    }
}
