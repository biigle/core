<?php

namespace Biigle\Tests;

use Biigle\Enums\MediaType;
use Biigle\Enums\Role;
use Biigle\Events\ImagesDeleted;
use Biigle\Events\TiledImagesDeleted;
use Biigle\Image;
use Biigle\Services\MetadataParsing\ImageCsvParser;
use Biigle\Volume;
use Cache;
use Carbon\Carbon;
use Event;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use ModelTestCase;
use Storage;

class VolumeTest extends ModelTestCase
{
    /**
     * The model class this class will test.
     */
    protected static $modelClass = Volume::class;

    public function testAttributes()
    {
        $this->assertNotNull($this->model->name);
        $this->assertNotNull($this->model->url);
        $this->assertNotNull($this->model->media_type);
        $this->assertNotNull($this->model->creator_id);
        $this->assertNotNull($this->model->created_at);
        $this->assertNotNull($this->model->updated_at);
    }

    public function testNameRequired()
    {
        $this->model->name = null;
        $this->expectException(QueryException::class);
        $this->model->save();
    }

    public function testUrlRequired()
    {
        $this->model->url = null;
        $this->expectException(QueryException::class);
        $this->model->save();
    }

    public function testMediaTypeRequired()
    {
        $this->model->media_type = null;
        $this->expectException(QueryException::class);
        $this->model->save();
    }

    public function testCreatorOnDeleteSetNull()
    {
        $this->model->creator()->delete();
        $this->assertNull($this->model->fresh()->creator_id);
    }

    public function testImages()
    {
        $image = ImageTest::create(['volume_id' => $this->model->id]);
        $this->assertSame($image->id, $this->model->images()->first()->id);
    }

    public function testVideos()
    {
        $video = VideoTest::create(['volume_id' => $this->model->id]);
        $this->assertSame($video->id, $this->model->videos()->first()->id);
    }

    public function testFiles()
    {
        $image = ImageTest::create(['volume_id' => $this->model->id]);
        $video = VideoTest::create(['volume_id' => $this->model->id]);
        $this->assertSame($image->uuid, $this->model->files()->first()->uuid);
        $this->model->media_type = MediaType::VIDEO;
        $this->model->save();
        $this->assertSame($video->uuid, $this->model->files()->first()->uuid);
    }

    public function testIsImageVolume()
    {
        $this->assertTrue($this->model->isImageVolume());
        $this->model->media_type = MediaType::VIDEO;
        $this->model->save();
        $this->assertFalse($this->model->isImageVolume());
    }

    public function testIsVideoVolume()
    {
        $this->assertFalse($this->model->isVideoVolume());
        $this->model->media_type = MediaType::VIDEO;
        $this->model->save();
        $this->assertTrue($this->model->isVideoVolume());
    }

    public function testProjects()
    {
        $project = ProjectTest::create();
        $this->assertSame(0, $this->model->projects()->count());
        $project->volumes()->attach($this->model);
        $this->assertSame(1, $this->model->projects()->count());
    }

    public function testCastsAttrs()
    {
        $this->model->attrs = [1, 2, 3];
        $this->model->save();
        $this->assertSame([1, 2, 3], $this->model->fresh()->attrs);
    }

    public function testParseFilesQueryString()
    {
        $return = Volume::parseFilesQueryString('');
        $this->assertSame([], $return);

        $return = Volume::parseFilesQueryString(', 1.jpg , , 2.jpg, , , ');
        $this->assertSame(['1.jpg', '2.jpg'], $return);

        $return = Volume::parseFilesQueryString(' 1.jpg ');
        $this->assertSame(['1.jpg'], $return);

        $return = Volume::parseFilesQueryString("'1.jpg', '2.jpg'");
        $this->assertSame(['1.jpg', '2.jpg'], $return);

        $return = Volume::parseFilesQueryString('"1.jpg", "2.jpg"');
        $this->assertSame(['1.jpg', '2.jpg'], $return);

        // Filenames with commas can be enclosed in double quotes.
        $return = Volume::parseFilesQueryString('"1,2.jpg", 3.jpg,"4, 5.jpg"');
        $this->assertSame(['1,2.jpg', '3.jpg', '4, 5.jpg'], $return);

        // Double quotes in enclosed filenames are escaped with another double quote.
        $return = Volume::parseFilesQueryString('"1 ""a"", 2.jpg", 3"b.jpg');
        $this->assertSame(['1 "a", 2.jpg', '3"b.jpg'], $return);
    }

