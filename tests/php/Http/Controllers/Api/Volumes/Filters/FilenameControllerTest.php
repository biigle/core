<?php

namespace Biigle\Tests\Http\Controllers\Api\Volumes\Filters;

use ApiTestCase;
use Biigle\Enums\MediaType;
use Biigle\Tests\ImageTest;
use Biigle\Tests\VideoTest;

class FilenameControllerTest extends ApiTestCase
{
    public function testIndexImage()
    {
        $vid = $this->volume()->id;

        $image = ImageTest::create([
            'volume_id' => $vid,
            'filename' => 'abcde.jpg',
        ]);
        $image2 = ImageTest::create([
            'volume_id' => $vid,
            'filename' => 'bcdef.jpg',
        ]);
        $image3 = ImageTest::create([
            'volume_id' => $vid,
            'filename' => '12345.jpg',
        ]);

        $this->doTestApiRoute('GET', "/api/v1/volumes/{$vid}/files/filter/filename/a*");

        $this->beUser();
        $response = $this->get("/api/v1/volumes/{$vid}/files/filter/filename/a*");
        $response->assertStatus(403);

        $this->beGuest();
        $response = $this->json('GET', "/api/v1/volumes/{$vid}/files/filter/filename/xyz.jpg")
            ->assertExactJson([]);
        $response->assertStatus(200);

        $response = $this->json('GET', "/api/v1/volumes/{$vid}/files/filter/filename/abcde.jpg")
            ->assertExactJson([$image->id]);
        $response->assertStatus(200);

        $response = $this->json('GET', "/api/v1/volumes/{$vid}/files/filter/filename/a*")
            ->assertExactJson([$image->id]);
        $response->assertStatus(200);

        $response = $this->json('GET', "/api/v1/volumes/{$vid}/files/filter/filename/*cde*")
            ->assertSimilarJson([$image->id, $image2->id]);
        $response->assertStatus(200);

        $response = $this->json('GET', "/api/v1/volumes/{$vid}/files/filter/filename/*.jpg")
            ->assertSimilarJson([$image->id, $image2->id, $image3->id]);
        $response->assertStatus(200);

        $response = $this->json('GET', "/api/v1/volumes/{$vid}/files/filter/filename/***.jpg")
            ->assertSimilarJson([$image->id, $image2->id, $image3->id]);
        $response->assertStatus(200);
    }

    public function testIndexEscape()
    {
        $vid = $this->volume()->id;

        $image1 = ImageTest::create([
            'volume_id' => $vid,
            'filename' => 'abcde.jpg',
        ]);
        $image2 = ImageTest::create([
            'volume_id' => $vid,
            'filename' => '/.jpg',
        ]);
        $image3 = ImageTest::create([
            'volume_id' => $vid,
            'filename' => '%2F.jpg', // encodeURIComponent("/") yields "%2F"
        ]);

        $this->beGuest();

        $response = $this->json('GET', "/api/v1/volumes/{$vid}/files/filter/filename/*cde*%5C")
            ->assertExactJson([]);
        $response->assertStatus(200);

        $pattern = rawurlencode("/.jpg");
        $response = $this->json('GET', "/api/v1/volumes/{$vid}/files/filter/filename/$pattern")
            ->assertExactJson([$image2->id]);
        $response->assertStatus(200);

        $pattern = rawurlencode("%2F.jpg");
        $response = $this->json('GET', "/api/v1/volumes/{$vid}/files/filter/filename/$pattern")
            ->assertExactJson([$image3->id]);
        $response->assertStatus(200);
    }

