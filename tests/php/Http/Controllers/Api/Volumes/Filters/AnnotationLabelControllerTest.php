<?php

namespace Biigle\Tests\Http\Controllers\Api\Volumes\Filters;

use ApiTestCase;
use Biigle\Enums\MediaType;
use Biigle\Tests\AnnotationSessionTest;
use Biigle\Tests\ImageAnnotationLabelTest;
use Biigle\Tests\ImageAnnotationTest;
use Biigle\Tests\ImageTest;
use Biigle\Tests\LabelTest;
use Biigle\Tests\VideoAnnotationLabelTest;
use Biigle\Tests\VideoAnnotationTest;
use Biigle\Tests\VideoTest;
use Carbon\Carbon;

class AnnotationLabelControllerTest extends ApiTestCase
{
    public function testIndexImage()
    {
        $tid = $this->volume()->id;

        $image = ImageTest::create(['volume_id' => $tid]);
        $annotation = ImageAnnotationTest::create(['image_id' => $image->id]);
        $label = LabelTest::create();
        ImageAnnotationLabelTest::create([
            'annotation_id' => $annotation->id,
            'label_id' => $label->id,
        ]);
        // image ID should be returned only once, no matter how often the label is present
        ImageAnnotationLabelTest::create([
            'annotation_id' => $annotation->id,
            'label_id' => $label->id,
        ]);

        $lid = $label->id;

        // this image shouldn't appear
        $image2 = ImageTest::create(['volume_id' => $tid, 'filename' => 'b.jpg']);
        $annotation = ImageAnnotationTest::create(['image_id' => $image2->id]);
        ImageAnnotationLabelTest::create([
            'annotation_id' => $annotation->id,
            'user_id' => $this->admin()->id,
        ]);

        $this->doTestApiRoute('GET', "/api/v1/volumes/{$tid}/files/filter/annotation-label/{$lid}");

        $this->beUser();
        $response = $this->get("/api/v1/volumes/{$tid}/files/filter/annotation-label/{$lid}");
        $response->assertStatus(403);

        $this->beGuest();
        $response = $this->get("/api/v1/volumes/{$tid}/files/filter/annotation-label/{$lid}")
            ->assertExactJson([$image->id]);
        $response->assertStatus(200);
    }

    public function testIndexAnnotationSessionImage()
    {
        $tid = $this->volume()->id;

        $session = AnnotationSessionTest::create([
            'volume_id' => $tid,
            'starts_at' => Carbon::today(),
            'ends_at' => Carbon::tomorrow(),
            'hide_own_annotations' => true,
            'hide_other_users_annotations' => false,
        ]);

        $image = ImageTest::create(['volume_id' => $tid]);
        $annotation = ImageAnnotationTest::create([
            'image_id' => $image->id,
            'created_at' => Carbon::yesterday(),
        ]);
        $label = ImageAnnotationLabelTest::create([
            'annotation_id' => $annotation->id,
            'user_id' => $this->editor()->id,
        ]);

        $lid = $label->label_id;

        $this->beEditor();
        $response = $this->get("/api/v1/volumes/{$tid}/files/filter/annotation-label/{$lid}")
            ->assertExactJson([$image->id]);

        $session->users()->attach($this->editor());
        $response = $this->get("/api/v1/volumes/{$tid}/files/filter/annotation-label/{$lid}")
            ->assertExactJson([]);
    }

    public function testIndexVideo()
    {
        $tid = $this->volume(['media_type' => MediaType::VIDEO])->id;

        $video = VideoTest::create(['volume_id' => $tid]);
        $annotation = VideoAnnotationTest::create(['video_id' => $video->id]);
        $label = LabelTest::create();
        VideoAnnotationLabelTest::create([
            'annotation_id' => $annotation->id,
            'label_id' => $label->id,
        ]);
        // video ID should be returned only once, no matter how often the label is present
        VideoAnnotationLabelTest::create([
            'annotation_id' => $annotation->id,
            'label_id' => $label->id,
        ]);

        $lid = $label->id;

        // this video shouldn't appear
        $video2 = VideoTest::create(['volume_id' => $tid, 'filename' => 'b.mp4']);
        $annotation = VideoAnnotationTest::create(['video_id' => $video2->id]);
        VideoAnnotationLabelTest::create([
            'annotation_id' => $annotation->id,
            'user_id' => $this->admin()->id,
        ]);

        $this->beGuest();
        $response = $this->get("/api/v1/volumes/{$tid}/files/filter/annotation-label/{$lid}")
            ->assertExactJson([$video->id]);
        $response->assertStatus(200);
    }

