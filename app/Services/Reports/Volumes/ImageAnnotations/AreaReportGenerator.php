<?php

namespace Biigle\Services\Reports\Volumes\ImageAnnotations;

use Biigle\Enums\Shape;
use Biigle\Image;
use Biigle\LabelTree;
use Biigle\Modules\Laserpoints\Image as LImage;
use Biigle\Services\Reports\CsvFile;
use Biigle\User;
use DB;
use StdClass;

class AreaReportGenerator extends AnnotationReportGenerator
{
    /**
     * Name of the report for use in text.
     *
     * @var string
     */
    public $name = 'image annotation area report';

    /**
     * Name of the report for use as (part of) a filename.
     *
     * @var string
     */
    public $filename = 'image_annotation_area_report';

    /**
     * File extension of the report file.
     *
     * @var string
     */
    public $extension = 'xlsx';

    /**
     * All images that contain annotations which are included in this report.
     *
     * @var \Illuminate\Database\Eloquent\Collection<int, Image>
     */
    protected $images;

    /**
     * Cached areas of the images in px² and m², indexed by image ID.
     *
     * @var array
     */
    protected $imageAreas = [];

    /**
     * Generate the report.
     *
     * @param string $path Path to the report file that should be generated
     */
    public function generateReport($path)
    {
        $rows = $this->query()->get();

        $this->images = Image::whereIn('id', $rows->pluck('image_id')->unique())
            ->select('id', 'filename', 'attrs')
            ->get()
            ->keyBy('id');

        if ($this->shouldSeparateLabelTrees() && $rows->isNotEmpty()) {
            $rows = $rows->groupBy('label_tree_id');
            $trees = LabelTree::whereIn('id', $rows->keys())->pluck('name', 'id');

            foreach ($trees as $id => $name) {
                $this->tmpFiles[] = $this->createCsv($rows->get($id), $name);
            }
        } elseif ($this->shouldSeparateUsers() && $rows->isNotEmpty()) {
            $rows = $rows->groupBy('user_id');
            // Annotations of deleted users have a null user_id, which groupBy
            // turns into an empty string key. Don't try to fetch their name.
            $nullKey = '';
            $ids = $rows->keys()->filter(fn ($id) => $id !== $nullKey);
            $users = User::whereIn('id', $ids)
                ->selectRaw("id, concat(firstname, ' ', lastname) as name")
                ->pluck('name', 'id');

            foreach ($users as $id => $name) {
                $this->tmpFiles[] = $this->createCsv($rows->get($id), $name);
            }

            if ($rows->has($nullKey)) {
                $this->tmpFiles[] = $this->createCsv($rows->get($nullKey), '(deleted users)');
            }
        } else {
            $this->tmpFiles[] = $this->createCsv($rows, $this->source->name);
        }

        $this->executeScript('csvs_to_xlsx', $path);
    }

    /**
     * Assemble a new DB query for the volume of this report.
     *
     * @return \Illuminate\Database\Query\Builder
     */
    protected function query()
    {
        $query = $this
            ->initQuery([
                'image_annotations.id as annotation_id',
                'image_annotations.shape',
                'image_annotation_labels.label_id',
                'labels.name as label_name',
                'image_annotations.image_id',
                'image_annotations.points',
            ])
            // We can only compute the area from annotations that have an area.
            ->whereIn('image_annotations.shape', [
                Shape::CIRCLE,
                Shape::RECTANGLE,
                Shape::POLYGON,
                Shape::ELLIPSE,
                Shape::LINE,
            ])
            ->orderBy('image_annotation_labels.id');

        return $query;
    }