    public function testJoinFilesQueryString()
    {
        $this->assertSame('', Volume::joinFilesQueryString([]));
        $this->assertSame('1.jpg,2.jpg', Volume::joinFilesQueryString(['1.jpg', '2.jpg']));

        $files = ['1,2.jpg', '3.jpg', '4 "a", 5.jpg', '6"b.jpg'];
        $string = Volume::joinFilesQueryString($files);
        $this->assertSame('"1,2.jpg",3.jpg,"4 ""a"", 5.jpg","6""b.jpg"', $string);
        $this->assertSame($files, Volume::parseFilesQueryString($string));
    }

    public function testImagesDeletedEventOnDelete()
    {
        Event::fake([ImagesDeleted::class]);

        $image = ImageTest::create(['volume_id' => $this->model->id]);
        $this->model->delete();

        Event::assertDispatched(ImagesDeleted::class, fn ($event) => $event->uuids[0] === $image->uuid);
    }

    public function testTiledImagesDeletedEventOnDelete()
    {
        Event::fake([ImagesDeleted::class, TiledImagesDeleted::class]);

        $image = ImageTest::create(['volume_id' => $this->model->id, 'tiled' => true]);
        $this->model->delete();

        Event::assertDispatched(ImagesDeleted::class, fn ($event) => $event->uuids[0] === $image->uuid);
        Event::assertDispatched(TiledImagesDeleted::class, fn ($event) => $event->uuids[0] === $image->uuid);
    }

    public function testAnnotationSessions()
    {
        $this->assertFalse($this->model->annotationSessions()->exists());
        $session = AnnotationSessionTest::create(['volume_id' => $this->model->id]);
        $this->assertTrue($this->model->annotationSessions()->exists());
    }

    public function testActiveAnnotationSession()
    {
        $active = AnnotationSessionTest::create([
            'volume_id' => $this->model->id,
            'starts_at' => Carbon::yesterday(),
            'ends_at' => Carbon::tomorrow(),
        ]);

        AnnotationSessionTest::create([
            'volume_id' => $this->model->id,
            'starts_at' => Carbon::yesterday()->subDay(),
            'ends_at' => Carbon::yesterday(),
        ]);

        $this->assertSame($active->id, $this->model->activeAnnotationSession->id);
    }

    public function testHasConflictingAnnotationSession()
    {
        $a = AnnotationSessionTest::create([
            'volume_id' => $this->model->id,
            'starts_at' => '2016-09-04',
            'ends_at' => '2016-09-07',
        ]);

        $this->assertFalse($this->model->hasConflictingAnnotationSession($a));

        /*
         * |--a--|
         *  |-b-|
         */
        $b = AnnotationSessionTest::make([
            'volume_id' => $this->model->id,
            'starts_at' => '2016-09-05',
            'ends_at' => '2016-09-06',
        ]);

        $this->assertTrue($this->model->hasConflictingAnnotationSession($b));

        /*
         *   |--a--|
         * |-b-|
         */
        $b = AnnotationSessionTest::make([
            'volume_id' => $this->model->id,
            'starts_at' => '2016-09-03',
            'ends_at' => '2016-09-05',
        ]);

        $this->assertTrue($this->model->hasConflictingAnnotationSession($b));

        /*
         * |--a--|
         *     |-b-|
         */
        $b = AnnotationSessionTest::make([
            'volume_id' => $this->model->id,
            'starts_at' => '2016-09-06',
            'ends_at' => '2016-09-08',
        ]);

        $this->assertTrue($this->model->hasConflictingAnnotationSession($b));

        /*
         *  |--a--|
         * |---b---|
         */
        $b = AnnotationSessionTest::make([
            'volume_id' => $this->model->id,
            'starts_at' => '2016-09-03',
            'ends_at' => '2016-09-08',
        ]);

        $this->assertTrue($this->model->hasConflictingAnnotationSession($b));

        /*
         *     |--a--|
         * |-b-|
         */
        $b = AnnotationSessionTest::make([
            'volume_id' => $this->model->id,
            'starts_at' => '2016-09-03',
            'ends_at' => '2016-09-04',
        ]);

        $this->assertFalse($this->model->hasConflictingAnnotationSession($b));

        /*
         * |--a--|
         *       |-b-|
         */
        $b = AnnotationSessionTest::make([
            'volume_id' => $this->model->id,
            'starts_at' => '2016-09-07',
            'ends_at' => '2016-09-08',
        ]);

        $this->assertFalse($this->model->hasConflictingAnnotationSession($b));

        $b->save();
        $b = $b->fresh();
        // should not count the own annotation session (for updating)
        $this->assertFalse($this->model->hasConflictingAnnotationSession($b));
    }

