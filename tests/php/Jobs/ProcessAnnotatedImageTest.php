<?php

namespace Biigle\Tests\Jobs;

use Biigle\Enums\Shape;
use Biigle\Exceptions\ProcessAnnotatedFileException;
use Biigle\FileCache\Exceptions\FileLockedException;
use Biigle\Image;
use Biigle\ImageAnnotationLabelFeatureVector;
use Biigle\Jobs\ProcessAnnotatedImage;
use Biigle\Tests\ImageAnnotationLabelTest;
use Biigle\Tests\ImageAnnotationTest;
use Biigle\Tests\ImageTest;
use Bus;
use Exception;
use FileCache;
use Log;
use Mockery;
use Storage;
use TestCase;

class ProcessAnnotatedImageTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();
        config(['largo.patch_storage_disk' => 'test']);
        FileCache::fake();
    }

    public function testConstructorDefaultQueue()
    {
        config(['largo.generate_annotation_patch_queue' => 'annotation-patches']);
        $job = new ProcessAnnotatedImage(new Image);
        $this->assertSame('annotation-patches', $job->queue);
    }

    public function testHandleStorage()
    {
        $disk = Storage::fake('test');
        $image = $this->getImageMock();
        $annotation = ImageAnnotationTest::create(['shape' => Shape::POINT]);
        $job = new ProcessAnnotatedImageStub($annotation->image);
        $job->mock = $image;

        $image->shouldReceive('crop')
            ->once()
            ->andReturn($image);
        $image->shouldReceive('writeToBuffer')
            ->with('.jpg', ['Q' => 85, 'strip' => true])
            ->once()
            ->andReturn('abc123');

        $job->handle();
        $prefix = fragment_uuid_path($annotation->image->uuid);
        $content = $disk->get("{$prefix}/{$annotation->id}.jpg");
        $this->assertSame('abc123', $content);
        $disk->assertExists("{$prefix}/{$annotation->id}.svg");
    }

    public function testHandleStorageConfigurableDisk()
    {
        $disk = Storage::fake('test2');
        $image = $this->getImageMock();
        $annotation = ImageAnnotationTest::create(['shape' => Shape::POINT]);
        $job = new ProcessAnnotatedImageStub($annotation->image, targetDisk: 'test2');
        $job->mock = $image;

        $image->shouldReceive('crop')
            ->once()
            ->andReturn($image);
        $image->shouldReceive('writeToBuffer')
            ->with('.jpg', ['Q' => 85, 'strip' => true])
            ->once()
            ->andReturn('abc123');

        $job->handle();
        $prefix = fragment_uuid_path($annotation->image->uuid);
        $content = $disk->get("{$prefix}/{$annotation->id}.jpg");
        $this->assertSame('abc123', $content);
        $disk->assertExists("{$prefix}/{$annotation->id}.svg");
    }

    public function testHandlePoint()
    {
        config(['thumbnails.height' => 100, 'thumbnails.width' => 100]);
        $disk = Storage::fake('test');
        $image = $this->getImageMock();
        $annotation = ImageAnnotationTest::create([
            'points' => [100, 100],
            'shape' => Shape::POINT,
        ]);
        $job = new ProcessAnnotatedImageStub($annotation->image);
        $job->mock = $image;

        $image->shouldReceive('crop')
            ->with(0, 0, 200, 200)
            ->once()
            ->andReturn($image);

        $image->shouldReceive('writeToBuffer')->once()->andReturn('abc123');
        $job->handle();

        $prefix = fragment_uuid_path($annotation->image->uuid);
        $content = $disk->get("{$prefix}/{$annotation->id}.svg");
        $svg = '<?xml version="1.0" encoding="utf-8"?><svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="200" height="200" viewBox="0 0 200 200"><g><circle cx="100" cy="100" r="12" fill="#fff" /><circle cx="100" cy="100" r="10" fill="#666" /></g></svg>';
        $this->assertSame($svg, $content);
    }

    public function testHandleCircle()
    {
        config(['thumbnails.height' => 100, 'thumbnails.width' => 100]);
        $disk = Storage::fake('test');
        $image = $this->getImageMock();
        $annotation = ImageAnnotationTest::create([
            // Should handle floats correctly.
            // Make the circle large enough so the crop is not affected by the minimum
            // dimension.
            'points' => [300.4, 300.4, 200],
            'shape' => Shape::CIRCLE,
        ]);
        $job = new ProcessAnnotatedImageStub($annotation->image);
        $job->mock = $image;

        $image->shouldReceive('crop')
            ->with(90, 90, 420, 420)
            ->once()
            ->andReturn($image);

        $image->shouldReceive('writeToBuffer')->once()->andReturn('abc123');
        $job->handle();

        $prefix = fragment_uuid_path($annotation->image->uuid);
        $content = $disk->get("{$prefix}/{$annotation->id}.svg");
        $svg = '<?xml version="1.0" encoding="utf-8"?><svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="200" height="200" viewBox="90 90 420 420"><g><circle cx="300.4" cy="300.4" r="200" fill="none" vector-effect="non-scaling-stroke" stroke="#fff" stroke-width="5px" /><circle cx="300.4" cy="300.4" r="200" fill="none" vector-effect="non-scaling-stroke" stroke="#666" stroke-width="3px" /></g></svg>';
        $this->assertSame($svg, $content);
    }

    public function testHandlePolygon()
    {
        config(['thumbnails.height' => 100, 'thumbnails.width' => 100]);
        $disk = Storage::fake('test');
        $image = $this->getImageMock();
        $annotation = ImageAnnotationTest::create([
            'points' => [300, 300, 200, 200, 300, 200, 300, 300],
            'shape' => Shape::POLYGON,
        ]);
        $job = new ProcessAnnotatedImageStub($annotation->image);
        $job->mock = $image;

        $image->shouldReceive('crop')
            ->with(150, 150, 200, 200)
            ->once()
            ->andReturn($image);

        $image->shouldReceive('writeToBuffer')->once()->andReturn('abc123');
        $job->handle();

        $prefix = fragment_uuid_path($annotation->image->uuid);
        $content = $disk->get("{$prefix}/{$annotation->id}.svg");
        $svg = '<?xml version="1.0" encoding="utf-8"?><svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="200" height="200" viewBox="150 150 200 200"><g><polygon points="300,300 200,200 300,200 300,300" fill="none" vector-effect="non-scaling-stroke" stroke-linejoin="round" stroke="#fff" stroke-width="5px" /><polygon points="300,300 200,200 300,200 300,300" fill="none" vector-effect="non-scaling-stroke" stroke-linejoin="round" stroke="#666" stroke-width="3px" /></g></svg>';
        $this->assertSame($svg, $content);
    }

    public function testHandleLineString()
    {
        config(['thumbnails.height' => 100, 'thumbnails.width' => 100]);
        $disk = Storage::fake('test');
        $image = $this->getImageMock();
        $annotation = ImageAnnotationTest::create([
            'points' => [300, 300, 200, 200, 300, 200],
            'shape' => Shape::LINE,
        ]);
        $job = new ProcessAnnotatedImageStub($annotation->image);
        $job->mock = $image;

        $image->shouldReceive('crop')
            ->with(150, 150, 200, 200)
            ->once()
            ->andReturn($image);

        $image->shouldReceive('writeToBuffer')->once()->andReturn('abc123');
        $job->handle();

        $prefix = fragment_uuid_path($annotation->image->uuid);
        $content = $disk->get("{$prefix}/{$annotation->id}.svg");
        $svg = '<?xml version="1.0" encoding="utf-8"?><svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="200" height="200" viewBox="150 150 200 200"><g><polyline points="300,300 200,200 300,200" fill="none" vector-effect="non-scaling-stroke" stroke-linecap="round" stroke-linejoin="round" stroke="#fff" stroke-width="5px" /><polyline points="300,300 200,200 300,200" fill="none" vector-effect="non-scaling-stroke" stroke-linecap="round" stroke-linejoin="round" stroke="#666" stroke-width="3px" /></g></svg>';
        $this->assertSame($svg, $content);
    }

    public function testHandleRectangle()
    {
        config(['thumbnails.height' => 100, 'thumbnails.width' => 100]);
        $disk = Storage::fake('test');
        $image = $this->getImageMock();
        $annotation = ImageAnnotationTest::create([
            // Make the rectangle large enough so the crop is not affected by the minimum
            // dimension.
            'points' => [100, 100, 100, 300, 300, 300, 300, 100],
            'shape' => Shape::RECTANGLE,
        ]);
        $job = new ProcessAnnotatedImageStub($annotation->image);
        $job->mock = $image;

        $image->shouldReceive('crop')
            ->with(90, 90, 220, 220)
            ->once()
            ->andReturn($image);

        $image->shouldReceive('writeToBuffer')->once()->andReturn('abc123');
        $job->handle();

        $prefix = fragment_uuid_path($annotation->image->uuid);
        $content = $disk->get("{$prefix}/{$annotation->id}.svg");
        $svg = '<?xml version="1.0" encoding="utf-8"?><svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="200" height="200" viewBox="90 90 220 220"><g><rect x="100" y="100" width="200" height="200" transform="rotate(0,100,100)" fill="none" vector-effect="non-scaling-stroke" stroke-linejoin="round" stroke="#fff" stroke-width="5px" /><rect x="100" y="100" width="200" height="200" transform="rotate(0,100,100)" fill="none" vector-effect="non-scaling-stroke" stroke-linejoin="round" stroke="#666" stroke-width="3px" /></g></svg>';
        $this->assertSame($svg, $content);
    }

    public function testHandleEllipse()
    {
        config(['thumbnails.height' => 100, 'thumbnails.width' => 100]);
        $disk = Storage::fake('test');
        $image = $this->getImageMock();
        $annotation = ImageAnnotationTest::create([
            'points' => [100, 100, 100, 300, 300, 300, 300, 100],
            'shape' => Shape::ELLIPSE,
        ]);
        $job = new ProcessAnnotatedImageStub($annotation->image);
        $job->mock = $image;

        $image->shouldReceive('crop')
            ->with(90, 90, 220, 220)
            ->once()
            ->andReturn($image);

        $image->shouldReceive('writeToBuffer')->once()->andReturn('abc123');
        $job->handle();

        $prefix = fragment_uuid_path($annotation->image->uuid);
        $content = $disk->get("{$prefix}/{$annotation->id}.svg");
        $svg = '<?xml version="1.0" encoding="utf-8"?><svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="200" height="200" viewBox="90 90 220 220"><g><ellipse cx="200" cy="100" rx="100" ry="0" transform="rotate(0,200,100)" fill="none" vector-effect="non-scaling-stroke" stroke-linejoin="round" stroke="#fff" stroke-width="5px" /><ellipse cx="200" cy="100" rx="100" ry="0" transform="rotate(0,200,100)" fill="none" vector-effect="non-scaling-stroke" stroke-linejoin="round" stroke="#666" stroke-width="3px" /></g></svg>';
        $this->assertSame($svg, $content);
    }

    public function testHandleContainedNegative()
    {
        config(['thumbnails.height' => 100, 'thumbnails.width' => 100]);
        Storage::fake('test');
        $image = $this->getImageMock();
        $annotation = ImageAnnotationTest::create([
            'points' => [0, 0],
            'shape' => Shape::POINT,
        ]);
        $job = new ProcessAnnotatedImageStub($annotation->image);
        $job->mock = $image;

        $image->shouldReceive('crop')
            ->once()
            ->with(0, 0, 200, 200)
            ->andReturn($image);

        $image->shouldReceive('writeToBuffer')->once()->andReturn('abc123');
        $job->handle();
    }

    public function testHandleContainedPositive()
    {
        config(['thumbnails.height' => 100, 'thumbnails.width' => 100]);
        Storage::fake('test');
        $image = $this->getImageMock();
        $annotation = ImageAnnotationTest::create([
            'points' => [1000, 750],
            'shape' => Shape::POINT,
        ]);
        $job = new ProcessAnnotatedImageStub($annotation->image);
        $job->mock = $image;

        $image->shouldReceive('crop')
            ->once()
            ->with(800, 550, 200, 200)
            ->andReturn($image);

        $image->shouldReceive('writeToBuffer')->once()->andReturn('abc123');
        $job->handle();
    }

    public function testHandleContainedTooLarge()
    {
        config(['thumbnails.height' => 100, 'thumbnails.width' => 100]);
        Storage::fake('test');
        $image = $this->getImageMock();
        $image->width = 100;
        $image->height = 100;

        $annotation = ImageAnnotationTest::create([
            'points' => [50, 50],
            'shape' => Shape::POINT,
        ]);
        $job = new ProcessAnnotatedImageStub($annotation->image);
        $job->mock = $image;

        $image->shouldReceive('crop')
            ->once()
            ->with(0, 0, 100, 100)
            ->andReturn($image);

        $image->shouldReceive('writeToBuffer')->once()->andReturn('abc123');
        $job->handle();
    }

    public function testHandleMinDimension()
    {
        config(['thumbnails.height' => 100, 'thumbnails.width' => 100]);
        Storage::fake('test');
        $image = $this->getImageMock();
        $annotation = ImageAnnotationTest::create([
            'points' => [60, 60, 10],
            'shape' => Shape::CIRCLE,
        ]);
        $job = new ProcessAnnotatedImageStub($annotation->image);
        $job->mock = $image;

        $image->shouldReceive('crop')
            ->with(0, 0, 200, 200)
            ->once()
            ->andReturn($image);

        $image->shouldReceive('writeToBuffer')->once()->andReturn('abc123');
        $job->handle();
    }

    public function testHandleContainedNegativeProblematic()
    {
        config(['thumbnails.height' => 100, 'thumbnails.width' => 100]);
        Storage::fake('test');
        $image = $this->getImageMock();
        $image->width = 25;
        $image->height = 25;
        $annotation = ImageAnnotationTest::create([
            'points' => [10, 10, 15],
            'shape' => Shape::CIRCLE,
        ]);
        $job = new ProcessAnnotatedImageStub($annotation->image);
        $job->mock = $image;

        $image->shouldReceive('crop')
            ->with(0, 0, 25, 25)
            ->once()
            ->andReturn($image);

        $image->shouldReceive('writeToBuffer')->once()->andReturn('abc123');
        $job->handle();
    }

    public function testHandleContainedPositiveProblematic()
    {
        config(['thumbnails.height' => 100, 'thumbnails.width' => 100]);
        Storage::fake('test');
        $image = $this->getImageMock();
        $image->width = 25;
        $image->height = 25;
        $annotation = ImageAnnotationTest::create([
            'points' => [15, 15, 15],
            'shape' => Shape::CIRCLE,
        ]);
        $job = new ProcessAnnotatedImageStub($annotation->image);
        $job->mock = $image;

        $image->shouldReceive('crop')
            ->with(0, 0, 25, 25)
            ->once()
            ->andReturn($image);

        $image->shouldReceive('writeToBuffer')->once()->andReturn('abc123');
        $job->handle();
    }

    public function testHandleError()
    {
        $disk = Storage::fake('test');
        FileCache::shouldReceive('get')->andThrow(new Exception('error'));

        $annotation = ImageAnnotationTest::create();
        $job = new ProcessAnnotatedImage($annotation->image);
        $job->tries = 1;
        try {
            $job->handle();
            $this->fail('An exception should be thrown.');
        } catch (ProcessAnnotatedFileException $e) {
            $prefix = fragment_uuid_path($annotation->image->uuid);
            $disk->assertMissing("{$prefix}/{$annotation->id}.svg");
        }
    }

    public function testHandleGiveUpError()
    {
        $disk = Storage::fake('test');
        FileCache::shouldReceive('get')->andThrow(new Exception('cURL error 60:'));
        Log::shouldReceive('warning')->once();

        $annotation = ImageAnnotationTest::create();
        $job = new ProcessAnnotatedImage($annotation->image);
        $job->tries = 1;
        $job->handle();
        $prefix = fragment_uuid_path($annotation->image->uuid);
        $disk->assertMissing("{$prefix}/{$annotation->id}.svg");
    }

    public function testHandleGiveUpError2()
    {
        $disk = Storage::fake('test');
        FileCache::shouldReceive('get')->andThrow(new Exception("MIME type 'text/html' not allowed"));
        Log::shouldReceive('warning')->once();

        $annotation = ImageAnnotationTest::create();
        $job = new ProcessAnnotatedImage($annotation->image);
        $job->tries = 1;
        $job->handle();
        $prefix = fragment_uuid_path($annotation->image->uuid);
        $disk->assertMissing("{$prefix}/{$annotation->id}.svg");
    }

    public function testHandleGiveUpError3()
    {
        $disk = Storage::fake('test');
        FileCache::shouldReceive('get')->andThrow(new Exception('Disk [disk-10] does not have a configured driver.'));
        Log::shouldReceive('warning')->once();

        $annotation = ImageAnnotationTest::create();
        $job = new ProcessAnnotatedImage($annotation->image);
        $job->tries = 1;
        $job->handle();
        $prefix = fragment_uuid_path($annotation->image->uuid);
        $disk->assertMissing("{$prefix}/{$annotation->id}.svg");
    }

    public function testFileLockedError()
    {
        $disk = Storage::fake('test');
        Bus::fake();
        FileCache::shouldReceive('get')->andThrow(FileLockedException::class);
        Log::shouldReceive('debug')->once();

        $annotation = ImageAnnotationTest::create();
        $job = new ProcessAnnotatedImage($annotation->image);
        $job->handle();
        Bus::assertDispatched(ProcessAnnotatedImage::class, fn ($job) => $job->redispatchTries === 1);

        $prefix = fragment_uuid_path($annotation->image->uuid);
        $disk->assertMissing("{$prefix}/{$annotation->id}.svg");
    }

    public function testGiveUpRedispatch()
    {
        FileCache::shouldReceive('get')->andThrow(FileLockedException::class);
        $annotation = ImageAnnotationTest::create();
        $job = new ProcessAnnotatedImage($annotation->image, redispatchTries: 150);
        $this->expectException(ProcessAnnotatedFileException::class);
        $job->handle();
    }

    public function testGenerateFeatureVectorNew()
    {
        Storage::fake('test');
        $image = $this->getImageMock();
        $image->shouldReceive('crop')->andReturn($image);
        $image->shouldReceive('writeToBuffer')->andReturn('abc123');
        $annotation = ImageAnnotationTest::create([
            'points' => [200, 200],
            'shape' => Shape::POINT,
        ]);
        $annotationLabel = ImageAnnotationLabelTest::create([
            'annotation_id' => $annotation->id,
        ]);
        $job = new ProcessAnnotatedImageStub($annotation->image);
        $job->mock = $image;
        $job->handle();

        $box = $job->capturedCropBoxes[0];
        $this->assertSame([88, 88, 224, 224], $box);

        $vectors = ImageAnnotationLabelFeatureVector::where('annotation_id', $annotation->id)->get();
        $this->assertCount(1, $vectors);
        $this->assertSame($annotationLabel->id, $vectors[0]->id);
        $this->assertSame($annotationLabel->label_id, $vectors[0]->label_id);
        $this->assertSame($annotationLabel->label->label_tree_id, $vectors[0]->label_tree_id);
        $this->assertSame($annotation->image->volume_id, $vectors[0]->volume_id);
        $this->assertSame(range(0, 383), $vectors[0]->vector->toArray());
    }

    public function testGenerateFeatureVectorManyLabels()
    {
        Storage::fake('test');
        $image = $this->getImageMock();
        $image->shouldReceive('crop')->andReturn($image);
        $image->shouldReceive('writeToBuffer')->andReturn('abc123');
        $annotation = ImageAnnotationTest::create([
            'points' => [200, 200],
            'shape' => Shape::POINT,
        ]);
        $annotationLabel1 = ImageAnnotationLabelTest::create([
            'annotation_id' => $annotation->id,
        ]);
        $annotationLabel2 = ImageAnnotationLabelTest::create([
            'annotation_id' => $annotation->id,
        ]);
        $job = new ProcessAnnotatedImageStub($annotation->image);
        $job->mock = $image;
        $job->handle();

        $vectors = ImageAnnotationLabelFeatureVector::where('annotation_id', $annotation->id)->get();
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
        $image = $this->getImageMock(3);
        $image->shouldReceive('crop')->andReturn($image);
        $image->shouldReceive('writeToBuffer')->andReturn('abc123');
        $file = ImageTest::create();
        $annotationLabels = [];
        for ($i = 0; $i < 3; $i++) {
            $annotation = ImageAnnotationTest::create(['image_id' => $file->id, 'points' => [200, 200], 'shape' => Shape::POINT]);
            $annotationLabels[] = ImageAnnotationLabelTest::create(['annotation_id' => $annotation->id]);
        }
        // An annotation may have multiple labels in a batch.
        $annotationLabels[] = ImageAnnotationLabelTest::create(['annotation_id' => $annotation->id]);

        $job = new ProcessAnnotatedImageBatchStub($file);
        $job->mock = $image;
        $job->handle();

        $vectors = ImageAnnotationLabelFeatureVector::orderBy('id')->get();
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
        $image = $this->getImageMock();
        $image->shouldReceive('crop')->andReturn($image);
        $image->shouldReceive('writeToBuffer')->andReturn('abc123');
        $annotation = ImageAnnotationTest::create([
            'points' => [200, 200],
            'shape' => Shape::POINT,
        ]);
        $annotationLabel = ImageAnnotationLabelTest::create([
            'annotation_id' => $annotation->id,
        ]);
        $iafv = ImageAnnotationLabelFeatureVector::factory()->create([
            'id' => $annotationLabel->id,
            'annotation_id' => $annotation->id,
            'vector' => range(0, 383),
        ]);

        $annotationLabel2 = ImageAnnotationLabelTest::create([
            'annotation_id' => $annotation->id,
        ]);
        $iafv2 = ImageAnnotationLabelFeatureVector::factory()->create([
            'id' => $annotationLabel2->id,
            'annotation_id' => $annotation->id,
            'vector' => range(0, 383),
        ]);

        $job = new ProcessAnnotatedImageStub($annotation->image);
        $job->mock = $image;
        $job->featureVector = range(1, 384);
        $job->handle();

        $count = ImageAnnotationLabelFeatureVector::count();
        $this->assertSame(2, $count);
        $this->assertSame(range(1, 384), $iafv->fresh()->vector->toArray());
        $this->assertSame(range(1, 384), $iafv2->fresh()->vector->toArray());
    }

    public function testGenerateFeatureVectorReplacedAnnotationLabel()
    {
        Storage::fake('test');
        $annotation = ImageAnnotationTest::create([
            'points' => [200, 200],
            'shape' => Shape::POINT,
        ]);
        $oldLabel = ImageAnnotationLabelTest::create(['annotation_id' => $annotation->id]);
        $newLabel = null;
        $job = new ProcessAnnotatedImageStub(
            $annotation->image,
            skipPatches: true,
            skipSvgs: true
        );
        $job->beforePyworkerRequest = function () use ($annotation, $oldLabel, &$newLabel) {
            $newLabel = ImageAnnotationLabelTest::create(['annotation_id' => $annotation->id]);
            $oldLabel->delete();
        };

        $job->handle();
        $this->assertSame([$newLabel->id], ImageAnnotationLabelFeatureVector::pluck('id')->all());
    }

    public function testGenerateFeatureVectorDeletedAnnotationLabel()
    {
        Storage::fake('test');
        $annotation = ImageAnnotationTest::create([
            'points' => [200, 200],
            'shape' => Shape::POINT,
        ]);
        $annotationLabel = ImageAnnotationLabelTest::create([
            'annotation_id' => $annotation->id,
        ]);
        $job = new ProcessAnnotatedImageStub(
            $annotation->image,
            skipPatches: true,
            skipSvgs: true
        );
        // This simulates a label that is deleted while the feature vector is generated.
        $job->beforePyworkerRequest = fn () => $annotationLabel->delete();

        $job->handle();
        $this->assertSame(0, ImageAnnotationLabelFeatureVector::count());
    }

    public function testGenerateFeatureVectorDeletedAnnotationLabelInBatch()
    {
        Storage::fake('test');
        $image = $this->getImageMock(3);
        $image->shouldReceive('crop')->andReturn($image);
        $image->shouldReceive('writeToBuffer')->andReturn('abc123');
        $file = ImageTest::create();
        $annotationLabels = [];
        for ($i = 0; $i < 3; $i++) {
            $annotation = ImageAnnotationTest::create(['image_id' => $file->id, 'points' => [200, 200], 'shape' => Shape::POINT]);
            $annotationLabels[] = ImageAnnotationLabelTest::create(['annotation_id' => $annotation->id]);
        }
        $deleted = $annotationLabels[1];

        $job = new ProcessAnnotatedImageStub($file);
        $job->mock = $image;
        // This simulates a label that is deleted while the feature vectors are
        // generated. The other feature vectors of the batch must still be written.
        $job->beforePyworkerRequest = fn () => $deleted->delete();
        $job->handle();

        $expect = [$annotationLabels[0]->id, $annotationLabels[2]->id];
        $this->assertSame($expect, ImageAnnotationLabelFeatureVector::orderBy('id')->pluck('id')->all());
    }

    public function testGenerateFeatureVectorDeletedAnnotationLabelBeforeUpsert()
    {
        Storage::fake('test');
        $image = $this->getImageMock(3);
        $image->shouldReceive('crop')->andReturn($image);
        $image->shouldReceive('writeToBuffer')->andReturn('abc123');
        $file = ImageTest::create();
        $annotationLabels = [];
        for ($i = 0; $i < 3; $i++) {
            $annotation = ImageAnnotationTest::create(['image_id' => $file->id, 'points' => [200, 200], 'shape' => Shape::POINT]);
            $annotationLabels[] = ImageAnnotationLabelTest::create(['annotation_id' => $annotation->id]);
        }
        // Use the first label so the individual retry fails for it, too.
        $deleted = $annotationLabels[0];

        $job = new ProcessAnnotatedImageStub($file);
        $job->mock = $image;
        // The labels are already loaded at this point, so the upsert of the batch fails
        // with a foreign key violation. Use a query instead of $deleted->delete()
        // because the failed upsert also rolls back the deletion, so it must be possible
        // to repeat it.
        $job->beforeUpsert = fn () => $deleted->newQuery()->whereKey($deleted->id)->delete();
        $job->handle();

        $expect = [$annotationLabels[1]->id, $annotationLabels[2]->id];
        $this->assertSame($expect, ImageAnnotationLabelFeatureVector::orderBy('id')->pluck('id')->all());
    }

    public function testGenerateFeatureVectorDeletedAnnotationLabelMultipleBatches()
    {
        Storage::fake('test');
        $image = $this->getImageMock(4);
        $image->shouldReceive('crop')->andReturn($image);
        $image->shouldReceive('writeToBuffer')->andReturn('abc123');
        $file = ImageTest::create();
        $annotationLabels = [];
        for ($i = 0; $i < 4; $i++) {
            $annotation = ImageAnnotationTest::create(['image_id' => $file->id, 'points' => [200, 200], 'shape' => Shape::POINT]);
            $annotationLabels[] = ImageAnnotationLabelTest::create(['annotation_id' => $annotation->id]);
        }
        $deleted = $annotationLabels[0];

        $job = new ProcessAnnotatedImageBatchStub($file);
        $job->mock = $image;
        // Only the first batch contains the deleted label. The following batch must
        // still be written.
        $job->beforePyworkerRequest = fn () => $deleted->delete();
        $job->handle();

        $expect = array_map(fn ($al) => $al->id, array_slice($annotationLabels, 1));
        $this->assertSame($expect, ImageAnnotationLabelFeatureVector::orderBy('id')->pluck('id')->all());
    }

    public function testHandlePatchOnly()
    {
        $disk = Storage::fake('test');
        $image = $this->getImageMock();
        $image->shouldReceive('crop')->andReturn($image);
        $image->shouldReceive('writeToBuffer')->andReturn('abc123');

        $annotation = ImageAnnotationTest::create([
            'points' => [200, 200],
            'shape' => Shape::POINT,
        ]);
        ImageAnnotationLabelTest::create(['annotation_id' => $annotation->id]);
        $job = new ProcessAnnotatedImageStub(
            $annotation->image,
            skipFeatureVectors: true,
            skipSvgs: true
        );
        $job->mock = $image;

        $job->handle();
        $prefix = fragment_uuid_path($annotation->image->uuid);
        $disk->assertExists("{$prefix}/{$annotation->id}.jpg");
        $disk->assertMissing("{$prefix}/{$annotation->id}.svg");
        $this->assertSame(0, ImageAnnotationLabelFeatureVector::count());
    }

    public function testHandleFeatureVectorOnly()
    {
        $disk = Storage::fake('test');
        $annotation = ImageAnnotationTest::create([
            'points' => [200, 200],
            'shape' => Shape::POINT,
        ]);
        ImageAnnotationLabelTest::create(['annotation_id' => $annotation->id]);
        $job = new ProcessAnnotatedImageStub(
            $annotation->image,
            skipPatches: true,
            skipSvgs: true
        );

        $job->handle();
        $prefix = fragment_uuid_path($annotation->image->uuid);
        $disk->assertMissing("{$prefix}/{$annotation->id}.jpg");
        $disk->assertMissing("{$prefix}/{$annotation->id}.svg");
        $this->assertSame(1, ImageAnnotationLabelFeatureVector::count());
    }

    public function testHandleSvgOnly()
    {
        FileCache::shouldReceive('get')->never();
        $disk = Storage::fake('test');

        $annotation = ImageAnnotationTest::create([
            'points' => [200, 200],
            'shape' => Shape::POINT,
        ]);
        ImageAnnotationLabelTest::create(['annotation_id' => $annotation->id]);
        $job = new ProcessAnnotatedImageStub(
            $annotation->image,
            skipFeatureVectors: true,
            skipPatches: true
        );

        $job->handle();
        $prefix = fragment_uuid_path($annotation->image->uuid);
        $disk->assertMissing("{$prefix}/{$annotation->id}.jpg");
        $disk->assertExists("{$prefix}/{$annotation->id}.svg");
        $this->assertSame(0, ImageAnnotationLabelFeatureVector::count());
    }

    public function testHandleMultipleAnnotations()
    {
        $disk = Storage::fake('test');
        $image = $this->getImageMock(2);
        $annotation1 = ImageAnnotationTest::create([
            'points' => [100, 100],
            'shape' => Shape::POINT,
        ]);
        ImageAnnotationLabelTest::create(['annotation_id' => $annotation1->id]);
        $annotation2 = ImageAnnotationTest::create([
            'points' => [120, 120],
            'shape' => Shape::POINT,
            'image_id' => $annotation1->image_id,
        ]);
        ImageAnnotationLabelTest::create(['annotation_id' => $annotation2->id]);

        $job = new ProcessAnnotatedImageStub($annotation1->image);
        $job->mock = $image;

        $image->shouldReceive('crop')
            ->twice()
            ->andReturn($image);

        $image->shouldReceive('writeToBuffer')->twice()->andReturn('abc123');
        $job->handle();
        $prefix = fragment_uuid_path($annotation1->image->uuid);
        $disk->assertExists("{$prefix}/{$annotation1->id}.jpg");
        $disk->assertExists("{$prefix}/{$annotation2->id}.jpg");
        $disk->assertExists("{$prefix}/{$annotation1->id}.svg");
        $disk->assertExists("{$prefix}/{$annotation2->id}.svg");
        $this->assertSame(2, ImageAnnotationLabelFeatureVector::count());
    }

    public function testHandleOnlyAnnotations()
    {
        $disk = Storage::fake('test');
        $image = $this->getImageMock(1);
        $annotation1 = ImageAnnotationTest::create([
            'points' => [100, 100],
            'shape' => Shape::POINT,
        ]);
        ImageAnnotationLabelTest::create(['annotation_id' => $annotation1->id]);
        $annotation2 = ImageAnnotationTest::create([
            'points' => [120, 120],
            'shape' => Shape::POINT,
            'image_id' => $annotation1->image_id,
        ]);
        ImageAnnotationLabelTest::create(['annotation_id' => $annotation2->id]);

        $job = new ProcessAnnotatedImageStub($annotation1->image, only: [$annotation1->id]);
        $job->mock = $image;

        $image->shouldReceive('crop')
            ->once()
            ->andReturn($image);

        $image->shouldReceive('writeToBuffer')->once()->andReturn('abc123');
        $job->handle();
        $prefix = fragment_uuid_path($annotation1->image->uuid);
        $disk->assertExists("{$prefix}/{$annotation1->id}.jpg");
        $disk->assertExists("{$prefix}/{$annotation1->id}.svg");
        $disk->assertMissing("{$prefix}/{$annotation2->id}.jpg");
        $disk->assertMissing("{$prefix}/{$annotation2->id}.svg");
        $this->assertSame(1, ImageAnnotationLabelFeatureVector::count());
    }

    public function testHandleInvalidShape()
    {
        config(['thumbnails.height' => 100, 'thumbnails.width' => 100]);
        $disk = Storage::fake('test');
        $image = $this->getImageMock();
        $annotation = ImageAnnotationTest::create([
            // This is a real-world example where someone managed to create a zero-sized
            // rectangle.
            'points' => [844.69, 1028.44, 844.69, 1028.44, 844.69, 1028.44, 844.69, 1028.44],
            'shape' => Shape::RECTANGLE,
        ]);
        $job = new ProcessAnnotatedImageStub($annotation->image);
        $job->mock = $image;

        $image->shouldReceive('crop')
            ->once()
            ->andReturn($image);

        $image->shouldReceive('writeToBuffer')->once()->andReturn('abc123');

        // Assert that no exception is thrown
        $job->handle();

    }

    public function testHandleFeatureVectorTiledImage()
    {
        $vipsImage = $this->getImageMock(0);

        $disk = Storage::fake('test');
        $image = Image::factory()->create([
            'attrs' => ['width' => 40000, 'height' => 40000],
            'tiled' => true,
        ]);
        $annotation = ImageAnnotationTest::create([
            'points' => [20000, 20000],
            'shape' => Shape::POINT,
            'image_id' => $image->id,
        ]);
        ImageAnnotationLabelTest::create(['annotation_id' => $annotation->id]);
        $job = new ProcessAnnotatedImageStub(
            $image,
            skipPatches: true,
            skipSvgs: true
        );
        $job->mock = $vipsImage;

        $job->handle();
        $prefix = fragment_uuid_path($annotation->image->uuid);
        $this->assertSame(1, ImageAnnotationLabelFeatureVector::count());

        $box = $job->capturedCropBoxes[0];
        // These are the coordinates of the cropped image.
        $this->assertSame([19888, 19888, 224, 224], $box);
    }

    public function testHandleFeatureVectorTiledImageLargePatch()
    {
        $vipsImage = $this->getImageMock(0);

        $disk = Storage::fake('test');
        $image = Image::factory()->create([
            'attrs' => ['width' => 40000, 'height' => 40000],
            'tiled' => true,
        ]);
        $annotation = ImageAnnotationTest::create([
            'points' => [0, 0, 10000, 0, 10000, 10000, 0, 10000, 0, 0],
            'shape' => Shape::POLYGON,
            'image_id' => $image->id,
        ]);
        ImageAnnotationLabelTest::create(['annotation_id' => $annotation->id]);
        $job = new ProcessAnnotatedImageStub(
            $image,
            skipPatches: true,
            skipSvgs: true
        );
        $job->mock = $vipsImage;

        $job->handle();
        $prefix = fragment_uuid_path($annotation->image->uuid);
        $this->assertSame(1, ImageAnnotationLabelFeatureVector::count());

        $box = $job->capturedCropBoxes[0];
        // These are the coordinates of the cropped image.
        $this->assertSame([0, 0, 10000, 10000], $box);
    }

    public function testHandleFlatLineStringVector()
    {
        $image = $this->getImageMock(0);
        $annotation = ImageAnnotationTest::create([
            'points' => [300, 300, 400, 300],
            'shape' => Shape::LINE,
        ]);
        $job = new ProcessAnnotatedImageStub($annotation->image, skipPatches: true, skipSvgs: true);
        $job->mock = $image;

        $job->handle();

        $box = $job->capturedCropBoxes[0];
        // The height is padded to ensure a minimum size of 32 px.
        $this->assertSame([300, 284, 100, 32], $box);
    }

    protected function getImageMock($times = 1)
    {
        $image = Mockery::mock();
        $image->width = 1000;
        $image->height = 750;
        $image->shouldReceive('resize')
            ->times($times)
            ->andReturn($image);

        return $image;
    }
}

class ProcessAnnotatedImageStub extends ProcessAnnotatedImage
{
    public $mock;
    public $featureVector;
    public $capturedCropBoxes = [];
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

    public function getVipsImage(string $path, array $options = [])
    {
        return $this->mock;
    }

    protected function getVipsImageForPyworker(string $path, array $options = [])
    {
        // Return the mock directly, skipping RGB conversion
        return $this->getVipsImage($path, $options);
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

class ProcessAnnotatedImageBatchStub extends ProcessAnnotatedImageStub
{
    const FEATURE_VECTOR_BATCH_SIZE = 2;
}