    /**
     * Create a CSV file for a single sheet of the spreadsheet of this report.
     *
     * @param \Illuminate\Support\Collection $rows The rows for the CSV
     * @param string $title The title to put in the first row of the CSV
     * @return CsvFile
     */
    protected function createCsv($rows, $title = '')
    {
        $rows = $this->parseRows($rows);
        $csv = CsvFile::makeTmp();
        $csv->put($title);
        $csv->putCsv([
            'annotation_id',
            'shape_id',
            'shape_name',
            'label_ids',
            'label_names',
            'image_id',
            'image_filename',
            'annotation_width_m',
            'annotation_height_m',
            'annotation_area_sqm',
            'annotation_width_px',
            'annotation_height_px',
            'annotation_area_sqpx',
            'image_area_sqm',
            'image_area_sqpx',
        ]);

        foreach ($rows as $row) {
            $csv->putCsv([
                $row->id,
                $row->shape,
                Shape::from($row->shape)->label(),
                implode(', ', $row->label_ids),
                implode(', ', $row->label_names),
                $row->image_id,
                $row->image_filename,
                $row->width_m,
                $row->height_m,
                $row->area_sqm,
                $row->width_px,
                $row->height_px,
                $row->area_sqpx,
                $row->image_area_sqm,
                $row->image_area_sqpx,
            ]);
        }

        $csv->close();

        return $csv;
    }

    /**
     * Creates the array of annotations that is inserted into the CSV file.
     *
     * @param  \Illuminate\Support\Collection $rows
     * @return array
     */
    protected function parseRows($rows)
    {
        $annotations = [];

        foreach ($rows as $row) {
            if (array_key_exists($row->annotation_id, $annotations)) {
                $annotations[$row->annotation_id]->label_ids[] = $row->label_id;
                $annotations[$row->annotation_id]->label_names[] = $row->label_name;
            } else {
                $annotation = new StdClass();
                $annotation->id = $row->annotation_id;
                $annotation->shape = $row->shape;
                $annotation->shape_name = Shape::from($row->shape)->label();
                $annotation->label_ids = [$row->label_id];
                $annotation->label_names = [$row->label_name];
                $annotation->image_id = $row->image_id;
                $annotation->image_filename = $this->images[$row->image_id]->filename;

                // The image area can be used to compute the percentage cover.
                $imageArea = $this->getImageArea($row->image_id);
                $annotation->image_area_sqm = $imageArea['sqm'] ?? '';
                $annotation->image_area_sqpx = $imageArea['sqpx'] ?? '';

                $this->setSize($annotation, $row);

                $annotations[$row->annotation_id] = $annotation;
            }
        }

        return $annotations;
    }