    public function testUsers()
    {
        $editor = Role::EDITOR;
        $u1 = UserTest::create();
        $u2 = UserTest::create();
        $u3 = UserTest::create();
        $u4 = UserTest::create();

        $p1 = ProjectTest::create();
        $p1->addUserId($u1, $editor->value);
        $p1->addUserId($u2, $editor->value);
        $p1->volumes()->attach($this->model);

        $p2 = ProjectTest::create();
        $p2->addUserId($u2, $editor->value);
        $p2->addUserId($u3, $editor->value);
        $p2->volumes()->attach($this->model);

        $users = $this->model->users()->get();
        // project creators are counted, too
        $this->assertSame(5, $users->count());
        $this->assertSame(1, $users->where('id', $u1->id)->count());
        $this->assertSame(1, $users->where('id', $u2->id)->count());
        $this->assertSame(1, $users->where('id', $u3->id)->count());
        $this->assertSame(0, $users->where('id', $u4->id)->count());
    }

    public function testIsRemote()
    {
        $t = static::create(['url' => '/local/path']);
        $this->assertFalse($t->isRemote());
        $t->url = 'http://remote.path';
        $this->assertTrue($t->isRemote());
        $t->url = 'https://remote.path';
        $this->assertTrue($t->isRemote());
    }

    public function testOrderedImages()
    {
        ImageTest::create([
            'filename' => 'b.jpg',
            'volume_id' => $this->model->id,
        ]);
        ImageTest::create([
            'filename' => 'a.jpg',
            'volume_id' => $this->model->id,
        ]);
        $this->assertSame('a.jpg', $this->model->orderedImages()->first()->filename);
    }

    public function testOrderedFilesImage()
    {
        ImageTest::create([
            'filename' => 'b.jpg',
            'volume_id' => $this->model->id,
        ]);
        ImageTest::create([
            'filename' => 'a.jpg',
            'volume_id' => $this->model->id,
        ]);
        $this->assertSame('a.jpg', $this->model->orderedFiles()->first()->filename);
    }

    public function testOrderedFilesVideo()
    {
        $this->model->media_type = MediaType::VIDEO;

        VideoTest::create([
            'filename' => 'b.mp4',
            'volume_id' => $this->model->id,
        ]);
        VideoTest::create([
            'filename' => 'a.mp4',
            'volume_id' => $this->model->id,
        ]);
        $this->assertSame('a.mp4', $this->model->orderedFiles()->first()->filename);
    }

    public function testGetThumbnailAttributeNull()
    {
        $this->assertSame(null, $this->model->thumbnail);
    }

    public function testGetThumbnailAttributeImage()
    {
        $i1 = ImageTest::create([
            'filename' => 'a.jpg',
            'volume_id' => $this->model->id,
        ]);
        $i2 = ImageTest::create([
            'filename' => 'b.jpg',
            'volume_id' => $this->model->id,
        ]);
        $i3 = ImageTest::create([
            'filename' => 'c.jpg',
            'volume_id' => $this->model->id,
        ]);

        // Should be the middle image ordered by name.
        $this->assertSame($i2->uuid, $this->model->thumbnail->uuid);

        // If the thumbnail is deleted, purge the cache so a new thumbnail is selected.
        $i2->delete();
        $this->assertSame($i1->uuid, $this->model->thumbnail->uuid);
    }

