<?php

namespace Biigle\Tests\Http\Controllers\Views\Projects;

use ApiTestCase;
use Biigle\Enums\MediaType;
use Biigle\Tests\VolumeTest;

class ProjectReportsControllerTest extends ApiTestCase
{
    private const IMAGE_REPORT_TYPES = [
        'ImageAnnotations\Abundance',
        'ImageAnnotations\AnnotationLocation',
        'ImageAnnotations\Area',
        'ImageAnnotations\Basic',
        'ImageAnnotations\Coco',
        'ImageAnnotations\Csv',
        'ImageAnnotations\Extended',
        'ImageAnnotations\Full',
        'ImageAnnotations\ImageLocation',
        'ImageIfdo',
        'ImageLabels\Basic',
        'ImageLabels\Csv',
        'ImageLabels\ImageLocation',
        'ImageMetadata',
    ];

    private const VIDEO_REPORT_TYPES = [
        'VideoAnnotations\Csv',
        'VideoIfdo',
        'VideoLabels\Csv',
        'VideoMetadata',
    ];

    public function testShow()
    {
        $id = $this->project()->id;
        // Create the volume by calling it.
        $this->volume();

        $this->get("projects/{$id}/reports")->assertStatus(302);

        $this->beUser();
        $this->get("projects/{$id}/reports")->assertStatus(403);

        $this->beGuest();
        $this->get("projects/{$id}/reports")->assertStatus(200);
    }

    public function testShowEmpty()
    {
        $id = $this->project()->id;
        $this->beGuest();
        $this->get("projects/{$id}/reports")->assertStatus(404);
    }

    public function testShowImageReportTypes()
    {
        $id = $this->project()->id;
        $this->volume(['media_type' => MediaType::IMAGE]);
        $this->beGuest();

        $response = $this->get("projects/{$id}/reports")
            ->assertStatus(200);

        $this->assertReportTypes($response, self::IMAGE_REPORT_TYPES);
    }

    public function testShowVideoReportTypes()
    {
        $id = $this->project()->id;
        $videoVolume = VolumeTest::create(['media_type' => MediaType::VIDEO]);
        $this->project()->volumes()->attach($videoVolume);
        $this->beGuest();

        $response = $this->get("projects/{$id}/reports")
            ->assertStatus(200);

        $this->assertReportTypes($response, self::VIDEO_REPORT_TYPES);
    }

    public function testShowImageAndVideoReportTypes()
    {
        $id = $this->project()->id;
        $this->volume(['media_type' => MediaType::IMAGE]);
        $videoVolume = VolumeTest::create(['media_type' => MediaType::VIDEO]);
        $this->project()->volumes()->attach($videoVolume);
        $this->beGuest();

        $response = $this->get("projects/{$id}/reports")
            ->assertStatus(200);

        $this->assertReportTypes(
            $response,
            [...self::IMAGE_REPORT_TYPES, ...self::VIDEO_REPORT_TYPES]
        );
    }

    private function assertReportTypes($response, array $expected)
    {
        $content = $response->getContent();
        preg_match_all('/<option value="([^"]+)"/', $content, $matches);

        $this->assertSame(1, substr_count($content, 'id="report-type"'));
        $this->assertSame($expected, $matches[1]);
    }
}