    public function testIndexAnnotationSessionVideo()
    {
        $tid = $this->volume(['media_type' => MediaType::VIDEO])->id;

        $session = AnnotationSessionTest::create([
            'volume_id' => $tid,
            'starts_at' => Carbon::today(),
            'ends_at' => Carbon::tomorrow(),
            'hide_own_annotations' => true,
            'hide_other_users_annotations' => false,
        ]);

        $video = VideoTest::create(['volume_id' => $tid]);
        $annotation = VideoAnnotationTest::create([
            'video_id' => $video->id,
            'created_at' => Carbon::yesterday(),
        ]);
        $label = VideoAnnotationLabelTest::create([
            'annotation_id' => $annotation->id,
            'user_id' => $this->editor()->id,
        ]);

        $lid = $label->label_id;

        $this->beEditor();
        $response = $this->get("/api/v1/volumes/{$tid}/files/filter/annotation-label/{$lid}")
            ->assertExactJson([$video->id]);

        $session->users()->attach($this->editor());
        $response = $this->get("/api/v1/volumes/{$tid}/files/filter/annotation-label/{$lid}")
            ->assertExactJson([]);
    }

    public function testIndexCountRestrictionImage()
    {
        $tid = $this->volume()->id;
        $label = LabelTest::create();
        $lid = $label->id;

        // Three annotations with the label.
        $image1 = ImageTest::create(['volume_id' => $tid, 'filename' => 'a.jpg']);
        foreach (range(1, 3) as $i) {
            $annotation = ImageAnnotationTest::create(['image_id' => $image1->id]);
            ImageAnnotationLabelTest::create([
                'annotation_id' => $annotation->id,
                'label_id' => $lid,
            ]);
        }

        // One annotation with the label attached by two users. This counts as one
        // annotation.
        $image2 = ImageTest::create(['volume_id' => $tid, 'filename' => 'b.jpg']);
        $annotation = ImageAnnotationTest::create(['image_id' => $image2->id]);
        ImageAnnotationLabelTest::create([
            'annotation_id' => $annotation->id,
            'label_id' => $lid,
        ]);
        ImageAnnotationLabelTest::create([
            'annotation_id' => $annotation->id,
            'label_id' => $lid,
        ]);

        // No annotations.
        $image3 = ImageTest::create(['volume_id' => $tid, 'filename' => 'c.jpg']);

        // Only an annotation with another label.
        $image4 = ImageTest::create(['volume_id' => $tid, 'filename' => 'd.jpg']);
        $annotation = ImageAnnotationTest::create(['image_id' => $image4->id]);
        ImageAnnotationLabelTest::create(['annotation_id' => $annotation->id]);

        // Image of another volume should never appear.
        $otherImage = ImageTest::create();
        $annotation = ImageAnnotationTest::create(['image_id' => $otherImage->id]);
        ImageAnnotationLabelTest::create([
            'annotation_id' => $annotation->id,
            'label_id' => $lid,
        ]);

        $url = "/api/v1/volumes/{$tid}/files/filter/annotation-label/{$lid}";
        $this->beGuest();

        $expect = [
            '' => [$image1->id, $image2->id],
            '?operator=gt&count=2' => [$image1->id],
            '?operator=gt&count=0' => [$image1->id, $image2->id],
            '?operator=gt&count=3' => [],
            '?operator=eq&count=3' => [$image1->id],
            '?operator=eq&count=1' => [$image2->id],
            '?operator=eq&count=0' => [$image3->id, $image4->id],
            '?operator=lt&count=2' => [$image2->id, $image3->id, $image4->id],
            '?operator=lt&count=1' => [$image3->id, $image4->id],
            '?operator=lt&count=4' => [$image1->id, $image2->id, $image3->id, $image4->id],
        ];

        foreach ($expect as $query => $ids) {
            $response = $this->get($url.$query)->assertStatus(200);
            $this->assertEqualsCanonicalizing($ids, $response->json(), "Query: {$query}");
        }

        $this->getJson("{$url}?operator=lt&count=0")->assertStatus(422);
    }