    public function testGetThumbnailAttributeVideo()
    {
        $this->model->media_type = MediaType::VIDEO;

        $v1 = VideoTest::create([
            'filename' => 'a.mp4',
            'volume_id' => $this->model->id,
        ]);
        $v2 = VideoTest::create([
            'filename' => 'b.mp4',
            'volume_id' => $this->model->id,
        ]);
        $v3 = VideoTest::create([
            'filename' => 'c.mp4',
            'volume_id' => $this->model->id,
        ]);

        // Should be the middle image ordered by name.
        $this->assertSame($v2->uuid, $this->model->thumbnail->uuid);

        // If the thumbnail is deleted, purge the cache so a new thumbnail is selected.
        $v2->delete();
        $this->assertSame($v1->uuid, $this->model->thumbnail->uuid);
    }

    public function testHasGeoInfo()
    {
        $this->assertFalse($this->model->hasGeoInfo());
        ImageTest::create([
            'lng' => 5.5,
            'lat' => 5.5,
            'volume_id' => $this->model->id,
        ]);
        $this->assertFalse($this->model->hasGeoInfo());
        $this->model->flushGeoInfoCache();
        $this->assertTrue($this->model->hasGeoInfo());
    }

    public function testFlushGeoInfoCacheProjects()
    {
        $p = ProjectTest::create();
        $p->volumes()->attach($this->model);
        $this->assertFalse($this->model->hasGeoInfo());
        $this->assertFalse($p->hasGeoInfo());
        ImageTest::create([
            'lng' => 5.5,
            'lat' => 5.5,
            'volume_id' => $this->model->id,
        ]);
        $this->model->flushGeoInfoCache();
        $this->assertTrue($this->model->hasGeoInfo());
        $this->assertTrue($p->hasGeoInfo());
    }

    public function testHasTiledImages()
    {
        ImageTest::create(['tiled' => false, 'volume_id' => $this->model->id]);
        $this->assertFalse($this->model->hasTiledImages());
        ImageTest::create(['tiled' => true, 'volume_id' => $this->model->id, 'filename' => 'abc']);
        $this->assertFalse($this->model->hasTiledImages());
        Cache::flush();
        $this->assertTrue($this->model->hasTiledImages());
    }

    public function testHandleAttribute()
    {
        $this->model->handle = '10.3389/fmars.2017.00083';
        $this->model->save();
        $this->assertSame('10.3389/fmars.2017.00083', $this->model->fresh()->handle);
    }

    public function testScopeAccessibleBy()
    {
        $user = UserTest::create();
        $project = ProjectTest::create();
        $project->addUserId($user->id, Role::GUEST);

        $ids = Volume::accessibleBy($user)->pluck('id');
        $this->assertEmpty($ids);

        $project->addVolumeId($this->model->id);

        $ids = Volume::accessibleBy($user)->pluck('id');
        $this->assertContains($this->model->id, $ids);
    }

    public function testSanitizeUrl()
    {
        $this->model->url = 'http://example.com/images/';
        $this->assertSame('http://example.com/images', $this->model->url);

        $this->model->url = 'disk://';
        $this->assertSame('disk://', $this->model->url);
    }

    public function testGetThumbnailsAttribute()
    {
        $id = $this->model->id;
        for ($i = 0; $i < 11; $i++) {
            ImageTest::create(['volume_id' => $id, 'filename' => "file{$i}"]);
        }

        $thumbnails = $this->model->thumbnails;
        $this->assertCount(10, $thumbnails);
        $this->assertInstanceOf(Image::class, $thumbnails[0]);
    }

