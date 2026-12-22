<?php

namespace Biigle\Tests\Jobs;

use Biigle\Enums\Shape;
use Biigle\Exceptions\ProcessAnnotatedFileException;
use Biigle\FileCache\Exceptions\FileLockedException;
use Biigle\Jobs\ProcessAnnotatedVideo;
use Biigle\Tests\VideoAnnotationLabelTest;
use Biigle\Tests\VideoAnnotationTest;
use Biigle\Tests\VideoTest;
use Biigle\Video as VideoModel;
use Biigle\VideoAnnotationLabelFeatureVector;
use Bus;
use Exception;
use FileCache;
use Illuminate\Support\Facades\Process;
use Log;
use Mockery;
use Storage;
use TestCase;

class ProcessAnnotatedVideoTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();
        config(['largo.patch_storage_disk' => 'test']);
        FileCache::fake();
    }

    public function testConstructorDefaultQueue()
    {
        config([
            'largo.generate_annotation_patch_queue' => 'annotation-patches',
            'largo.generate_video_annotation_patch_queue' => 'video-annotation-patches',
        ]);
        $job = new ProcessAnnotatedVideo(new VideoModel);
        $this->assertSame('video-annotation-patches', $job->queue);
    }

    public function testHandleStorage()
    {
        $disk = Storage::fake('test');
        $video = $this->getFrameMock();
        $annotation = VideoAnnotationTest::create([
            'points' => [],
            'frames' => [0, 10],
            'shape' => Shape::WHOLE_FRAME,
        ]);
        $job = new ProcessAnnotatedVideoStub($annotation->video);
        $job->mock = $video;

        $video->shouldReceive('writeToBuffer')
            ->with('.jpg', ['Q' => 85, 'strip' => true])
            ->once()
            ->andReturn('abc123');

        $job->handle();
        $prefix = fragment_uuid_path($annotation->video->uuid);

        $content = $disk->get("{$prefix}/v-{$annotation->id}.jpg");
        $this->assertSame('abc123', $content);
        // SVGs are not generated for whole frame annotations.
        $disk->assertMissing("{$prefix}/v-{$annotation->id}.svg");
    }

    public function testHandleStorageConfigurableDisk()
    {
        $disk = Storage::fake('test2');
        $video = $this->getFrameMock();
        $annotation = VideoAnnotationTest::create([
            'points' => [],
            'frames' => [0, 10],
            'shape' => Shape::WHOLE_FRAME,
        ]);
        $job = new ProcessAnnotatedVideoStub($annotation->video, targetDisk: 'test2');
        $job->mock = $video;

        $video->shouldReceive('writeToBuffer')
            ->with('.jpg', ['Q' => 85, 'strip' => true])
            ->once()
            ->andReturn('abc123');

        $job->handle();
        $prefix = fragment_uuid_path($annotation->video->uuid);

        $content = $disk->get("{$prefix}/v-{$annotation->id}.jpg");
        $this->assertSame('abc123', $content);
        // SVGs are not generated for whole frame annotations.
        $disk->assertMissing("{$prefix}/v-{$annotation->id}.svg");
    }

    public function testHandlePoint()
    {
        config([
            'thumbnails.height' => 100,
            'thumbnails.width' => 100,
        ]);
        $disk = Storage::fake('test');
        $video = $this->getFrameMock();
        $annotation = VideoAnnotationTest::create([
            // Should handle floats correctly.
            'points' => [[100.4, 100.4], [200, 200]],
            'frames' => [1, 2],
            'shape' => Shape::POINT,
        ]);
        $job = new ProcessAnnotatedVideoStub($annotation->video);
        $job->mock = $video;

        $video->shouldReceive('crop')
            ->with(0, 0, 200, 200)
            ->once()
            ->andReturn($video);

        $video->shouldReceive('writeToBuffer')->once()->andReturn('abc123');
        $job->handle();
        $this->assertSame([1.0], $job->times);

        $prefix = fragment_uuid_path($annotation->video->uuid);
        $content = $disk->get("{$prefix}/v-{$annotation->id}.svg");
        $svg = '<?xml version="1.0" encoding="utf-8"?><svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="200" height="200" viewBox="0 0 200 200"><g><circle cx="100.4" cy="100.4" r="12" fill="#fff" /><circle cx="100.4" cy="100.4" r="10" fill="#666" /></g></svg>';
        $this->assertSame($svg, $content);
    }

    public function testHandleCircle()
    {
        config([
            'thumbnails.height' => 100,
            'thumbnails.width' => 100,
        ]);
        $disk = Storage::fake('test');
        $video = $this->getFrameMock();
        $annotation = VideoAnnotationTest::create([
            // Make the circle large enough so the crop is not affected by the minimum
            // dimension.
            'points' => [[300, 300, 200], [400, 400, 200]],
            'frames' => [1, 2],
            'shape' => Shape::CIRCLE,
        ]);
        $job = new ProcessAnnotatedVideoStub($annotation->video);
        $job->mock = $video;

        $video->shouldReceive('crop')
            ->with(90, 90, 420, 420)
            ->once()
            ->andReturn($video);

        $video->shouldReceive('writeToBuffer')->once()->andReturn('abc123');
        $job->handle();
        $this->assertSame([1.0], $job->times);

        $prefix = fragment_uuid_path($annotation->video->uuid);
        $content = $disk->get("{$prefix}/v-{$annotation->id}.svg");
        $svg = '<?xml version="1.0" encoding="utf-8"?><svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="200" height="200" viewBox="90 90 420 420"><g><circle cx="300" cy="300" r="200" fill="none" vector-effect="non-scaling-stroke" stroke="#fff" stroke-width="5px" /><circle cx="300" cy="300" r="200" fill="none" vector-effect="non-scaling-stroke" stroke="#666" stroke-width="3px" /></g></svg>';
        $this->assertSame($svg, $content);
    }

    public function testHandlePolygon()
    {
        config([
            'thumbnails.height' => 100,
            'thumbnails.width' => 100,
        ]);
        $disk = Storage::fake('test');
        $video = $this->getFrameMock();
        $annotation = VideoAnnotationTest::create([
            // Make the polygon large enough so the crop is not affected by the minimum
            // dimension.
            'points' => [
                [100, 100, 150, 200, 200, 100, 100, 100],
                [200, 200, 250, 300, 300, 200, 200, 200],
            ],
            'frames' => [1, 2],
            'shape' => Shape::POLYGON,
        ]);
        $job = new ProcessAnnotatedVideoStub($annotation->video);
        $job->mock = $video;

        $video->shouldReceive('crop')
            ->with(50, 50, 200, 200)
            ->once()
            ->andReturn($video);

        $video->shouldReceive('writeToBuffer')->once()->andReturn('abc123');
        $job->handle();

        $prefix = fragment_uuid_path($annotation->video->uuid);
        $content = $disk->get("{$prefix}/v-{$annotation->id}.svg");
        $svg = '<?xml version="1.0" encoding="utf-8"?><svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="200" height="200" viewBox="50 50 200 200"><g><polygon points="100,100 150,200 200,100 100,100" fill="none" vector-effect="non-scaling-stroke" stroke-linejoin="round" stroke="#fff" stroke-width="5px" /><polygon points="100,100 150,200 200,100 100,100" fill="none" vector-effect="non-scaling-stroke" stroke-linejoin="round" stroke="#666" stroke-width="3px" /></g></svg>';
        $this->assertSame($svg, $content);
    }

    public function testHandleLineString()
    {
        config([
            'thumbnails.height' => 100,
            'thumbnails.width' => 100,
        ]);
        $disk = Storage::fake('test');
        $video = $this->getFrameMock();
        $annotation = VideoAnnotationTest::create([
            'points' => [
                [100, 100, 150, 200, 200, 100],
                [200, 200, 250, 300, 300, 200],
            ],
            'frames' => [1, 2],
            'shape' => Shape::LINE,
        ]);
        $job = new ProcessAnnotatedVideoStub($annotation->video);
        $job->mock = $video;

        $video->shouldReceive('crop')
            ->with(50, 50, 200, 200)
            ->once()
            ->andReturn($video);

        $video->shouldReceive('writeToBuffer')->once()->andReturn('abc123');
        $job->handle();

        $prefix = fragment_uuid_path($annotation->video->uuid);
        $content = $disk->get("{$prefix}/v-{$annotation->id}.svg");
        $svg = '<?xml version="1.0" encoding="utf-8"?><svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="200" height="200" viewBox="50 50 200 200"><g><polyline points="100,100 150,200 200,100" fill="none" vector-effect="non-scaling-stroke" stroke-linecap="round" stroke-linejoin="round" stroke="#fff" stroke-width="5px" /><polyline points="100,100 150,200 200,100" fill="none" vector-effect="non-scaling-stroke" stroke-linecap="round" stroke-linejoin="round" stroke="#666" stroke-width="3px" /></g></svg>';
        $this->assertSame($svg, $content);
    }

    public function testHandleRectangle()
    {
        config([
            'thumbnails.height' => 100,
            'thumbnails.width' => 100,
        ]);
        $disk = Storage::fake('test');
        $video = $this->getFrameMock();
        $annotation = VideoAnnotationTest::create([
            'points' => [[100, 100, 100, 300, 300, 300, 300, 100]],
            'frames' => [1],
            'shape' => Shape::RECTANGLE,
        ]);
        $job = new ProcessAnnotatedVideoStub($annotation->video);
        $job->mock = $video;

        $video->shouldReceive('crop')
            ->with(90, 90, 220, 220)
            ->once()
            ->andReturn($video);

        $video->shouldReceive('writeToBuffer')->once()->andReturn('abc123');
        $job->handle();

        $prefix = fragment_uuid_path($annotation->video->uuid);
        $content = $disk->get("{$prefix}/v-{$annotation->id}.svg");
        $svg = '<?xml version="1.0" encoding="utf-8"?><svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="200" height="200" viewBox="90 90 220 220"><g><rect x="100" y="100" width="200" height="200" transform="rotate(0,100,100)" fill="none" vector-effect="non-scaling-stroke" stroke-linejoin="round" stroke="#fff" stroke-width="5px" /><rect x="100" y="100" width="200" height="200" transform="rotate(0,100,100)" fill="none" vector-effect="non-scaling-stroke" stroke-linejoin="round" stroke="#666" stroke-width="3px" /></g></svg>';
        $this->assertSame($svg, $content);
    }

    public function testHandleEllipse()
    {
        config([
            'thumbnails.height' => 100,
            'thumbnails.width' => 100,
        ]);
        $disk = Storage::fake('test');
        $video = $this->getFrameMock();
        $annotation = VideoAnnotationTest::create([
            'points' => [[100, 100, 100, 300, 300, 300, 300, 100]],
            'frames' => [1],
            'shape' => Shape::ELLIPSE,
        ]);
        $job = new ProcessAnnotatedVideoStub($annotation->video);
        $job->mock = $video;

        $video->shouldReceive('crop')
            ->with(90, 90, 220, 220)
            ->once()
            ->andReturn($video);

        $video->shouldReceive('writeToBuffer')->once()->andReturn('abc123');
        $job->handle();

        $prefix = fragment_uuid_path($annotation->video->uuid);
        $content = $disk->get("{$prefix}/v-{$annotation->id}.svg");
        $svg = '<?xml version="1.0" encoding="utf-8"?><svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="200" height="200" viewBox="90 90 220 220"><g><ellipse cx="200" cy="100" rx="100" ry="0" transform="rotate(0,200,100)" fill="none" vector-effect="non-scaling-stroke" stroke-linejoin="round" stroke="#fff" stroke-width="5px" /><ellipse cx="200" cy="100" rx="100" ry="0" transform="rotate(0,200,100)" fill="none" vector-effect="non-scaling-stroke" stroke-linejoin="round" stroke="#666" stroke-width="3px" /></g></svg>';
        $this->assertSame($svg, $content);
    }

    public function testHandleSingleFrame()
    {
        config([
            'thumbnails.height' => 100,
            'thumbnails.width' => 100,
        ]);
        $disk = Storage::fake('test');
        $video = $this->getFrameMock();
        $annotation = VideoAnnotationTest::create([
            'points' => [[100, 100]],
            'frames' => [1],
            'shape' => Shape::POINT,
        ]);
        $job = new ProcessAnnotatedVideoStub($annotation->video);
        $job->mock = $video;

        $video->shouldReceive('crop')
            ->with(0, 0, 200, 200)
            ->once()
            ->andReturn($video);

        $video->shouldReceive('writeToBuffer')->once()->andReturn('abc123');
        $job->handle();
        $this->assertSame([1.0], $job->times);

        $prefix = fragment_uuid_path($annotation->video->uuid);
        $content = $disk->get("{$prefix}/v-{$annotation->id}.svg");
        $svg = '<?xml version="1.0" encoding="utf-8"?><svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="200" height="200" viewBox="0 0 200 200"><g><circle cx="100" cy="100" r="12" fill="#fff" /><circle cx="100" cy="100" r="10" fill="#666" /></g></svg>';
        $this->assertSame($svg, $content);
    }

    public function testHandleContainedNegative()
    {
        config([
            'thumbnails.height' => 100,
            'thumbnails.width' => 100,
        ]);
        Storage::fake('test');
        $video = $this->getFrameMock();
        $annotation = VideoAnnotationTest::create([
            'points' => [[0, 0]],
            'frames' => [1],
            'shape' => Shape::POINT,
        ]);
        $job = new ProcessAnnotatedVideoStub($annotation->video);
        $job->mock = $video;

        $video->shouldReceive('crop')
            ->with(0, 0, 200, 200)
            ->once()
            ->andReturn($video);

        $video->shouldReceive('writeToBuffer')->once()->andReturn('abc123');
        $job->handle();
        $this->assertSame([1.0], $job->times);
    }

    public function testHandleContainedPositive()
    {
        config([
            'thumbnails.height' => 100,
            'thumbnails.width' => 100,
        ]);
        Storage::fake('test');
        $video = $this->getFrameMock();
        $annotation = VideoAnnotationTest::create([
            'points' => [[1000, 750]],
            'frames' => [1],
            'shape' => Shape::POINT,
        ]);
        $job = new ProcessAnnotatedVideoStub($annotation->video);
        $job->mock = $video;

        $video->shouldReceive('crop')
            ->with(800, 550, 200, 200)
            ->once()
            ->andReturn($video);

        $video->shouldReceive('writeToBuffer')->once()->andReturn('abc123');
        $job->handle();
        $this->assertSame([1.0], $job->times);
    }

    public function testHandleContainedTooLarge()
    {
        config([
            'thumbnails.height' => 100,
            'thumbnails.width' => 100,
        ]);
        Storage::fake('test');
        $video = $this->getFrameMock();
        $video->width = 100;
        $video->height = 100;

        $annotation = VideoAnnotationTest::create([
            'points' => [[50, 50]],
            'frames' => [1],
            'shape' => Shape::POINT,
        ]);
        $job = new ProcessAnnotatedVideoStub($annotation->video);
        $job->mock = $video;

        $video->shouldReceive('crop')
            ->once()
            ->with(0, 0, 100, 100)
            ->andReturn($video);

        $video->shouldReceive('writeToBuffer')->once()->andReturn('abc123');
        $job->handle();
        $this->assertSame([1.0], $job->times);
    }

    public function testHandleMinDimension()
    {
        config([
            'thumbnails.height' => 100,
            'thumbnails.width' => 100,
        ]);
        Storage::fake('test');
        $video = $this->getFrameMock();
        $annotation = VideoAnnotationTest::create([
            'points' => [[60, 60, 10]],
            'frames' => [1],
            'shape' => Shape::CIRCLE,
        ]);
        $job = new ProcessAnnotatedVideoStub($annotation->video);
        $job->mock = $video;

        $video->shouldReceive('crop')
            ->with(0, 0, 200, 200)
            ->once()
            ->andReturn($video);

        $video->shouldReceive('writeToBuffer')->once()->andReturn('abc123');
        $job->handle();
    }

    public function testHandleError()
    {
        $disk = Storage::fake('test');
        FileCache::shouldReceive('get')->andThrow(new Exception('error'));

        $annotation = VideoAnnotationTest::create();
        $job = new ProcessAnnotatedVideo($annotation->video);
        $job->tries = 1;
        try {
            $job->handle();
            $this->fail('An exception should be thrown.');
        } catch (ProcessAnnotatedFileException $e) {
            $prefix = fragment_uuid_path($annotation->video->uuid);
            $disk->assertMissing("{$prefix}/v-{$annotation->id}.svg");
        }
    }

    public function testHandleGiveUpError()
    {
        $disk = Storage::fake('test');
        FileCache::shouldReceive('get')->andThrow(new Exception('cURL error 60:'));
        Log::shouldReceive('warning')->once();

        $annotation = VideoAnnotationTest::create();
        $job = new ProcessAnnotatedVideo($annotation->video);
        $job->tries = 1;
        $job->handle();
        $prefix = fragment_uuid_path($annotation->video->uuid);
        $disk->assertMissing("{$prefix}/v-{$annotation->id}.svg");
    }

    public function testHandleGiveUpError2()
    {
        $disk = Storage::fake('test');
        FileCache::shouldReceive('get')->andThrow(new Exception("MIME type 'text/html' not allowed"));
        Log::shouldReceive('warning')->once();

        $annotation = VideoAnnotationTest::create();
        $job = new ProcessAnnotatedVideo($annotation->video);
        $job->tries = 1;
        $job->handle();
        $prefix = fragment_uuid_path($annotation->video->uuid);
        $disk->assertMissing("{$prefix}/v-{$annotation->id}.svg");
    }

    public function testHandleGiveUpError3()
    {
        $disk = Storage::fake('test');
        FileCache::shouldReceive('get')->andThrow(new Exception('Disk [disk-10] does not have a configured driver.'));
        Log::shouldReceive('warning')->once();

        $annotation = VideoAnnotationTest::create();
        $job = new ProcessAnnotatedVideo($annotation->video);
        $job->tries = 1;
        $job->handle();
        $prefix = fragment_uuid_path($annotation->video->uuid);
        $disk->assertMissing("{$prefix}/v-{$annotation->id}.svg");
    }

    public function testFileLockedError()
    {
        $disk = Storage::fake('test');
        Bus::fake();
        FileCache::shouldReceive('get')->andThrow(FileLockedException::class);
        Log::shouldReceive('debug')->once();

        $annotation = VideoAnnotationTest::create();
        $job = new ProcessAnnotatedVideo($annotation->video);
        $job->handle();
        Bus::assertDispatched(ProcessAnnotatedVideo::class, fn ($job) => $job->redispatchTries === 1);
        $prefix = fragment_uuid_path($annotation->video->uuid);
        $disk->assertMissing("{$prefix}/v-{$annotation->id}.svg");
    }

    public function testGiveUpRedispatch()
    {
        FileCache::shouldReceive('get')->andThrow(FileLockedException::class);
        $annotation = VideoAnnotationTest::create();
        $job = new ProcessAnnotatedVideo($annotation->video, redispatchTries: 150);
        $this->expectException(ProcessAnnotatedFileException::class);
        $job->handle();
    }

    public function testGenerateFeatureVectorNew()
    {
        Storage::fake('test');
        $video = $this->getFrameMock();
        $video->shouldReceive('crop')->andReturn($video);
        $video->shouldReceive('writeToBuffer')->andReturn('abc123');
        $annotation = VideoAnnotationTest::create([
            'points' => [[200, 200]],
            'frames' => [1],
            'shape' => Shape::POINT,
        ]);
        $annotationLabel = VideoAnnotationLabelTest::create([
            'annotation_id' => $annotation->id,
        ]);
        $job = new ProcessAnnotatedVideoStub($annotation->video);
        $job->mock = $video;
        $job->handle();

        $box = $job->capturedCropBoxes[0];
        $this->assertSame([88, 88, 224, 224 ], $box);

        $vectors = VideoAnnotationLabelFeatureVector::where('annotation_id', $annotation->id)->get();
        $this->assertCount(1, $vectors);
        $this->assertSame($annotationLabel->id, $vectors[0]->id);
        $this->assertSame($annotationLabel->label_id, $vectors[0]->label_id);
        $this->assertSame($annotationLabel->label->label_tree_id, $vectors[0]->label_tree_id);
        $this->assertSame($annotation->video->volume_id, $vectors[0]->volume_id);
        $this->assertSame(range(0, 383), $vectors[0]->vector->toArray());
    }

    public function testGenerateFeatureVectorReplacedAnnotationLabel()
    {
        Storage::fake('test');
        $video = $this->getFrameMock();
        $video->shouldReceive('crop')->andReturn($video);
        $video->shouldReceive('writeToBuffer')->andReturn('abc123');
        $annotation = VideoAnnotationTest::create([
            'points' => [[200, 200]],
            'frames' => [1],
            'shape' => Shape::POINT,
        ]);
        $oldLabel = VideoAnnotationLabelTest::create(['annotation_id' => $annotation->id]);
        $newLabel = null;
        $job = new ProcessAnnotatedVideoStub($annotation->video);
        $job->mock = $video;
        $job->beforePyworkerRequest = function () use ($annotation, $oldLabel, &$newLabel) {
            $newLabel = VideoAnnotationLabelTest::create(['annotation_id' => $annotation->id]);
            $oldLabel->delete();
        };

        $job->handle();
        $this->assertSame([$newLabel->id], VideoAnnotationLabelFeatureVector::pluck('id')->all());
    }

    public function testGenerateFeatureVectorDeletedAnnotationLabel()
    {
        Storage::fake('test');
        $video = $this->getFrameMock();
        $video->shouldReceive('crop')->andReturn($video);
        $video->shouldReceive('writeToBuffer')->andReturn('abc123');
        $annotation = VideoAnnotationTest::create([
            'points' => [[200, 200]],
            'frames' => [1],
            'shape' => Shape::POINT,
        ]);
        $annotationLabel = VideoAnnotationLabelTest::create([
            'annotation_id' => $annotation->id,
        ]);
        $job = new ProcessAnnotatedVideoStub($annotation->video);
        $job->mock = $video;
        // This simulates a label that is deleted while the feature vector is generated.
        $job->beforePyworkerRequest = fn () => $annotationLabel->delete();

        $job->handle();
        $this->assertSame(0, VideoAnnotationLabelFeatureVector::count());
    }

    public function testGenerateFeatureVectorDeletedAnnotationLabelInBatch()
    {
        Storage::fake('test');
        $video = $this->getFrameMock(3);
        $video->shouldReceive('crop')->andReturn($video);
        $video->shouldReceive('writeToBuffer')->andReturn('abc123');
        $file = VideoTest::create();
        $annotationLabels = [];
        for ($i = 0; $i < 3; $i++) {
            $annotation = VideoAnnotationTest::create(['video_id' => $file->id, 'points' => [[200, 200]], 'frames' => [1], 'shape' => Shape::POINT]);
            $annotationLabels[] = VideoAnnotationLabelTest::create(['annotation_id' => $annotation->id]);
        }
        $deleted = $annotationLabels[1];

        $job = new ProcessAnnotatedVideoStub($file);
        $job->mock = $video;
        // This simulates a label that is deleted while the feature vectors are
        // generated. The other feature vectors of the batch must still be written.
        $job->beforePyworkerRequest = fn () => $deleted->delete();
        $job->handle();

        $expect = [$annotationLabels[0]->id, $annotationLabels[2]->id];
        $this->assertSame($expect, VideoAnnotationLabelFeatureVector::orderBy('id')->pluck('id')->all());
    }

    public function testGenerateFeatureVectorDeletedAnnotationLabelBeforeUpsert()
    {
        Storage::fake('test');
        $video = $this->getFrameMock(3);
        $video->shouldReceive('crop')->andReturn($video);
        $video->shouldReceive('writeToBuffer')->andReturn('abc123');
        $file = VideoTest::create();
        $annotationLabels = [];
        for ($i = 0; $i < 3; $i++) {
            $annotation = VideoAnnotationTest::create(['video_id' => $file->id, 'points' => [[200, 200]], 'frames' => [1], 'shape' => Shape::POINT]);
            $annotationLabels[] = VideoAnnotationLabelTest::create(['annotation_id' => $annotation->id]);
        }
        // Use the first label so the individual retry fails for it, too.
        $deleted = $annotationLabels[0];

        $job = new ProcessAnnotatedVideoStub($file);
        $job->mock = $video;
        // The labels are already loaded at this point, so the upsert of the batch fails
        // with a foreign key violation. Use a query instead of $deleted->delete()
        // because the failed upsert also rolls back the deletion, so it must be possible
        // to repeat it.
        $job->beforeUpsert = fn () => $deleted->newQuery()->whereKey($deleted->id)->delete();
        $job->handle();

        $expect = [$annotationLabels[1]->id, $annotationLabels[2]->id];
        $this->assertSame($expect, VideoAnnotationLabelFeatureVector::orderBy('id')->pluck('id')->all());
    }

    public function testGenerateFeatureVectorDeletedAnnotationLabelMultipleBatches()
    {
        Storage::fake('test');
        $video = $this->getFrameMock(4);
        $video->shouldReceive('crop')->andReturn($video);
        $video->shouldReceive('writeToBuffer')->andReturn('abc123');
        $file = VideoTest::create();
        $annotationLabels = [];
        for ($i = 0; $i < 4; $i++) {
            $annotation = VideoAnnotationTest::create(['video_id' => $file->id, 'points' => [[200, 200]], 'frames' => [1], 'shape' => Shape::POINT]);
            $annotationLabels[] = VideoAnnotationLabelTest::create(['annotation_id' => $annotation->id]);
        }
        $deleted = $annotationLabels[0];

        $job = new ProcessAnnotatedVideoBatchStub($file);
        $job->mock = $video;
        // Only the first batch contains the deleted label. The following batch must
        // still be written.
        $job->beforePyworkerRequest = fn () => $deleted->delete();
        $job->handle();

        $expect = array_map(fn ($al) => $al->id, array_slice($annotationLabels, 1));
        $this->assertSame($expect, VideoAnnotationLabelFeatureVector::orderBy('id')->pluck('id')->all());
    }

    public function testGenerateFeatureVectorManyLabels()
    {
        Storage::fake('test');
        $video = $this->getFrameMock();
        $video->shouldReceive('crop')->andReturn($video);
        $video->shouldReceive('writeToBuffer')->andReturn('abc123');
        $annotation = VideoAnnotationTest::create([
            'points' => [[200, 200]],
            'frames' => [1],
            'shape' => Shape::POINT,
        ]);
        $annotationLabel1 = VideoAnnotationLabelTest::create([
            'annotation_id' => $annotation->id,
        ]);
        $annotationLabel2 = VideoAnnotationLabelTest::create([
            'annotation_id' => $annotation->id,
        ]);
        $job = new ProcessAnnotatedVideoStub($annotation->video);
        $job->mock = $video;
        $job->handle();

        $vectors = VideoAnnotationLabelFeatureVector::where('annotation_id', $annotation->id)->get();
        $this->assertCount(2, $vectors);
        $this->assertSame($annotationLabel1->id, $vectors[0]->id);
        $this->assertSame($annotationLabel1->label_id, $vectors[0]->label_id);
        $this->assertSame(range(0, 383), $vectors[0]->vector->toArray());

        $this->assertSame($annotationLabel2->id, $vectors[1]->id);
        $this->assertSame($annotationLabel2->label_id, $vectors[1]->label_id);
        $this->assertSame(range(0, 383), $vectors[1]->vector->toArray());
    }

    public function testGenerateFeatureVectorBatches()
    {
        Storage::fake('test');
        $video = $this->getFrameMock(3);
        $video->shouldReceive('crop')->andReturn($video);
        $video->shouldReceive('writeToBuffer')->andReturn('abc123');
        $file = VideoTest::create();
        $annotationLabels = [];
        for ($i = 0; $i < 3; $i++) {
            $annotation = VideoAnnotationTest::create(['video_id' => $file->id, 'points' => [[200, 200]], 'frames' => [1], 'shape' => Shape::POINT]);
            $annotationLabels[] = VideoAnnotationLabelTest::create(['annotation_id' => $annotation->id]);
        }
        // An annotation may have multiple labels in a batch.
        $annotationLabels[] = VideoAnnotationLabelTest::create(['annotation_id' => $annotation->id]);

        $job = new ProcessAnnotatedVideoBatchStub($file);
        $job->mock = $video;
        $job->handle();

        $vectors = VideoAnnotationLabelFeatureVector::orderBy('id')->get();
        $this->assertSame(array_map(fn ($al) => $al->id, $annotationLabels), $vectors->pluck('id')->all());
        foreach ($vectors as $index => $vector) {
            $this->assertSame($annotationLabels[$index]->annotation_id, $vector->annotation_id);
            $this->assertSame($annotationLabels[$index]->label_id, $vector->label_id);
            $this->assertSame($annotationLabels[$index]->label->label_tree_id, $vector->label_tree_id);
            $this->assertSame($file->volume_id, $vector->volume_id);
            $this->assertSame(range(0, 383), $vector->vector->toArray());
        }
    }

    public function testGenerateFeatureVectorUpdate()
    {
        Storage::fake('test');
        $video = $this->getFrameMock();
        $video->shouldReceive('crop')->andReturn($video);
        $video->shouldReceive('writeToBuffer')->andReturn('abc123');
        $annotation = VideoAnnotationTest::create([
            'points' => [[200, 200]],
            'frames' => [1],
            'shape' => Shape::POINT,
        ]);
        $annotationLabel = VideoAnnotationLabelTest::create([
            'annotation_id' => $annotation->id,
        ]);
        $iafv = VideoAnnotationLabelFeatureVector::factory()->create([
            'id' => $annotationLabel->id,
            'annotation_id' => $annotation->id,
            'vector' => range(0, 383),
        ]);

        $annotationLabel2 = VideoAnnotationLabelTest::create([
            'annotation_id' => $annotation->id,
        ]);
        $iafv2 = VideoAnnotationLabelFeatureVector::factory()->create([
            'id' => $annotationLabel2->id,
            'annotation_id' => $annotation->id,
            'vector' => range(0, 383),
        ]);

        $job = new ProcessAnnotatedVideoStub($annotation->video);
        $job->mock = $video;
        $job->featureVector = range(1, 384);
        $job->handle();

        $count = VideoAnnotationLabelFeatureVector::count();
        $this->assertSame(2, $count);
        $this->assertSame(range(1, 384), $iafv->fresh()->vector->toArray());
        $this->assertSame(range(1, 384), $iafv2->fresh()->vector->toArray());
    }

    public function testGenerateFeatureVectorWholeFrame()
    {
        Storage::fake('test');
        $videoMock = $this->getFrameMock();
        $videoMock->shouldReceive('crop')->andReturn($videoMock);
        $videoMock->shouldReceive('writeToBuffer')->andReturn('abc123');

        $video = VideoModel::factory()->create([
            'attrs' => ['width' => 1000, 'height' => 750],
        ]);
        $annotation = VideoAnnotationTest::create([
            'points' => [],
            'frames' => [1],
            'shape' => Shape::WHOLE_FRAME,
            'video_id' => $video->id,
        ]);
        $annotationLabel = VideoAnnotationLabelTest::create([
            'annotation_id' => $annotation->id,
        ]);
        $job = new ProcessAnnotatedVideoStub($annotation->video);
        $job->mock = $videoMock;
        $job->handleFile($video, 'abc');

        $box = $job->capturedCropBoxes[0];
        $this->assertSame([0, 0, 1000, 750], $box);
    }

    public function testHandlePatchOnly()
    {
        $disk = Storage::fake('test');
        $video = $this->getFrameMock();
        $video->shouldReceive('crop')->andReturn($video);
        $video->shouldReceive('writeToBuffer')->andReturn('abc123');

        $annotation = VideoAnnotationTest::create([
            'points' => [[200, 200]],
            'frames' => [1],
            'shape' => Shape::POINT,
        ]);
        VideoAnnotationLabelTest::create(['annotation_id' => $annotation->id]);
        $job = new ProcessAnnotatedVideoStub(
            $annotation->video,
            skipFeatureVectors: true,
            skipSvgs: true
        );
        $job->mock = $video;

        $job->handle();
        $prefix = fragment_uuid_path($annotation->video->uuid);
        $disk->assertExists("{$prefix}/v-{$annotation->id}.jpg");
        $disk->assertMissing("{$prefix}/v-{$annotation->id}.svg");
        $this->assertSame(0, VideoAnnotationLabelFeatureVector::count());
    }

    public function testHandleFeatureVectorOnly()
    {
        $disk = Storage::fake('test');
        $video = $this->getFrameMock(0);
        $annotation = VideoAnnotationTest::create([
            'points' => [[200, 200]],
            'frames' => [1],
            'shape' => Shape::POINT,
        ]);
        VideoAnnotationLabelTest::create(['annotation_id' => $annotation->id]);
        $job = new ProcessAnnotatedVideoStub(
            $annotation->video,
            skipPatches: true,
            skipSvgs: true
        );
        $job->mock = $video;

        $job->handle();
        $prefix = fragment_uuid_path($annotation->video->uuid);
        $disk->assertMissing("{$prefix}/v-{$annotation->id}.jpg");
        $disk->assertMissing("{$prefix}/v-{$annotation->id}.svg");
        $this->assertSame(1, VideoAnnotationLabelFeatureVector::count());
    }

    public function testHandleSvgOnly()
    {
        FileCache::shouldReceive('get')->never();
        $disk = Storage::fake('test');
        $video = $this->getFrameMock(0);
        $annotation = VideoAnnotationTest::create([
            'points' => [[200, 200]],
            'frames' => [1],
            'shape' => Shape::POINT,
        ]);
        VideoAnnotationLabelTest::create(['annotation_id' => $annotation->id]);
        $job = new ProcessAnnotatedVideoStub(
            $annotation->video,
            skipFeatureVectors: true,
            skipPatches: true
        );
        $job->mock = $video;

        $job->handle();
        $prefix = fragment_uuid_path($annotation->video->uuid);
        $disk->assertMissing("{$prefix}/v-{$annotation->id}.jpg");
        $disk->assertExists("{$prefix}/v-{$annotation->id}.svg");
        $this->assertSame(0, VideoAnnotationLabelFeatureVector::count());
    }

    public function testHandleSvgSkipsWholeFrame()
    {
        $disk = Storage::fake('test');
        $video = $this->getFrameMock(0);
        $point = VideoAnnotationTest::create([
            'points' => [[200, 200]],
            'frames' => [1],
            'shape' => Shape::POINT,
        ]);
        VideoAnnotationLabelTest::create(['annotation_id' => $point->id]);
        $wholeFrame = VideoAnnotationTest::create([
            'points' => [],
            'frames' => [1],
            'shape' => Shape::WHOLE_FRAME,
            'video_id' => $point->video_id,
        ]);
        VideoAnnotationLabelTest::create(['annotation_id' => $wholeFrame->id]);
        $job = new ProcessAnnotatedVideoStub(
            $point->video,
            skipFeatureVectors: true,
            skipPatches: true
        );
        $job->mock = $video;

        $job->handle();
        $prefix = fragment_uuid_path($point->video->uuid);
        $disk->assertExists("{$prefix}/v-{$point->id}.svg");
        $disk->assertMissing("{$prefix}/v-{$wholeFrame->id}.svg");
    }

    public function testHandleMultipleAnnotations()
    {
        $disk = Storage::fake('test');
        $video = $this->getFrameMock(2);
        $annotation1 = VideoAnnotationTest::create([
            'points' => [[200, 200]],
            'frames' => [1],
            'shape' => Shape::POINT,
        ]);
        VideoAnnotationLabelTest::create(['annotation_id' => $annotation1->id]);
        $annotation2 = VideoAnnotationTest::create([
            'points' => [[200, 200]],
            'frames' => [1],
            'shape' => Shape::POINT,
            'video_id' => $annotation1->video_id,
        ]);
        VideoAnnotationLabelTest::create(['annotation_id' => $annotation2->id]);

        $job = new ProcessAnnotatedVideoStub($annotation1->video);
        $job->mock = $video;

        $video->shouldReceive('crop')
            ->twice()
            ->andReturn($video);

        $video->shouldReceive('writeToBuffer')->twice()->andReturn('abc123');
        $job->handle();
        $prefix = fragment_uuid_path($annotation1->video->uuid);
        $disk->assertExists("{$prefix}/v-{$annotation1->id}.jpg");
        $disk->assertExists("{$prefix}/v-{$annotation2->id}.jpg");
        $disk->assertExists("{$prefix}/v-{$annotation1->id}.svg");
        $disk->assertExists("{$prefix}/v-{$annotation2->id}.svg");
        $this->assertSame(2, VideoAnnotationLabelFeatureVector::count());
    }

    public function testHandleOnlyAnnotations()
    {
        $disk = Storage::fake('test');
        $video = $this->getFrameMock(1);
        $annotation1 = VideoAnnotationTest::create([
            'points' => [[200, 200]],
            'frames' => [1],
            'shape' => Shape::POINT,
        ]);
        VideoAnnotationLabelTest::create(['annotation_id' => $annotation1->id]);
        $annotation2 = VideoAnnotationTest::create([
            'points' => [[200, 200]],
            'frames' => [1],
            'shape' => Shape::POINT,
            'video_id' => $annotation1->video_id,
        ]);
        VideoAnnotationLabelTest::create(['annotation_id' => $annotation2->id]);

        $job = new ProcessAnnotatedVideoStub($annotation1->video, only: [$annotation1->id]);
        $job->mock = $video;

        $video->shouldReceive('crop')
            ->once()
            ->andReturn($video);

        $video->shouldReceive('writeToBuffer')->once()->andReturn('abc123');
        $job->handle();
        $prefix = fragment_uuid_path($annotation1->video->uuid);
        $disk->assertExists("{$prefix}/v-{$annotation1->id}.jpg");
        $disk->assertExists("{$prefix}/v-{$annotation1->id}.svg");
        $disk->assertMissing("{$prefix}/v-{$annotation2->id}.jpg");
        $disk->assertMissing("{$prefix}/v-{$annotation2->id}.svg");
        $this->assertSame(1, VideoAnnotationLabelFeatureVector::count());
    }

    public function testHandleInvalidShape()
    {
        config(['thumbnails.height' => 100, 'thumbnails.width' => 100]);
        $disk = Storage::fake('test2');
        $video = $this->getFrameMock();
        $annotation = VideoAnnotationTest::create([
            // This is a real-world example where someone managed to create a zero-sized
            // rectangle.
            'points' => [[844.69, 1028.44, 844.69, 1028.44, 844.69, 1028.44, 844.69, 1028.44]],
            'frames' => [0],
            'shape' => Shape::RECTANGLE,
        ]);
        $job = new ProcessAnnotatedVideoStub($annotation->video, targetDisk: 'test2');
        $job->mock = $video;

        $video->shouldReceive('crop')
            ->once()
            ->andReturn($video);

        $video->shouldReceive('writeToBuffer')->once()->andReturn('abc123');

        // Assert that no exception is thrown
        $job->handle();
    }

    public function testHandleFrameNotFound()
    {
        $disk = Storage::fake('test');
        $annotation = VideoAnnotationTest::create([
            'points' => [[100, 100]],
            'frames' => [1],
            'shape' => Shape::POINT,
        ]);
        $job = new ProcessAnnotatedVideoStub($annotation->video);
        $job->mock = null;

        Log::shouldReceive('error')->never();

        $job->handleFile($annotation->video, 'abc');
        $this->assertEmpty($job->capturedCropBoxes);
    }

    public function testHandleUnexpectedFrameException()
    {
        $disk = Storage::fake('test');
        $video = $this->getFrameMock(0);
        $annotation = VideoAnnotationTest::create([
            'points' => [[100, 100]],
            'frames' => [1],
            'shape' => Shape::POINT,
        ]);
        $job = new ProcessAnnotatedVideoStub($annotation->video);
        $job->mock = $video;
        $job->throwGetFrame = \RuntimeException::class;

        Log::shouldReceive('error')
            ->once()
            ->withArgs(fn ($message, $context) => $message === 'Unexpected error while extracting a video frame.'
                && $context['annotation_id'] === $annotation->id
                && $context['time'] === 1);

        $video->shouldReceive('crop')->never();
        $video->shouldReceive('writeToBuffer')->never();
        $job->handleFile($annotation->video, 'abc');
        $this->assertEmpty($job->capturedCropBoxes);
    }

    public function testHandleFlatLineStringVector()
    {
        $videoMock = $this->getFrameMock(0);
        $videoMock->shouldReceive('crop')->andReturn($videoMock);
        $videoMock->shouldReceive('writeToBuffer')->andReturn('abc123');

        $annotation = VideoAnnotationTest::create([
            'points' => [[300, 300, 400, 300]],
            'frames' => [1],
            'shape' => Shape::LINE,
        ]);
        $job = new ProcessAnnotatedVideoStub($annotation->video, skipPatches: true, skipSvgs: true);
        $job->mock = $videoMock;
        $job->handleFile($annotation->video, 'abc');

        $box = $job->capturedCropBoxes[0];
        $this->assertSame([300, 284, 100, 32], $box);
    }

    public function testParseVideoFps()
    {
        $job = new ProcessAnnotatedVideoParseStub(VideoModel::factory()->make());

        $this->assertSame(30.0, $job->parseVideoFpsForTest('0/0'));
        $this->assertEqualsWithDelta(30000 / 1001, $job->parseVideoFpsForTest('30000/1001'), 1e-5);
        $this->assertSame(30.0, $job->parseVideoFpsForTest(null));
        $this->assertSame(30.0, $job->parseVideoFpsForTest('invalid'));
    }

    public function testCalculateSeekWindow()
    {
        $job = new ProcessAnnotatedVideoSeekWindowStub(VideoModel::factory()->make());

        $job->fps = 60;
        $this->assertSame(0.05, $job->calculateSeekWindowForTest('video.mp4'));

        $job->fps = 1;
        $this->assertSame(3.0, $job->calculateSeekWindowForTest('video.mp4'));
    }

    public function testGetVideoFrameUsesFilterTimeBase()
    {
        Process::fake();
        $job = new ProcessAnnotatedVideoFrameExtractionStub(new VideoModel);

        $job->getVideoFrameForTest('video.mp4', 237.2105, 0.05, 1);

        Process::assertRan(fn ($process) => str_contains(
            $process->command,
            "select='lte(t\\,237.210500)'\" -enc_time_base filter"
        ));
    }

    protected function getFrameMock($times = 1)
    {
        $video = Mockery::mock();
        $video->width = 1000;
        $video->height = 750;
        $video->shouldReceive('resize')
            ->times($times)
            ->andReturn($video);
        $video->shouldReceive('writeToFile');

        return $video;
    }
}

