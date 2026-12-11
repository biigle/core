<?php

namespace Biigle\Tests\Http\Controllers\Api;

use ApiTestCase;
use Biigle\AnnotationGuideline;
use Biigle\AnnotationGuidelineLabel;
use Biigle\Enums\MediaType;
use Biigle\Enums\Role;
use Biigle\Enums\Shape;
use Biigle\Jobs\TrackObject;
use Biigle\Tests\AnnotationSessionTest;
use Biigle\Tests\LabelTest;
use Biigle\Tests\ProjectTest;
use Biigle\Tests\VideoAnnotationLabelTest;
use Biigle\Tests\VideoAnnotationTest;
use Biigle\Tests\VideoTest;
use Biigle\VideoAnnotationLabelFeatureVector;
use Cache;
use Carbon\Carbon;
use Illuminate\Testing\TestResponse;
use Queue;
use Symfony\Component\HttpFoundation\Response;

class VideoAnnotationControllerTest extends ApiTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $id = $this->volume(['media_type' => MediaType::VIDEO])->id;
        $this->video = VideoTest::create([
            'volume_id' => $id,
            'duration' => 2,
        ]);
    }

    public function testIndex()
    {
        $annotation = VideoAnnotationTest::create([
            'video_id' => $this->video->id,
            'frames' => [1.0],
            'points' => [[10, 20]],
        ]);

        $label = LabelTest::create([
            'name' => 'My label',
            'color' => 'bada55',
        ]);

        VideoAnnotationLabelTest::create([
            'label_id' => $label->id,
            'annotation_id' => $annotation->id,
            'user_id' => $this->editor()->id,
        ]);

        $this->doTestApiRoute('GET', "/api/v1/videos/{$this->video->id}/annotations");

        $this->beUser();
        $this
            ->getJson("/api/v1/videos/{$this->video->id}/annotations")
            ->assertStatus(403);

        $this->beGuest();
        $response = $this
            ->getJson("/api/v1/videos/{$this->video->id}/annotations")
            ->assertStatus(200);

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

        $response->assertJsonFragment(['frames' => [1.0]])
            ->assertJsonFragment(['points' => [[10, 20]]])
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

        $a1 = VideoAnnotationTest::create([
            'video_id' => $this->video->id,
            'created_at' => Carbon::yesterday(),
            'points' => [[10, 20]],
        ]);

        $al1 = VideoAnnotationLabelTest::create([
            'user_id' => $this->editor()->id,
            'annotation_id' => $a1->id,
        ]);

        $a2 = VideoAnnotationTest::create([
            'video_id' => $this->video->id,
            'created_at' => Carbon::today(),
            'points' => [[20, 30]],
        ]);

        $al2 = VideoAnnotationLabelTest::create([
            'user_id' => $this->editor()->id,
            'annotation_id' => $a2->id,
        ]);

        $this->beEditor();
        $response = $this
            ->getJson("/api/v1/videos/{$this->video->id}/annotations")
            ->assertStatus(200);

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

        $response->assertJsonFragment(['points' => [[10, 20]]])
            ->assertJsonFragment(['points' => [[20, 30]]]);

        $session->users()->attach($this->editor());
        Cache::flush();

        $response = $this
            ->getJson("/api/v1/videos/{$this->video->id}/annotations")
            ->assertStatus(200);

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

        $response->assertJsonMissing(['points' => [[10, 20]]])
            ->assertJsonFragment(['points' => [[20, 30]]]);
    }

    public function testShow()
    {
        $annotation = VideoAnnotationTest::create([
            'video_id' => $this->video->id,
            'frames' => [1.0],
            'points' => [[10, 20]],
        ]);

        $label = LabelTest::create([
            'name' => 'My label',
            'color' => 'bada55',
        ]);

        VideoAnnotationLabelTest::create([
            'label_id' => $label->id,
            'annotation_id' => $annotation->id,
            'user_id' => $this->editor()->id,
        ]);

        $this->doTestApiRoute('GET', "/api/v1/video-annotations/{$annotation->id}");

        $this->beUser();
        $this
            ->getJson("/api/v1/video-annotations/{$annotation->id}")
            ->assertStatus(403);

        $this->beGuest();
        $this
            ->getJson("/api/v1/video-annotations/{$annotation->id}")
            ->assertStatus(200)
            ->assertJsonFragment(['frames' => [1.0]])
            ->assertJsonFragment(['points' => [[10, 20]]])
            ->assertJsonFragment(['color' => 'bada55'])
            ->assertJsonFragment(['name' => 'My label']);
    }

    public function showAnnotationSession()
    {
        $annotation = VideoAnnotationTest::create([
            'video_id' => $this->video->id,
            'frames' => [1.0],
            'points' => [[10, 20]],
            'created_at' => Carbon::yesterday(),
        ]);

        $session = AnnotationSessionTest::create([
            'volume_id' => $this->annotation->video->volume_id,
            'starts_at' => Carbon::today(),
            'ends_at' => Carbon::tomorrow(),
            'hide_own_annotations' => true,
            'hide_other_users_annotations' => true,
        ]);

        $this->beAdmin();
        $this
            ->get("/api/v1/video-annotations/{$this->annotation->id}")
            ->assertStatus(200);

        $session->users()->attach($this->admin());
        Cache::flush();

        $this
            ->get("/api/v1/video-annotations/{$this->annotation->id}")
            ->assertStatus(403);
    }

    public function testStore()
    {
        $label = LabelTest::create();
        $this->doTestApiRoute('POST', "/api/v1/videos/{$this->video->id}/annotations");

        $this->beGuest();
        $this->post("/api/v1/videos/{$this->video->id}/annotations")->assertStatus(403);

        $this->beEditor();
        // missing arguments
        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations")
            ->assertStatus(422);

        // shape does not exist
        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => 99999,
                'label_id' => $label->id,
                'points' => [],
                'frames' => [],
            ])
            ->assertStatus(422);

        // points is required
        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::LINE->value,
                'label_id' => $label->id,
                'frames' => [],
            ])
            ->assertStatus(422);

        // frames is required
        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::LINE->value,
                'label_id' => $label->id,
                'points' => [],
            ])
            ->assertStatus(422);

        // at least one point required
        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::POINT->value,
                'label_id' => $label->id,
                'points' => [],
                'frames' => [],
            ])
            ->assertStatus(422);

        // number of points and frames does not match
        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::POINT->value,
                'label_id' => $label->id,
                'points' => [[0, 0]],
                'frames' => [0.0, 1.0],
            ])
            ->assertStatus(422);

        // label does not belong to a label tree of the project of the video
        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::POINT->value,
                'label_id' => $label->id,
                'points' => [[0, 0]],
                'frames' => [0.0],
            ])
            ->assertStatus(403);

        $this->project()->labelTrees()->attach($label->label_tree_id);
        // policies are cached
        Cache::flush();

        // shape is invalid
        $this
            ->json('POST', "/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::RECTANGLE->value,
                'label_id' => $label->id,
                'frames' => [1],
                'points' => [[844.69, 1028.44, 844.69, 1028.44, 844.69, 1028.44, 844.69, 1028.44]],
            ])->assertStatus(422);

        // shape is invalid
        $this
            ->json('POST', "/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::LINE->value,
                'label_id' => $label->id,
                'frames' => [1],
                'points' => [[844.69, 1028.44, 844.69, 1028.44, 844.69, 1028.44, 844.69, 1028.44]],
            ])->assertStatus(422);

        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::POINT->value,
                'label_id' => $label->id,
                'points' => [[10, 11]],
                'frames' => [0.0],
            ])
            ->assertSuccessful()
            ->assertJsonFragment(['frames' => [0.0]])
            ->assertJsonFragment(['points' => [[10, 11]]])
            ->assertJsonFragment(['name' => $label->name])
            ->assertJsonFragment(['color' => $label->color]);

        $annotation = $this->video->annotations()->first();
        $this->assertNotNull($annotation);
        $this->assertSame([[10, 11]], $annotation->points);
        $this->assertSame([0], $annotation->frames);
        $this->assertSame(1, $annotation->labels()->count());
    }

    public function testStoreWithGap()
    {
        $this->beEditor();
        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::POINT->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [[10, 11], [], [20, 21]],
                'frames' => [0.0, null, 2.0],
            ])
            ->assertSuccessful();

        $annotation = $this->video->annotations()->first();
        $this->assertNotNull($annotation);
        $this->assertSame([[10, 11], [], [20, 21]], $annotation->points);
        $this->assertSame([0, null, 2], $annotation->frames);
    }

    public function testStoreValidatePoints()
    {
        $this->beEditor();
        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::POINT->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [[10, 11, 12, 13]],
                'frames' => [0.0],
            ])
            ->assertStatus(422);
    }

    public function testStoreValidatePointsArray()
    {
        $this->beEditor();
        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::POINT->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [null],
                'frames' => [0.0],
            ])
            ->assertStatus(422);

        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::POINT->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [],
                'frames' => [0.0],
            ])
            ->assertStatus(422);

        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::POINT->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [[]],
                'frames' => [0.0],
            ])
            ->assertStatus(422);

        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::POINT->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [[[10, 11]]],
                'frames' => [0.0],
            ])
            ->assertStatus(422);

        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::POINT->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [[], [10, 11]],
                'frames' => [0.0, 1.0],
            ])
            ->assertStatus(422);

        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::POINT->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [[], []],
                'frames' => [0.0, 1.0],
            ])
            ->assertStatus(422);

        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::POINT->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [[10, 11], []],
                'frames' => [0.0, 1.0],
            ])
            // An annotation must not end with a gap.
            ->assertStatus(422);

        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::POINT->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [[10, 11], [], [20, 21]],
                'frames' => [0.0, 1.0, 2.0],
            ])
            // A gap must have no key frame time.
            ->assertStatus(422);

        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::POINT->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [['10', '11']],
                'frames' => [0.0],
            ])
            // Numeric strings are no valid coordinates.
            ->assertStatus(422);
    }

    public function testStoreValidateFrames()
    {
        $this->beEditor();
        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::POINT->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [[10, 11]],
                'frames' => 1234,
            ])
            ->assertStatus(422);
    }

    public function testStoreValidateFramesGapAtStart()
    {
        $this->beEditor();
        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::POINT->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [[10, 11], [12, 13]],
                'frames' => [null, 1.0],
            ])
            // An annotation must not start with a gap frame.
            ->assertStatus(422);
    }

    public function testStoreValidateFramesGapAtEnd()
    {
        $this->beEditor();
        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::POINT->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [[10, 11], [12, 13]],
                'frames' => [0.0, null],
            ])
            // An annotation must not end with a gap frame.
            ->assertStatus(422);
    }

    public function testStoreAndTrackPoint()
    {
        $this->beEditor();
        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::POINT->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [[10, 11]],
                'frames' => [0.0, 1.0],
                'track' => true,
            ])
            // Not a single frame annotation.
            ->assertStatus(422);

        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::POINT->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [[10, 11], [20, 21]],
                'frames' => [0.0],
                'track' => true,
            ])
            // Still not a single frame annotation.
            ->assertStatus(422);

        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::POINT->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [[10, 11]],
                'frames' => [0.0],
                'track' => 'whatever',
            ])
            // Track must be bool.
            ->assertStatus(422);

        Queue::fake();
        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::POINT->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [[10, 11]],
                'frames' => [0.0],
                'track' => true,
            ])
            ->assertSuccessful();
        Queue::assertPushedOn('high', TrackObject::class);
    }

    public function testStoreAndTrackRectangle()
    {
        $this->beEditor();
        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::RECTANGLE->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [[10, 11, 12, 13]],
                'frames' => [0.0],
                'track' => true,
            ])
            // Rectangles cannot be tracked.
            ->assertStatus(422);
    }

    public function testStoreAndTrackCircle()
    {
        $this->beEditor();
        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::CIRCLE->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [[10, 11, 12]],
                'frames' => [0.0],
                'track' => true,
            ])
            ->assertSuccessful();
    }

    public function testStoreAndTrackLineString()
    {
        $this->beEditor();
        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::LINE->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [[10, 11, 12, 13]],
                'frames' => [0.0],
                'track' => true,
            ])
            // Line strings cannot be tracked.
            ->assertStatus(422);
    }

    public function testStoreAndTrackPolygon()
    {
        $this->beEditor();
        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::POLYGON->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [[10, 11, 12, 13, 14, 15]],
                'frames' => [0.0],
                'track' => true,
            ])
            // Polygons cannot be tracked.
            ->assertStatus(422);
    }

    public function testStoreAndTrackPointOutsideBoundary()
    {
        config(['videos.tracking_point_padding' => 10]);

        $this->beEditor();
        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::POINT->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [[0, 0]],
                'frames' => [0.0],
                'track' => true,
            ])
            ->assertSuccessful();

        $this->video->width = 100;
        $this->video->height = 100;
        $this->video->save();

        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::POINT->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [[0, 0]],
                'frames' => [0.0],
                'track' => true,
            ])
            ->assertStatus(422);

        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::POINT->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [[100, 100]],
                'frames' => [0.0],
                'track' => true,
            ])
            ->assertStatus(422);

        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::POINT->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [[90, 90]],
                'frames' => [0.0],
                'track' => true,
            ])
            ->assertSuccessful();
    }

    public function testStoreAndTrackCircleOutsideBoundary()
    {
        $this->beEditor();
        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::CIRCLE->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [[0, 0, 10]],
                'frames' => [0.0],
                'track' => true,
            ])
            ->assertSuccessful();

        $this->video->width = 100;
        $this->video->height = 100;
        $this->video->save();

        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::CIRCLE->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [[0, 0, 10]],
                'frames' => [0.0],
                'track' => true,
            ])
            ->assertStatus(422);

        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::CIRCLE->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [[100, 100, 10]],
                'frames' => [0.0],
                'track' => true,
            ])
            ->assertStatus(422);

        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::CIRCLE->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [[90, 90, 10]],
                'frames' => [0.0],
                'track' => true,
            ])
            ->assertSuccessful();
    }

    public function testStoreAndTrackIncrementRateLimit()
    {
        Queue::fake();
        $this->beEditor();
        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::POINT->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [[10, 11]],
                'frames' => [0.0],
                'track' => true,
            ])
            ->assertSuccessful();

        $this->assertSame(1, Cache::get(TrackObject::getRateLimitCacheKey($this->editor()->id)));
    }

    public function testStoreAndTrackRestrictRateLimit()
    {
        config(['videos.track_object_max_jobs_per_user' => 3]);
        Cache::put(TrackObject::getRateLimitCacheKey($this->editor()->id), 3);
        $this->beEditor();
        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::POINT->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [[10, 11]],
                'frames' => [0.0],
                'track' => true,
            ])
            ->assertStatus(429);

    }

    public function testTrackingJobLimit()
    {
        Queue::fake();
        $this->beEditor();
        $res = $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::POINT->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [[10, 11]],
                'frames' => [0.0],
                'track' => true,
            ])->assertSuccessful();

        $this->assertSame(1, Cache::get(TrackObject::getRateLimitCacheKey($this->editor()->id)));
        $this->assertFalse($res->json()['trackingJobLimitReached']);

        Cache::set(TrackObject::getRateLimitCacheKey($this->editor()->id), 9);
        $res = $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::POINT->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [[10, 11]],
                'frames' => [0.0],
                'track' => true,
            ])->assertSuccessful();

        $this->assertSame(10, Cache::get(TrackObject::getRateLimitCacheKey($this->editor()->id)));
        $this->assertTrue($res->json()['trackingJobLimitReached']);
    }

    public function testStoreWholeFrameAnnotation()
    {
        $this->beEditor();
        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::WHOLE_FRAME->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [[0, 0], [1, 1]],
                'frames' => [0.0, 1.5],
            ])
            // Points must be empty.
            ->assertStatus(422);

        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::WHOLE_FRAME->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [],
                'frames' => [0.0, 1.5, 3.0],
            ])
            // No more than two frames for a new whole frame annotation.
            ->assertStatus(422);

        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::WHOLE_FRAME->value,
                'label_id' => $this->labelRoot()->id,
                'frames' => [0.0, 1.5],
            ])
            ->assertStatus(201);

        $annotation = $this->video->annotations()->first();
        $this->assertNotNull($annotation);
        $this->assertEmpty($annotation->points);
        $this->assertSame([0, 1.5], $annotation->frames);
        $this->assertSame(1, $annotation->labels()->count());
    }

    public function testStoreWholeFrameSingleFrameAnnotation()
    {
        $this->beEditor();
        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::WHOLE_FRAME->value,
                'label_id' => $this->labelRoot()->id,
                'frames' => [0.0],
            ])
            ->assertStatus(201);

        $annotation = $this->video->annotations()->first();
        $this->assertNotNull($annotation);
        $this->assertEmpty($annotation->points);
        $this->assertSame([0], $annotation->frames);
        $this->assertSame(1, $annotation->labels()->count());
    }

    public function testStoreAndTrackWholeFrameAnnotation()
    {
        $this->beEditor();
        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::WHOLE_FRAME->value,
                'label_id' => $this->labelRoot()->id,
                'points' => [[10, 11, 12, 13, 14, 15]],
                'frames' => [0.0],
                'track' => true,
            ])
            // Whole frame anotations cannot be tracked.
            ->assertStatus(422);
    }

    public function testStoreInvalidKeyFrames()
    {
        $this->beEditor();
        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::WHOLE_FRAME->value,
                'label_id' => $this->labelRoot()->id,
                'frames' => [-1, 1.5],
            ])
            ->assertStatus(422);

        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::WHOLE_FRAME->value,
                'label_id' => $this->labelRoot()->id,
                'frames' => [0, 2.5],
            ])
            ->assertStatus(422);

        $this
            ->postJson("/api/v1/videos/{$this->video->id}/annotations", [
                'shape' => Shape::WHOLE_FRAME->value,
                'label_id' => $this->labelRoot()->id,
                'frames' => [0, 2.0],
            ])
            ->assertStatus(201);
    }

    public function testStoreWithFeatureVectorWithoutHNSW()
    {
        $this->beEditor();

        // Test label
        $label = LabelTest::create();
        // Label must be attached to a label tree
        $this->project()->labelTrees()->attach($label->label_tree_id);
        // Save it in DB
        VideoAnnotationLabelFeatureVector::factory()->create([
            'volume_id' => $this->volume()->id,
            'label_id' => $label->id,
            'label_tree_id' => $label->label_tree_id,
            'vector' => range(1, 384),
        ]);

        $response = $this->json('POST', "/api/v1/videos/{$this->video->id}/annotations", [
            'shape' => Shape::POINT->value,
            'points' => [[10, 11]],
            'frames' => [0.0],
        ]);
        // A label or a feature vector must be provided
        $response->assertStatus(422);

        $response = $this->json('POST', "/api/v1/videos/{$this->video->id}/annotations", [
            'shape' => Shape::POINT->value,
            'feature_vector' => range(1, 10),
            'points' => [[10, 11]],
            'frames' => [0.0],
        ]);
        // Invalid feature vector dimension
        $response->assertStatus(422);

        $response = $this->json('POST', "/api/v1/videos/{$this->video->id}/annotations", [
            'shape' => Shape::POINT->value,
            'feature_vector' => range(1, 384),
            'points' => [[10, 11]],
            'frames' => [0.0],
        ]);
        $response->assertSuccessful();

        // Since we saved just one label in DB we get it as the result
        // of the vector search
        $response->assertJsonFragment(['label_id' => $label->id]);

        // Save multiple labels in DB
        $differentLabel = LabelTest::create();
        $this->project()->labelTrees()->attach($differentLabel->label_tree_id);
        VideoAnnotationLabelFeatureVector::factory()->create([
            'volume_id' => $this->volume()->id,
            'label_id' => $differentLabel->id,
            'label_tree_id' => $differentLabel->label_tree_id,
            'vector' => range(384, 384 * 2 - 1),
        ]);

        $anotherDifferentLabel = LabelTest::create();
        $this->project()->labelTrees()->attach($anotherDifferentLabel->label_tree_id);
        VideoAnnotationLabelFeatureVector::factory()->create([
            'volume_id' => $this->volume()->id,
            'label_id' => $anotherDifferentLabel->id,
            'label_tree_id' => $anotherDifferentLabel->label_tree_id,
            'vector' => range(384 * 2, 384 * 3 - 1),
        ]);

        $response = $this->json('POST', "/api/v1/videos/{$this->video->id}/annotations", [
            'shape' => Shape::POINT->value,
            'feature_vector' => range(1, 384),
            'points' => [[10, 11]],
            'frames' => [0.0],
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
        VideoAnnotationLabelFeatureVector::factory()->create([
            'volume_id' => $this->volume()->id,
            'label_id' => $label1->id,
            'label_tree_id' => $label1->label_tree_id,
            'vector' => range(1, 384),
        ]);

        $label2 = LabelTest::create();
        $this->project()->labelTrees()->attach($label2->label_tree_id);
        VideoAnnotationLabelFeatureVector::factory()->create([
            'volume_id' => $this->volume()->id,
            'label_id' => $label2->id,
            'label_tree_id' => $label2->label_tree_id,
            'vector' => range(384, 384 * 2 - 1),
        ]);

        $label3 = LabelTest::create();
        $this->project()->labelTrees()->attach($label3->label_tree_id);
        VideoAnnotationLabelFeatureVector::factory()->create([
            'volume_id' => $this->volume()->id,
            'label_id' => $label3->id,
            'label_tree_id' => $label3->label_tree_id,
            'vector' => range(384, 384 * 2 - 1),
        ]);

        // Test handling of spaces before IDs, too.
        config(['labelbot.ignore_label_trees' => [' '.$label3->label_tree_id]]);

        $response = $this->json('POST', "/api/v1/videos/{$this->video->id}/annotations", [
            'shape' => Shape::POINT->value,
            'feature_vector' => range(1, 384),
            'points' => [[10, 11]],
            'frames' => [0.0],
        ]);

        $response->assertSuccessful();
        $response->assertJsonPath('labelBOTLabels.0.id', $label1->id);
        $response->assertJsonPath('labelBOTLabels.1.id', $label2->id);
        $response->assertJsonMissingPath('labelBOTLabels.2');
    }

    public function testStoreGuidelineRequired()
    {
        $guideline = $this->createGuideline(['enforced' => true]);

        $this->beEditor();
        $this->json('POST', "/api/v1/videos/{$this->video->id}/annotations", [
            'shape' => Shape::POINT->value,
            'label_id' => $this->labelRoot()->id,
            'points' => [[10, 11]],
            'frames' => [0.0],
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('guideline_id');

        $this->json('POST', "/api/v1/videos/{$this->video->id}/annotations", [
            'shape' => Shape::POINT->value,
            'label_id' => $this->labelRoot()->id,
            'points' => [[10, 11]],
            'frames' => [0.0],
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
        $this->json('POST', "/api/v1/videos/{$this->video->id}/annotations", [
            'shape' => Shape::POINT->value,
            'label_id' => $this->labelRoot()->id,
            'points' => [[10, 11]],
            'frames' => [0.0],
        ])
            ->assertSuccessful();
    }

    public function testStoreGuidelineNotExists()
    {
        $this->beEditor();
        $this->json('POST', "/api/v1/videos/{$this->video->id}/annotations", [
            'shape' => Shape::POINT->value,
            'label_id' => $this->labelRoot()->id,
            'points' => [[10, 11]],
            'frames' => [0.0],
            'guideline_id' => -1,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('guideline_id');
    }

    public function testStoreGuidelineNotEnforced()
    {
        $guideline = $this->createGuideline(['enforced' => false]);

        $this->beEditor();
        $this->json('POST', "/api/v1/videos/{$this->video->id}/annotations", [
            'shape' => Shape::POINT->value,
            'label_id' => $this->labelRoot()->id,
            'points' => [[10, 11]],
            'frames' => [0.0],
            'guideline_id' => $guideline->id,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('guideline_id');

        $this->json('POST', "/api/v1/videos/{$this->video->id}/annotations", [
            'shape' => Shape::POINT->value,
            'label_id' => $this->labelRoot()->id,
            'points' => [[10, 11]],
            'frames' => [0.0],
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
        $this->json('POST', "/api/v1/videos/{$this->video->id}/annotations", [
            'shape' => Shape::POINT->value,
            'label_id' => $this->labelRoot()->id,
            'points' => [[10, 11]],
            'frames' => [0.0],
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
        $this->json('POST', "/api/v1/videos/{$this->video->id}/annotations", [
            'shape' => Shape::POINT->value,
            'label_id' => $this->labelRoot()->id,
            'points' => [[10, 11]],
            'frames' => [0.0],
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
        $this->json('POST', "/api/v1/videos/{$this->video->id}/annotations", [
            'shape' => Shape::POINT->value,
            'label_id' => $this->labelChild()->id,
            'points' => [[10, 11]],
            'frames' => [0.0],
            'guideline_id' => $guideline->id,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('label_id');

        $this->json('POST', "/api/v1/videos/{$this->video->id}/annotations", [
            'shape' => Shape::POINT->value,
            'label_id' => $this->labelRoot()->id,
            'points' => [[10, 11]],
            'frames' => [0.0],
            'guideline_id' => $guideline->id,
        ])
            ->assertSuccessful();
    }

    public function testStoreGuidelineOnlyShapes()
    {
        $guideline = $this->createGuideline([
            'enforced' => true,
            'only_shapes' => [Shape::CIRCLE->value, Shape::WHOLE_FRAME->value],
        ]);

        $this->beEditor();
        $this->json('POST', "/api/v1/videos/{$this->video->id}/annotations", [
            'shape' => Shape::POINT->value,
            'label_id' => $this->labelRoot()->id,
            'points' => [[10, 11]],
            'frames' => [0.0],
            'guideline_id' => $guideline->id,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('shape');

        $this->json('POST', "/api/v1/videos/{$this->video->id}/annotations", [
            'shape' => Shape::CIRCLE->value,
            'label_id' => $this->labelRoot()->id,
            'points' => [[10, 11, 5]],
            'frames' => [0.0],
            'guideline_id' => $guideline->id,
        ])
            ->assertSuccessful();

        $this->json('POST', "/api/v1/videos/{$this->video->id}/annotations", [
            'shape' => Shape::WHOLE_FRAME->value,
            'label_id' => $this->labelRoot()->id,
            'frames' => [0.0],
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
        $this->json('POST', "/api/v1/videos/{$this->video->id}/annotations", [
            'shape' => Shape::POINT->value,
            'label_id' => $this->labelRoot()->id,
            'points' => [[10, 11]],
            'frames' => [0.0],
            'guideline_id' => $guideline->id,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('shape');

        $this->json('POST', "/api/v1/videos/{$this->video->id}/annotations", [
            'shape' => Shape::CIRCLE->value,
            'label_id' => $this->labelRoot()->id,
            'points' => [[10, 11, 5]],
            'frames' => [0.0],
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
        $this->json('POST', "/api/v1/videos/{$this->video->id}/annotations", [
            'shape' => Shape::POINT->value,
            'feature_vector' => range(1, 384),
            'points' => [[10, 11]],
            'frames' => [0.0],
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
        $this->json('POST', "/api/v1/videos/{$this->video->id}/annotations", [
            'shape' => Shape::POINT->value,
            'feature_vector' => range(1, 384),
            'points' => [[10, 11]],
            'frames' => [0.0],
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
        $this->json('POST', "/api/v1/videos/{$this->video->id}/annotations", [
            'shape' => Shape::POINT->value,
            'feature_vector' => range(1, 384),
            'points' => [[10, 11]],
            'frames' => [0.0],
            'guideline_id' => $guideline->id,
        ])
            ->assertStatus(404);

        $this->assertSame(0, $this->video->annotations()->count());
    }

    public function testStoreWithFeatureVectorGuidelineOnlyShapes()
    {
        $this->createLabelBotLabels();
        $guideline = $this->createGuideline([
            'enforced' => true,
            'only_shapes' => [Shape::CIRCLE->value],
        ]);

        $this->beEditor();
        $this->json('POST', "/api/v1/videos/{$this->video->id}/annotations", [
            'shape' => Shape::POINT->value,
            'feature_vector' => range(1, 384),
            'points' => [[10, 11]],
            'frames' => [0.0],
            'guideline_id' => $guideline->id,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('shape');
    }

    public function testStoreWithFeatureVectorWithEmptyDB()
    {
        $this->beEditor();

        // Query an empty DB
        $response = $this->json('POST', "api/v1/videos/{$this->video->id}/annotations", [
            'shape' => Shape::POINT->value,
            'feature_vector' => range(1, 384),
            'points' => [[10, 11]],
            'frames' => [0.0],
        ]);
        // We expect no content
        $response->assertStatus(204);
        $this->assertFalse($this->video->annotations()->exists());
    }

    public function testUpdate()
    {
        $annotation = VideoAnnotationTest::create([
            'video_id' => $this->video->id,
            'frames' => [1.0],
            'points' => [[10, 20]],
        ]);

        $this->doTestApiRoute('PUT', "api/v1/video-annotations/{$annotation->id}");

        $this->beUser();
        $this
            ->putJson("api/v1/video-annotations/{$annotation->id}")->assertStatus(403);

        $this->beAdmin();
        $this
            ->putJson("api/v1/video-annotations/{$annotation->id}", [
                'points' => [[10, 20], [30, 40]],
                'frames' => [1.0, 2.0]
            ])
            ->assertStatus(200);

        $annotation = $annotation->fresh();
        $this->assertSame([[10, 20], [30, 40]], $annotation->points);
        $this->assertSame([1, 2], $annotation->frames);
    }

    public function testUpdateValidatePoints()
    {
        $annotation = VideoAnnotationTest::create([
            'shape' => Shape::POINT,
            'video_id' => $this->video->id,
            'frames' => [1.0],
            'points' => [[10, 20]],
        ]);

        $this->beAdmin();
        // invalid number of points
        $this
            ->putJson("api/v1/video-annotations/{$annotation->id}", [
                'points' => [[10, 15, 20]],
            ])
            ->assertStatus(422);
    }

    public function testUpdateInvalidPoints()
    {
        $annotation = VideoAnnotationTest::create([
            'shape' => Shape::RECTANGLE,
            'video_id' => $this->video->id,
            'frames' => [0],
            'points' => [[0, 1, 2, 3, 4, 5, 6, 7]],
        ]);

        $this->beAdmin();

        $this->putJson("api/v1/video-annotations/{$annotation->id}", ['points' => [[844.69, 1028.44, 844.69, 1028.44, 844.69, 1028.44, 844.69, 1028.44]]])
            ->assertStatus(422);

        $annotation->points = [[0, 1, 2, 3, 4, 5, 6, 7]];
        $annotation->shape = Shape::LINE;
        $annotation->save();

        $this->putJson("api/v1/video-annotations/{$annotation->id}", ['points' => [[844.69, 1028.44, 844.69, 1028.44, 844.69, 1028.44, 844.69, 1028.44]]])
            ->assertStatus(422);

    }

    public function testUpdateValidateFramesNumeric()
    {
        $annotation = VideoAnnotationTest::create([
            'shape' => Shape::POINT,
            'video_id' => $this->video->id,
            'frames' => [1.0],
            'points' => [[10, 20]],
        ]);

        $this->beAdmin();
        $this
            ->putJson("api/v1/video-annotations/{$annotation->id}", [
                'points' => [[10, 20]],
                'frames' => ['not-a-number'],
            ])
            ->assertStatus(422);
    }

    public function testUpdateValidateFramesBounds()
    {
        $annotation = VideoAnnotationTest::create([
            'shape' => Shape::POINT,
            'video_id' => $this->video->id,
            'frames' => [1.0],
            'points' => [[10, 20]],
        ]);

        $this->beAdmin();
        $this
            ->putJson("api/v1/video-annotations/{$annotation->id}", [
                'points' => [[10, 20]],
                'frames' => [1234],
            ])
            ->assertStatus(422);
    }

    public function testUpdateValidatePointsArray()
    {
        $annotation = VideoAnnotationTest::create([
            'shape' => Shape::POINT,
            'video_id' => $this->video->id,
            'frames' => [1.0, 2.0],
            'points' => [[10, 20], [30, 40]],
        ]);

        $this->beAdmin();
        $this
            ->putJson("api/v1/video-annotations/{$annotation->id}", [
                'points' => [[10, 20], 'not-an-array'],
                'frames' => [1.0, 2.0],
            ])
            ->assertStatus(422);

        $this
            ->putJson("api/v1/video-annotations/{$annotation->id}", [
                'points' => [['10', '20'], [30, 40]],
                'frames' => [1.0, 2.0],
            ])
            // Numeric strings are no valid coordinates.
            ->assertStatus(422);
    }

    public function testUpdateValidateFramesGapAtStart()
    {
        $annotation = VideoAnnotationTest::create([
            'shape' => Shape::POINT,
            'video_id' => $this->video->id,
            'frames' => [1.0, 2.0],
            'points' => [[10, 20], [30, 40]],
        ]);

        $this->beAdmin();
        $this
            ->putJson("api/v1/video-annotations/{$annotation->id}", [
                'points' => [[10, 20], [30, 40]],
                'frames' => [null, 2.0],
            ])
            // An annotation must not start with a gap frame.
            ->assertStatus(422);
    }

    public function testUpdateValidateFramesGapAtEnd()
    {
        $annotation = VideoAnnotationTest::create([
            'shape' => Shape::POINT,
            'video_id' => $this->video->id,
            'frames' => [1.0, 2.0],
            'points' => [[10, 20], [30, 40]],
        ]);

        $this->beAdmin();
        $this
            ->putJson("api/v1/video-annotations/{$annotation->id}", [
                'points' => [[10, 20], [30, 40]],
                'frames' => [1.0, null],
            ])
            // An annotation must not end with a gap frame.
            ->assertStatus(422);
    }

    public function testUpdateWholeFrameAnnotation()
    {
        $annotation = VideoAnnotationTest::create([
            'shape' => Shape::WHOLE_FRAME,
            'video_id' => $this->video->id,
            'frames' => [1.0],
            'points' => [],
        ]);

        $this->beAdmin();
        $this
            ->putJson("api/v1/video-annotations/{$annotation->id}", [
                'frames' => [1.0, 1.1, null, 1.4, 2.0],
            ])
            ->assertStatus(200);

        $annotation = $annotation->fresh();
        $this->assertSame([1, 1.1, null, 1.4, 2], $annotation->frames);
    }

    public function testUpdateWholeFrameAnnotationValidateFramesBounds()
    {
        $annotation = VideoAnnotationTest::create([
            'shape' => Shape::WHOLE_FRAME,
            'video_id' => $this->video->id,
            'frames' => [1.0],
            'points' => [],
        ]);

        $this->beAdmin();
        $this
            ->putJson("api/v1/video-annotations/{$annotation->id}", [
                // The video is only two seconds long.
                'frames' => [1.0, 5.0],
            ])
            ->assertStatus(422);
    }

    public function testDestroy()
    {
        $annotation = VideoAnnotationTest::create([
            'video_id' => $this->video->id,
        ]);

        $this->doTestApiRoute('DELETE', "api/v1/video-annotations/{$annotation->id}");

        $this->beUser();
        $this->delete("api/v1/video-annotations/{$annotation->id}")->assertStatus(403);

        $this->assertNotNull($annotation->fresh());

        $this->beUser();
        $response = $this->delete("api/v1/video-annotations/{$annotation->id}");
        $response->assertStatus(403);

        $this->beGuest();
        $response = $this->delete("api/v1/video-annotations/{$annotation->id}");
        $response->assertStatus(403);

        $this->beEditor();
        $response = $this->delete("api/v1/video-annotations/{$annotation->id}");
        $response->assertStatus(200);

        $this->assertNull($annotation->fresh());

        // admin could delete but the annotation was already deleted
        $this->beAdmin();
        $response = $this->delete("api/v1/video-annotations/{$annotation->id}");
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
        VideoAnnotationLabelFeatureVector::factory()->create([
            'volume_id' => $this->volume()->id,
            'label_id' => $label1->id,
            'label_tree_id' => $label1->label_tree_id,
            'vector' => range(1, 384),
        ]);

        $label2 = LabelTest::create();
        $this->project()->labelTrees()->attach($label2->label_tree_id);
        VideoAnnotationLabelFeatureVector::factory()->create([
            'volume_id' => $this->volume()->id,
            'label_id' => $label2->id,
            'label_tree_id' => $label2->label_tree_id,
            'vector' => range(384, 384 * 2 - 1),
        ]);

        return [$label1, $label2];
    }
}