    public function testPreloadThumbnails()
    {
        $other = static::create();
        $i1 = ImageTest::create(['volume_id' => $this->model->id, 'filename' => 'a.jpg']);
        $i2 = ImageTest::create(['volume_id' => $other->id, 'filename' => 'b.jpg']);

        // Cache the thumbnails of one volume but not of the other.
        $this->model->thumbnails;
        $this->assertTrue(Cache::has("volume-thumbnails-{$this->model->id}"));
        $this->assertFalse(Cache::has("volume-thumbnails-{$other->id}"));

        $volumes = Volume::whereIn('id', [$this->model->id, $other->id])
            ->orderBy('id')
            ->get();
        Volume::preloadThumbnails($volumes);

        // Missing thumbnails are cached, too.
        $this->assertTrue(Cache::has("volume-thumbnails-{$other->id}"));

        // The preloaded volumes don't read from the cache any more.
        Cache::forget("volume-thumbnails-{$this->model->id}");
        Cache::forget("volume-thumbnails-{$other->id}");
        $this->assertStringContainsString($i1->uuid, $volumes[0]->thumbnailUrl);
        $this->assertCount(1, $volumes[0]->thumbnailsUrl);
        $this->assertStringContainsString($i1->uuid, $volumes[0]->thumbnailsUrl[0]);
        $this->assertStringContainsString($i2->uuid, $volumes[1]->thumbnailUrl);
        $this->assertFalse(Cache::has("volume-thumbnails-{$this->model->id}"));
        $this->assertFalse(Cache::has("volume-thumbnails-{$other->id}"));
    }

    public function testPreloadThumbnailsSameAsAccessors()
    {
        for ($i = 0; $i < 25; $i++) {
            ImageTest::create(['volume_id' => $this->model->id, 'filename' => "file{$i}.jpg"]);
        }

        $expectedUrl = $this->model->thumbnailUrl;
        $expectedUrls = $this->model->thumbnailsUrl->all();

        $volume = Volume::find($this->model->id);
        Volume::preloadThumbnails([$volume]);
        $this->assertSame($expectedUrl, $volume->thumbnailUrl);
        $this->assertSame($expectedUrls, $volume->thumbnailsUrl->all());
    }

    public function testPreloadThumbnailsEmpty()
    {
        Volume::preloadThumbnails([]);
        $this->assertTrue(true);
    }

    public function testFlushThumbnailCacheResetsPreloadedThumbnails()
    {
        $volume = Volume::find($this->model->id);
        Volume::preloadThumbnails([$volume]);
        $this->assertNull($volume->thumbnailUrl);

        $image = ImageTest::create(['volume_id' => $volume->id, 'filename' => 'a.jpg']);
        // The preloaded thumbnails are kept until the cache is flushed.
        $this->assertNull($volume->thumbnailUrl);

        $volume->flushThumbnailCache();
        $this->assertStringContainsString($image->uuid, $volume->thumbnailUrl);
    }

    public function testGetThumbnailsAttributeWithGapsInIds()
    {
        $id = $this->model->id;
        $images = [];

        // Create 40 images to ensure step = 4 (40/10 = 4, which is even)
        for ($i = 0; $i < 40; $i++) {
            $images[] = ImageTest::create(['volume_id' => $id, 'filename' => sprintf("file%03d.jpg", $i)]);
        }

        // Delete all even-numbered ID images to create gaps
        // This creates a scenario where step=4 (even) but only odd IDs remain
        // Since no odd number is divisible by 4, old algorithm returns 0 thumbnails
        foreach ($images as $image) {
            if ($image->id % 2 == 0) {
                $image->delete();
            }
        }

        // Clear cache to ensure fresh calculation
        $this->model->flushThumbnailCache();

        $thumbnails = $this->model->thumbnails;

        $this->assertCount(10, $thumbnails);
    }

    public function testGetThumbnailUrlAttributeImage()
    {
        $this->assertNull($this->model->thumbnailUrl);

        $i = ImageTest::create([
            'filename' => 'a.jpg',
            'volume_id' => $this->model->id,
        ]);

        $this->model->flushThumbnailCache();
        $this->assertStringContainsString($i->uuid, $this->model->thumbnailUrl);
    }

    public function testGetThumbnailUrlAttributeVideo()
    {
        $this->model->media_type = MediaType::VIDEO;
        $this->assertNull($this->model->thumbnailUrl);

        $v = VideoTest::create([
            'filename' => 'a.mp4',
            'volume_id' => $this->model->id,
        ]);

        $this->model->flushThumbnailCache();
        $this->assertStringContainsString($v->uuid, $this->model->thumbnailUrl);
    }