    /**
     * Calculate the pixel/sqm size and dimensions for an annotation.
     *
     * @param StdClass $annotation The annotation object to set the size of.
     * @param StdClass $row        Object containing information on the annotation from
     *                             the DB.
     */
    protected function setSize($annotation, $row)
    {
        $points = json_decode($row->points);

        // If we can't compute the dimensions or area, leave them blank.
        $annotation->width_px = '';
        $annotation->height_px = '';
        $annotation->area_sqpx = '';
        $annotation->width_m = '';
        $annotation->height_m = '';
        $annotation->area_sqm = '';

        switch ($annotation->shape) {
            case Shape::CIRCLE->value:
                // width and height are the diameter
                $annotation->width_px = 2 * $points[2];
                $annotation->height_px = $annotation->width_px;
                $annotation->area_sqpx = pow($points[2], 2) * M_PI;
                break;

            case Shape::RECTANGLE->value:
                // A --- B
                // |     |
                // D --- C

                // Distance between A and B.
                $dim1 = sqrt(pow($points[0] - $points[2], 2) + pow($points[1] - $points[3], 2));
                // Distance between B and C.
                $dim2 = sqrt(pow($points[2] - $points[4], 2) + pow($points[3] - $points[5], 2));

                $annotation->width_px = max($dim1, $dim2);
                $annotation->height_px = min($dim1, $dim2);
                $annotation->area_sqpx = $dim1 * $dim2;
                break;

            case Shape::POLYGON->value:
                // See: http://www.mathopenref.com/coordpolygonarea.html and
                // http://www.mathopenref.com/coordpolygonarea2.html
                // For a description of the polygon area algorithm.
                $min = [INF, INF];
                $max = [-INF, -INF];
                $area = 0;
                $count = count($points);
                // The last vertex is the 'previous' one to the first.
                // -1 to get the last element and -1 to get the x coordinate.
                $j = $count - 2;

                for ($i = 0; $i < $count; $i += 2) {
                    $area += ($points[$j] + $points[$i]) * ($points[$j + 1] - $points[$i + 1]);
                    // $j is the previous vertex to $i
                    $j = $i;

                    // Find the minimal and maximal coordinates, too.
                    $min[0] = min($min[0], $points[$i]);
                    $min[1] = min($min[1], $points[$i + 1]);
                    $max[0] = max($max[0], $points[$i]);
                    $max[1] = max($max[1], $points[$i + 1]);
                }

                $annotation->width_px = $max[0] - $min[0];
                $annotation->height_px = $max[1] - $min[1];
                $annotation->area_sqpx = abs($area / 2);
                break;

            case Shape::ELLIPSE->value:
                // $a and $b are *double* the lengths of the semi-major axis and the
                // semi-minor axis, respectively.
                // See: https://www.math.hmc.edu/funfacts/ffiles/10006.3.shtml
                //
                // The four points A, B, C, D are the alternating end points of the two
                // axes. A and C are always the ends of one axis and B and D the ends of
                // the other. The example below is clockwise but B and D can also be
                // swapped (counterclockwise), depending on how the ellipse was drawn.
                // Either axis can be the major axis.
                //    ___B___
                //   /   |   \
                //  /    b    \
                // |     |     |
                // A--a--•-----C
                // |     |     |
                //  \    |    /
                //   \___D___/

                // Distance between A and C.
                $a = sqrt(pow($points[0] - $points[4], 2) + pow($points[1] - $points[5], 2));
                // Distance between B and D.
                $b = sqrt(pow($points[2] - $points[6], 2) + pow($points[3] - $points[7], 2));

                $annotation->width_px = max($a, $b);
                $annotation->height_px = min($a, $b);
                // Divide by 4 because $a and $b each are double the lengths.
                $annotation->area_sqpx = M_PI * $a * $b / 4;
                break;
            case Shape::LINE->value:
                $totalPoints = count($points);
                $length = 0;

                for ($i = 3; $i < $totalPoints; $i += 2) {
                    $length += sqrt(pow($points[$i - 3] - $points[$i - 1], 2) + pow($points[$i - 2] - $points[$i], 2));
                }

                // A line has no area so we just set the width to the total length.
                $annotation->width_px = $length;
                $annotation->height_px = 0;
                $annotation->area_sqpx = 0;
                break;
            default:
                // We can't compute the area for this shape.
                return;
        }

        // If the area of the image in m² is known, compute the dimensions and area of
        // the annotation in m (m²) as well.
        $imageArea = $this->getImageArea($row->image_id);
        if (!is_null($imageArea['sqm']) && !is_null($imageArea['sqpx'])) {
            // If we assume a pixel is a little square then this is the area of a
            // single pixel.
            $area = $imageArea['sqm'] / $imageArea['sqpx'];
            // And this is the width/height of a single pixel.
            $widthHeight = sqrt($area);

            $annotation->width_m = $widthHeight * $annotation->width_px;
            $annotation->height_m = $widthHeight * $annotation->height_px;
            $annotation->area_sqm = $area * $annotation->area_sqpx;
        }
    }

    /**
     * Get the area of an image in px² and m² (if available).
     *
     * @param int $id Image ID
     *
     * @return array With keys 'sqpx' and 'sqm', which may be null.
     */
    protected function getImageArea($id)
    {
        if (!array_key_exists($id, $this->imageAreas)) {
            $image = $this->images[$id];
            $sqpx = null;
            $sqm = null;

            if ($image->width && $image->height) {
                $sqpx = $image->width * $image->height;
            }

            // The area in m² is known if it was imported with the image metadata or if
            // a laser point detection was performed (this requires the laserpoints
            // module). The metadata takes precedence, as in the annotation tool.
            $area = $image->metadata['area'] ?? null;

            if (!$this->isValidArea($area) && class_exists(LImage::class)) {
                $area = LImage::convert($image)->area;
            }

            if ($this->isValidArea($area)) {
                $sqm = floatval($area);
            }

            $this->imageAreas[$id] = ['sqpx' => $sqpx, 'sqm' => $sqm];
        }

        return $this->imageAreas[$id];
    }

    /**
     * Determine if an image area in m² is valid.
     *
     * @param mixed $area
     *
     * @return bool
     */
    protected function isValidArea($area)
    {
        return is_numeric($area) && $area > 0;
    }
}
