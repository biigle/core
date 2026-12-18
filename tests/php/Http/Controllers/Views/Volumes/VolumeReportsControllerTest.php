<?php

namespace Biigle\Tests\Http\Controllers\Views\Volumes;

use ApiTestCase;
use Biigle\Enums\MediaType;

class VolumeReportsControllerTest extends ApiTestCase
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
        $id = $this->volume()->id;

        $response = $this->get("volumes/{$id}/reports")
            ->assertStatus(302);

        $this->beUser();
        $response = $this->get("volumes/{$id}/reports")
            ->assertStatus(403);

        $this->beGuest();
        $response = $this->get("volumes/{$id}/reports")
            ->assertStatus(200);
    }

    public function testShowImageReportTypes()
    {
        $id = $this->volume(['media_type' => MediaType::IMAGE])->id;
        $this->beGuest();

        $response = $this->get("volumes/{$id}/reports")
            ->assertStatus(200);

        $this->assertReportTypes($response, self::IMAGE_REPORT_TYPES);
    }

    public function testShowVideoReportTypes()
    {
        $id = $this->volume(['media_type' => MediaType::VIDEO])->id;
        $this->beGuest();

        $response = $this->get("volumes/{$id}/reports")
            ->assertStatus(200);

        $this->assertReportTypes($response, self::VIDEO_REPORT_TYPES);
    }

    private function assertReportTypes($response, array $expected)
    {
        $content = $response->getContent();
        preg_match_all('/<option value="([^"]+)"/', $content, $matches);

        $this->assertSame(1, substr_count($content, 'id="report-type"'));
        $this->assertSame($expected, $matches[1]);
    }
}