class ProcessAnnotatedVideoStub extends ProcessAnnotatedVideo
{
    public $mock;
    public $featureVector;
    public $capturedCropBoxes = [];
    public $times = [];
    public $throwGetFrame = false;
    public $beforePyworkerRequest;
    public $beforeUpsert;

    protected function getFeatureVectorModel(): string
    {
        // This is called after the labels were loaded and right before the upsert.
        if ($this->beforeUpsert) {
            ($this->beforeUpsert)();
        }

        return parent::getFeatureVectorModel();
    }

    public function calculateSeekWindow(string $path): float
    {
        return 0.05;
    }

    public function getVideoFrame(string $sourcePath, float $time, float $window, ?int $trySeek = 3)
    {
        if ($this->throwGetFrame !== false) {
            throw new $this->throwGetFrame;
        }

        $this->times[] = $time;

        return $this->mock;
    }

    protected function getVipsImageForPyworker(string $path, array $options = [])
    {
        // Return the mock directly, skipping RGB conversion
        return $this->mock;
    }

    protected function getCropBufferForPyworker($image, array $box): string
    {
        // Capture the bounding box for test assertions
        $this->capturedCropBoxes[] = $box;
        // Return a fake PNG buffer
        return 'fake-png-buffer';
    }

    protected function sendPyworkerRequest(string $buffer): array
    {
        if ($this->beforePyworkerRequest) {
            ($this->beforePyworkerRequest)();
        }

        return $this->featureVector ?: range(0, 383);
    }
}

class ProcessAnnotatedVideoSeekWindowStub extends ProcessAnnotatedVideo
{
    public float $fps;

    public function getVideoFps(string $path): float
    {
        return $this->fps;
    }

    public function calculateSeekWindowForTest(string $path): float
    {
        return $this->calculateSeekWindow($path);
    }
}

class ProcessAnnotatedVideoParseStub extends ProcessAnnotatedVideo
{
    public function parseVideoFpsForTest(mixed $rate): float
    {
        return $this->parseVideoFps($rate);
    }
}

class ProcessAnnotatedVideoFrameExtractionStub extends ProcessAnnotatedVideo
{
    public function getVideoFps(string $path): float
    {
        return 30.0;
    }

    public function getVideoFrameForTest(string $sourcePath, float $time, float $window, ?int $trySeek = null)
    {
        return $this->getVideoFrame($sourcePath, $time, $window, $trySeek);
    }
}

class ProcessAnnotatedVideoBatchStub extends ProcessAnnotatedVideoStub
{
    const FEATURE_VECTOR_BATCH_SIZE = 2;
}