    public function testIndexCountRestrictionVideo()
    {
        $tid = $this->volume(['media_type' => MediaType::VIDEO])->id;
        $label = LabelTest::create();
        $lid = $label->id;

        $video1 = VideoTest::create(['volume_id' => $tid, 'filename' => 'a.mp4']);
        foreach (range(1, 3) as $i) {
            $annotation = VideoAnnotationTest::create(['video_id' => $video1->id]);
            VideoAnnotationLabelTest::create([
                'annotation_id' => $annotation->id,
                'label_id' => $lid,
            ]);
        }

        $video2 = VideoTest::create(['volume_id' => $tid, 'filename' => 'b.mp4']);
        $annotation = VideoAnnotationTest::create(['video_id' => $video2->id]);
        VideoAnnotationLabelTest::create([
            'annotation_id' => $annotation->id,
            'label_id' => $lid,
        ]);

        $video3 = VideoTest::create(['volume_id' => $tid, 'filename' => 'c.mp4']);

        $url = "/api/v1/volumes/{$tid}/files/filter/annotation-label/{$lid}";
        $this->beGuest();

        $this->get("{$url}?operator=gt&count=2")->assertExactJson([$video1->id]);
        $this->get("{$url}?operator=eq&count=1")->assertExactJson([$video2->id]);
        $response = $this->get("{$url}?operator=lt&count=3");
        $this->assertEqualsCanonicalizing([$video2->id, $video3->id], $response->json());
    }

    public function testIndexCountRestrictionAnnotationSession()
    {
        $tid = $this->volume()->id;

        $session = AnnotationSessionTest::create([
            'volume_id' => $tid,
            'starts_at' => Carbon::today(),
            'ends_at' => Carbon::tomorrow(),
            'hide_own_annotations' => true,
            'hide_other_users_annotations' => false,
        ]);

        $image = ImageTest::create(['volume_id' => $tid]);
        $label = LabelTest::create();
        $lid = $label->id;

        // This annotation is hidden by the session.
        $annotation = ImageAnnotationTest::create([
            'image_id' => $image->id,
            'created_at' => Carbon::yesterday(),
        ]);
        ImageAnnotationLabelTest::create([
            'annotation_id' => $annotation->id,
            'label_id' => $lid,
            'user_id' => $this->editor()->id,
        ]);

        $annotation = ImageAnnotationTest::create(['image_id' => $image->id]);
        ImageAnnotationLabelTest::create([
            'annotation_id' => $annotation->id,
            'label_id' => $lid,
            'user_id' => $this->editor()->id,
        ]);

        $url = "/api/v1/volumes/{$tid}/files/filter/annotation-label/{$lid}";
        $this->beEditor();
        $this->get("{$url}?operator=gt&count=1")->assertExactJson([$image->id]);

        $session->users()->attach($this->editor());
        $this->get("{$url}?operator=gt&count=1")->assertExactJson([]);
        $this->get("{$url}?operator=eq&count=1")->assertExactJson([$image->id]);
        $this->get("{$url}?operator=lt&count=2")->assertExactJson([$image->id]);
    }

    public function testIndexCountRestrictionValidation()
    {
        $tid = $this->volume()->id;
        $lid = LabelTest::create()->id;
        $url = "/api/v1/volumes/{$tid}/files/filter/annotation-label/{$lid}";

        $this->beGuest();
        $this->getJson("{$url}?operator=gt")->assertStatus(422);
        $this->getJson("{$url}?count=1")->assertStatus(422);
        $this->getJson("{$url}?operator=gte&count=1")->assertStatus(422);
        $this->getJson("{$url}?operator=gt&count=-1")->assertStatus(422);
        $this->getJson("{$url}?operator=gt&count=1.5")->assertStatus(422);
        $this->getJson("{$url}?operator=gt&count=abc")->assertStatus(422);
        $this->getJson("{$url}?operator=gt&count=1")->assertStatus(200);
    }
}