    public function testGetThumbnailsUrlAttributeImage()
    {
        $this->assertEmpty($this->model->thumbnailsUrl);

        $i = ImageTest::create([
            'filename' => 'a.jpg',
            'volume_id' => $this->model->id,
        ]);

        $this->model->flushThumbnailCache();
        $this->assertStringContainsString($i->uuid, $this->model->thumbnailsUrl[0]);
    }

    public function testGetThumbnailsUrlAttributeVideo()
    {
        $this->model->media_type = MediaType::VIDEO;
        $this->assertNull($this->model->thumbnailUrl);

        $v = VideoTest::create([
            'filename' => 'a.mp4',
            'volume_id' => $this->model->id,
        ]);

        $this->model->flushThumbnailCache();
        $this->assertStringContainsString($v->uuid, $this->model->thumbnailsUrl[0]);
    }

    public function testCreatingAsyncAttr()
    {
        $this->assertFalse($this->model->creating_async);

        $this->model->creating_async = true;
        $this->model->save();
        $this->assertTrue($this->model->fresh()->creating_async);

        $this->model->creating_async = false;
        $this->model->save();
        $this->assertFalse($this->model->fresh()->creating_async);
    }

    public function testSaveMetadata()
    {
        $disk = Storage::fake('metadata');
        $csv = __DIR__."/../files/image-metadata.csv";
        $file = new UploadedFile($csv, 'metadata.csv', 'text/csv', null, true);

        $this->assertFalse($this->model->hasMetadata());
        $this->model->saveMetadata($file);

        $disk->assertExists($this->model->id.'.csv');
        $this->assertTrue($this->model->hasMetadata());
        $this->assertEquals($this->model->id.'.csv', $this->model->metadata_file_path);
    }

    public function testDeleteMetadataOnDelete()
    {
        $disk = Storage::fake('metadata');
        $disk->put($this->model->id.'.csv', 'abc');
        $this->model->metadata_file_path = $this->model->id.'.csv';
        $this->model->save();
        $this->model->delete();
        $disk->assertMissing($this->model->id.'.csv');
    }

    public function testDeleteMetadata()
    {
        $disk = Storage::fake('metadata');
        $disk->put($this->model->id.'.csv', 'abc');
        $this->model->metadata_file_path = $this->model->id.'.csv';
        $this->model->metadata_parser = 'myparser';
        $this->model->save();
        $this->model->deleteMetadata();
        $disk->assertMissing($this->model->id.'.csv');
        $this->model->refresh();
        $this->assertNull($this->model->metadata_file_path);
        $this->assertNull($this->model->metadata_parser);
    }

    public function testGetMetadata()
    {
        $this->assertNull($this->model->getMetadata());
        $disk = Storage::fake('metadata');
        $this->model->metadata_file_path = $this->model->id.'.csv';
        $disk->put($this->model->metadata_file_path, "filename,area\n1.jpg,2.5");
        $this->model->metadata_parser = ImageCsvParser::class;
        $metadata = $this->model->getMetadata();
        $fileMeta = $metadata->getFile('1.jpg');
        $this->assertSame(2.5, $fileMeta->area);
    }

    public function testExportArea()
    {
        $this->model->exportArea = [10, 20, 30, 40];
        $this->model->save();

        $expect = [10, 20, 30, 40];
        $this->assertEquals($expect, $this->model->fresh()->exportArea);

        $this->model->exportArea = null;
        $this->model->save();
        $this->assertNull($this->model->fresh()->exportArea);
    }

    public function testExportAreaNotThere()
    {
        $this->model->attrs = ['something' => 'else'];
        $this->assertNull($this->model->exportArea);
    }

    public function testExportAreaTooShort()
    {
        $this->expectException(\Exception::class);
        $this->model->exportArea = [10];
    }

    public function testExportInvalidType()
    {
        $this->expectException(\TypeError::class);
        $this->model->exportArea = 'abc';
    }

    public function testExportAreaNoInteger()
    {
        $this->expectException(\Exception::class);
        $this->model->exportArea = ['10', 20, 30, 40];
    }
}