    public function testIndexVideo()
    {
        $vid = $this->volume(['media_type' => MediaType::VIDEO])->id;

        $video = VideoTest::create([
            'volume_id' => $vid,
            'filename' => 'abcde.mp4',
        ]);
        $video2 = VideoTest::create([
            'volume_id' => $vid,
            'filename' => 'bcdef.mp4',
        ]);
        $video3 = VideoTest::create([
            'volume_id' => $vid,
            'filename' => '12345.mp4',
        ]);

        $this->beGuest();
        $response = $this->json('GET', "/api/v1/volumes/{$vid}/files/filter/filename/xyz.mp4")
            ->assertExactJson([]);
        $response->assertStatus(200);

        $response = $this->json('GET', "/api/v1/volumes/{$vid}/files/filter/filename/abcde.mp4")
            ->assertExactJson([$video->id]);
        $response->assertStatus(200);

        $response = $this->json('GET', "/api/v1/volumes/{$vid}/files/filter/filename/a*")
            ->assertExactJson([$video->id]);
        $response->assertStatus(200);

        $response = $this->json('GET', "/api/v1/volumes/{$vid}/files/filter/filename/*cde*")
            ->assertSimilarJson([$video->id, $video2->id]);
        $response->assertStatus(200);

        $response = $this->json('GET', "/api/v1/volumes/{$vid}/files/filter/filename/*.mp4")
            ->assertSimilarJson([$video->id, $video2->id, $video3->id]);
        $response->assertStatus(200);

        $response = $this->json('GET', "/api/v1/volumes/{$vid}/files/filter/filename/***.mp4")
            ->assertSimilarJson([$video->id, $video2->id, $video3->id]);
        $response->assertStatus(200);
    }

    public function testIndexCommaSeparatedImageFilenames()
    {
        $img = $this->volume()->id;

        $image = ImageTest::create([
            'volume_id' => $img,
            'filename' => 'a.jpg',
        ]);
        $image2 = ImageTest::create([
            'volume_id' => $img,
            'filename' => 'b.jpg',
        ]);

        $this->beGuest();
        $response = $this->json('GET', "/api/v1/volumes/{$img}/files/filter/filename/a.jpg")
            ->assertExactJson([$image->id]);
        $response->assertStatus(200);

        $response = $this->json('GET', "/api/v1/volumes/{$img}/files/filter/filename/a.jpg%2Cb.jpg")
            ->assertExactJson([$image->id, $image2->id]);
        $response->assertStatus(200);

        $response = $this->json('GET', "/api/v1/volumes/{$img}/files/filter/filename/%2C%2C%20%20a.jpg%2Cb.jpg%20")
            ->assertExactJson([$image->id, $image2->id]);
        $response->assertStatus(200);
    }

    public function testIndexQuotedFilenamesWithComma()
    {
        $id = $this->volume()->id;

        $image = ImageTest::create([
            'volume_id' => $id,
            'filename' => '1,2.jpg',
        ]);
        $image2 = ImageTest::create([
            'volume_id' => $id,
            'filename' => '2.jpg',
        ]);
        $image3 = ImageTest::create([
            'volume_id' => $id,
            'filename' => '3.jpg',
        ]);

        $this->beGuest();

        $pattern = rawurlencode('"1,2.jpg"');
        $this->json('GET', "/api/v1/volumes/{$id}/files/filter/filename/{$pattern}")
            ->assertStatus(200)
            ->assertExactJson([$image->id]);

        $pattern = rawurlencode('"1,2.jpg", 3.jpg');
        $this->json('GET', "/api/v1/volumes/{$id}/files/filter/filename/{$pattern}")
            ->assertStatus(200)
            ->assertSimilarJson([$image->id, $image3->id]);

        $pattern = rawurlencode('"3.jpg"');
        $this->json('GET', "/api/v1/volumes/{$id}/files/filter/filename/{$pattern}")
            ->assertStatus(200)
            ->assertExactJson([$image3->id]);
    }

    public function testIndexCommaSeparatedVideoFilenames()
    {
        $vid = $this->volume(['media_type' => MediaType::VIDEO])->id;

        $video = VideoTest::create([
            'volume_id' => $vid,
            'filename' => 'a.mp4',
        ]);
        $video2 = VideoTest::create([
            'volume_id' => $vid,
            'filename' => 'b.mp4',
        ]);

        $this->beGuest();

        $response = $this->json('GET', "/api/v1/volumes/{$vid}/files/filter/filename/a.mp4%2Cb.mp4")
            ->assertExactJson([$video->id, $video2->id]);
        $response->assertStatus(200);

        $response = $this->json('GET', "/api/v1/volumes/{$vid}/files/filter/filename/%2C%2C%20%20a.mp4%2Cb.mp4%20")
            ->assertExactJson([$video->id, $video2->id]);
        $response->assertStatus(200);
    }
}
