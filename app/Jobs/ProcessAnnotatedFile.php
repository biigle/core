<?php

namespace Biigle\Jobs;

use Biigle\Annotation;
use Biigle\Contracts\Annotation as AnnotationContract;
use Biigle\Enums\Shape;
use Biigle\Exceptions\ProcessAnnotatedFileException;
use Biigle\FileCache\Exceptions\FileLockedException;
use Biigle\VideoAnnotation;
use Biigle\VolumeFile;
use Exception;
use FileCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Jcupitt\Vips\Exception as VipsException;
use Jcupitt\Vips\Image;
use Pgvector\Laravel\Vector;
use Str;
use SVG\Nodes\Shapes\SVGCircle;
use SVG\Nodes\Shapes\SVGEllipse;
use SVG\Nodes\Shapes\SVGPolygon;
use SVG\Nodes\Shapes\SVGPolyline;
use SVG\Nodes\Shapes\SVGRect;
use SVG\Nodes\Structures\SVGGroup;
use SVG\Nodes\SVGNodeContainer;
use SVG\SVG;

/**
 * @template TAnnotation of Annotation
 */
#[DeleteWhenMissingModels]
abstract class ProcessAnnotatedFile extends GenerateFeatureVectors
{
    use SerializesModels, InteractsWithQueue;

    /**
     * Number of annotations whose feature vectors are written to the database with a
     * single query.
     *
     * Computed feature vectors of an unwritten batch are lost if the job fails. Also,
     * the annotations of a batch are locked while it is written, and a label that is
     * attached between loading the labels and the commit may get no feature vector.
     * Generating a feature vector is much slower than writing it, so a small batch
     * keeps most of the performance benefit while reducing these issues.
     *
     * @var int
     */
    const FEATURE_VECTOR_BATCH_SIZE = 100;

    /**
     * The maximum number of times the job may be redispatched.
     *
     * A job is redispatched when another job is currently downloading the same file.
     * Usually a job should redispatch until the download is finished but sometimes
     * things go wrong and jobs are redispatched indefinitely. This is a failsafe for
     * such a scenario.
     *
     * The value is 200 because it slightly exceds the default 7200 s timeout of jobs (considering the 60 s redispatch delay).
     *
     * @var int
     */
    public $maxRedispatchTries = 150;

    /**
     * The number of times the job may be attempted.
     *
     * @var int
     */
    public $tries = 3;

    /**
     * Create a new job instance.
     *
     * @param VolumeFile $file The file to process.
     * @param array $only If filled with annotation IDs belonging to the
     * file, only the annotations will be processed.
     * @param bool|boolean $skipPatches Disable generation of annotation patches.
     * @param bool|boolean $skipFeatureVectors Disable generation of annotation
     * feature vectors.
     * @param bool|boolean $skipSvgs Disable generation of annotation SVGs.
     * @param ?string $targetDisk The storage disk to store annotation patches to (
     * default is the configured `largo.patch_storage_disk`).
     * @param int $redispatchTries Counter to track the number of attempted redispatches.
     */
    public function __construct(
        public VolumeFile $file,
        public array $only = [],
        public bool $skipPatches = false,
        public bool $skipFeatureVectors = false,
        public bool $skipSvgs = false,
        public ?string $targetDisk = null,
        public int $redispatchTries = 0,
    ) {
        $this->targetDisk = $targetDisk ?: config('largo.patch_storage_disk');
        $this->onQueue(config($this->getQueueConfigKey()));
    }

    /**
     * Get the config key of the queue that should be used to process this job.
     */
    protected function getQueueConfigKey(): string
    {
        return 'largo.generate_annotation_patch_queue';
    }

    /**
     * Assemble the target path for an annotation patch.
     */
    public static function getTargetPath(AnnotationContract $annotation, ?string $format = null): string
    {
        $prefix = fragment_uuid_path($annotation->getFile()->uuid);
        $format = $format ?: config('largo.patch_format');

        return match ($annotation::class) {
            // Add "v-" to make absolutely sure that no collisions (same UUID, same ID)
            // occur because patches are stored on the same disk.
            VideoAnnotation::class => "{$prefix}/v-{$annotation->getId()}.{$format}",
            // This is the old patch storage scheme, so we don't add "i-" for backwards
            // compatibility.
            default => "{$prefix}/{$annotation->getId()}.{$format}",
        };
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        try {
            // Don't load the file if it is not needed.
            if (!$this->skipPatches || !$this->skipFeatureVectors) {
                FileCache::get($this->file, [$this, 'handleFile'], true);
            }

            if (!$this->skipSvgs) {
                $this->createSvgs();
            }
        } catch (FileLockedException $e) {
            $class = get_class($this->file);
            if ($this->redispatchTries < $this->maxRedispatchTries) {
                // Retry this job without increasing the attempts if the file is currently
                // written by another worker. This worker can process other jobs in the
                // meantime.
                // See: https://github.com/laravel/ideas/issues/735
                Log::debug("Redispatching annotated {$class} {$this->file->id}.", ['exception' => $e]);
                $this->redispatch();
            } else {
                throw new ProcessAnnotatedFileException("Giving up redispatching to process annotated {$class} {$this->file->id}.", previous: $e);
            }
        } catch (Exception $e) {
            $class = get_class($this->file);
            if ($this->shouldRetryAfterException($e)) {
                $attempts = $this->attempts();
                Log::debug("Backoff annotated {$class} {$this->file->id} ({$attempts} attempts): {$e->getMessage()}", ['exception' => $e]);
                // Exponential backoff for retry after 10 and then 20 minutes.
                $this->release($attempts * 600);
            } elseif ($this->shouldGiveUpAfterException($e)) {
                Log::warning("Could not process annotated {$class} {$this->file->id}: {$e->getMessage()}", ['exception' => $e]);
            } else {
                throw new ProcessAnnotatedFileException("Could not process annotated {$class} {$this->file->id}.", previous: $e);
            }
        }
    }

    /**
     * Handle a single file.
     *
     * @param VolumeFile $file
     * @param string $path Path to the cached file.
     */
    abstract public function handleFile(VolumeFile $file, $path);

    /**
     * Determine if the job should give up trying because the error will likely not be
     * fixed the next time.
     *
     * @param Exception $e
     */
    protected function shouldGiveUpAfterException(Exception $e): bool
    {
        $message = $e->getMessage();
        $giveUpError = (
            // See: https://curl.haxx.se/libcurl/c/libcurl-errors.html
            // Could not resolve host.
            Str::contains($message, 'cURL error 6:') ||
            // Could not connect to server.
            Str::contains($message, 'cURL error 7:') ||
            // Operation timed out (connection too slow?).
            Str::contains($message, 'cURL error 28:') ||
            // Connection reset by peer.
            Str::contains($message, 'cURL error 56:') ||
            // SSL certificate problem of the remote server.
            Str::contains($message, 'cURL error 60:') ||
            // Maybe the file does not exist any more and the server responds with a 404.
            Str::of($message)->isMatch('/MIME type \'(.+)\' not allowed/') ||
            // This can happen if a user disk was deleted.
            Str::of($message)->isMatch('/Disk \[disk-[0-9]+\] does not have a configured driver\./') ||
            // File not found.
            Str::contains($message, 'Unable to read file from location:')
        );

        return $giveUpError;
    }

    /**
     * Determine if this job should retry instead of fail after an exception
     *
     * @param Exception $e
     */
    protected function shouldRetryAfterException(Exception $e): bool
    {
        $message = $e->getMessage();
        $knownError = (
            // The remote source might be available again after a while.
            Str::contains($message, 'The source resource could not be established') ||
            // This error presumably occurs due to worker concurrency.
            Str::contains($message, 'Impossible to create the root directory')
        );

        if ($knownError) {
            return $this->attempts() < ($this->tries * 2);
        }

        return $this->attempts() < $this->tries;
    }

    /**
     * Generate and upload annotation SVGs for the file.
     */
    public function createSvgs(): void
    {
        $this->getAnnotationQuery()
            // No SVGs should be generated for whole frame annotations.
            ->where('shape', '!=', Shape::WHOLE_FRAME)
            ->eachById(fn ($a) => $this->createSvg($a));
    }

    /**
     * Generate and upload an SVG for the annotation.
     */
    protected function createSvg(Annotation $annotation): void
    {
        $thumbWidth = config('thumbnails.width') * 2;
        $thumbHeight = config('thumbnails.height') * 2;
        $padding = config('largo.patch_padding');
        $pointPadding = config('largo.point_padding');

        $svg = new SVG($thumbWidth, $thumbHeight);
        $doc = $svg->getDocument();

        $points = $annotation->getPoints();
        if (is_array($points[0])) {
            $points = $points[0];
        }
        $shape = $annotation->getShape();

        $box = $this->getAnnotationBoundingBox($points, $shape, $pointPadding, $padding);
        $box = $this->ensureBoxAspectRatio($box, $thumbWidth, $thumbHeight);
        $box = $this->makeBoxContained($box, $this->file->width, $this->file->height);

        // Set viewbox to show svgAnnotation
        $doc->setAttribute('viewBox', implode(' ', $box));

        $svgAnnotation = $this->getSVGAnnotation($points, $shape);
        $doc->addChild($svgAnnotation);

        $path = self::getTargetPath($annotation, format: 'svg');

        Storage::disk($this->targetDisk)->put($path, $svg);
    }

    /**
     * Get the annotation patch as buffer.
     *
     * @param Image $image
     * @param array $points
     * @param Shape $shape
     *
     * @return string
     */
    protected function getAnnotationPatch($image, $points, $shape)
    {
        $thumbWidth = config('thumbnails.width') * 2;
        $thumbHeight = config('thumbnails.height') * 2;

        if ($shape === Shape::WHOLE_FRAME) {
            $image = $image->resize(floatval($thumbWidth) / $image->width);
        } else {
            $padding = config('largo.patch_padding');
            $pointPadding = config('largo.point_padding');

            $box = $this->getAnnotationBoundingBox($points, $shape, $pointPadding, $padding);
            $box = $this->ensureBoxAspectRatio($box, $thumbWidth, $thumbHeight);
            $box = $this->makeBoxContained($box, $image->width, $image->height);

            $image = $image->crop(...$box)->resize(floatval($thumbWidth) / $box[2]);
        }

        return $image->writeToBuffer('.'.config('largo.patch_format'), [
            'Q' => 85,
            'strip' => true,
        ]);
    }

    /**
     * Generates feature vectors for the specified annotations belonging to the file of
     * this job. This method either creates new feature vector models or updates the
     * existing ones for the annotations.
     *
     * @param Collection $annotations
     * @param array|string $filePath If a string, a file path to the local image to use for feature vector generation. If an array, a map of annotation IDs to a local image file path.
     */
    protected function generateFeatureVectors(
        Collection $annotations,
        array|string $filePath,
    ): void {
        $boxes = $this->generateAnnotationBoxes($this->file, $annotations);

        if (empty($boxes)) {
            return;
        }

        $input = [];

        if (is_array($filePath)) {
            foreach ($boxes as $id => $box) {
                // This can happen for individual video frames that could not be
                // extracted.
                if (!array_key_exists($id, $filePath)) {
                    continue;
                }

                $path = $filePath[$id];
                if (array_key_exists($path, $input)) {
                    $input[$path][$id] = $box;
                } else {
                    $input[$path] = [$id => $box];
                }
            }
        } else {
            $input = [$filePath => $boxes];
        }

        // The "continue" above could result in an empty array.
        if (empty($input)) {
            return;
        }


        $generator = function () use ($input) {
            // May be multiple file paths for individual video frames if a video is
            // processed.
            foreach ($input as $singleFilePath => $fileBoxes) {
                $options = [];
                // Optimize for extracting only a single patch.
                if (count($fileBoxes) === 1) {
                    $options['access'] = 'sequential';
                }

                $image = $this->getVipsImageForPyworker($singleFilePath, $options);

                foreach ($fileBoxes as $id => $box) {
                    try {
                        $buffer = $this->getCropBufferForPyworker($image, $box);
                    } catch (VipsException $e) {
                        // Sometimes Vips can't write the crop because the image is
                        // corrupt. This annotation will be skipped.
                        continue;
                    }

                    /*
                     * Feature vectors are generated with a separate worker service that
                     * runs a continuous Python process. It accepts an image patch and
                     * returns the DINO feature vector. This is significantly faster than
                     * calling a Python script in this job because calling Python has an
                     * overhead and also newly loading the DINO model each time is very
                     * slow. The separate Python worker is 20-30x faster than calling
                     * the Python script here.
                     */
                    $featureVector = $this->sendPyworkerRequest($buffer);
                    yield [$id, $featureVector];
                }
            }
        };

        $this->updateOrCreateFeatureVectors($generator());
    }

    /**
     * Create the feature vectors based on the Python script output.
     */
    protected function updateOrCreateFeatureVectors(\Generator $output): void
    {
        // Write the feature vectors in batches with a single query each instead of a
        // query for each feature vector.
        $vectors = [];
        foreach ($output as $row) {
            // Same conversion as the Vector cast of the model, which is not applied
            // by upsert().
            $vectors[$row[0]] = (string) new Vector($row[1]);

            if (count($vectors) >= static::FEATURE_VECTOR_BATCH_SIZE) {
                $this->upsertFeatureVectors($vectors);
                $vectors = [];
            }
        }

        $this->upsertFeatureVectors($vectors);
    }

    /**
     * Insert or update feature vectors.
     *
     * @param array<int, string> $vectors Map of annotation IDs to feature vectors.
     */
    protected function upsertFeatureVectors(array $vectors): void
    {
        if (empty($vectors)) {
            return;
        }

        // The transactions become savepoints if this runs inside another transaction,
        // which are rolled back on error so the outer transaction is not aborted.
        try {
            DB::transaction(fn () => $this->doUpsertFeatureVectors($vectors));
        } catch (QueryException $e) {
            // SQLSTATE 23503 is a foreign key violation. An annotation label was
            // deleted between loading the labels and the upsert. A single violation
            // fails the whole batch so retry each annotation individually to only skip
            // the affected ones.
            if ($e->getCode() !== '23503') {
                throw $e;
            }

            foreach ($vectors as $annotationId => $vector) {
                try {
                    DB::transaction(fn () => $this->doUpsertFeatureVectors([$annotationId => $vector]));
                } catch (QueryException $e) {
                    if ($e->getCode() !== '23503') {
                        throw $e;
                    }
                }
            }
        }
    }

    /**
     * Perform the upsert query for a batch of feature vectors.
     *
     * This must run in a transaction so the annotation locks are held during the upsert.
     *
     * @param array<int, string> $vectors Map of annotation IDs to feature vectors.
     */
    protected function doUpsertFeatureVectors(array $vectors): void
    {
        // Wait for concurrent ApplyLargoSession jobs before the upsert. The FK checks
        // of the upsert could otherwise lock an annotation and then wait for a label
        // that was deleted by the other job, while the other job waits to delete the
        // annotation (deadlock). The annotations must be locked in ascending ID order,
        // same as in ApplyLargoSession.
        //
        // The labels are loaded by a separate query after the locks were acquired, so
        // they include the changes of the other job.
        $annotations = $this->getBaseAnnotationQuery()
            ->select('id')
            ->whereIn('id', array_keys($vectors))
            ->orderBy('id')
            ->sharedLock()
            ->with('labels.label')
            ->get();

        $rows = [];
        foreach ($annotations as $annotation) {
            // Use a consistent order because concurrent jobs for the same file could
            // otherwise deadlock on the feature vector rows.
            foreach ($annotation->labels->sortBy('id') as $al) {
                $rows[] = [
                    'id' => $al->id,
                    'annotation_id' => $annotation->id,
                    'label_id' => $al->label_id,
                    'label_tree_id' => $al->label->label_tree_id,
                    'volume_id' => $this->file->volume_id,
                    'vector' => $vectors[$annotation->id],
                ];
            }
        }

        if (empty($rows)) {
            return;
        }

        $this->getFeatureVectorModel()::upsert(
            $rows,
            ['id'],
            ['annotation_id', 'label_id', 'label_tree_id', 'volume_id', 'vector']
        );
    }

    /**
     * Get the class name of the feature vector model of the annotation labels.
     *
     * @return class-string<Model>
     */
    abstract protected function getFeatureVectorModel(): string;

    /**
     * Get the query builder for all annotations of the file of this job.
     *
     * @return Builder<TAnnotation>
     */
    abstract protected function getBaseAnnotationQuery(): Builder;

    /**
     * Get the query builder for the annotations of the file that should be processed.
     *
     * @return Builder<TAnnotation>
     */
    protected function getAnnotationQuery(): Builder
    {
        return $this->getBaseAnnotationQuery()
            ->when(!empty($this->only), fn ($q) => $q->whereIn('id', $this->only))
            // The file of all annotations of this job is already known, so set it
            // manually to avoid a query for each annotation (e.g. in getTargetPath()).
            ->afterQuery(function ($annotations) {
                if ($annotations instanceof Collection) {
                    $annotations->each(fn ($a) => $a->setRelation('file', $this->file));
                }

                return $annotations;
            });
    }

    /**
     * Draw annotation as SVG
     *
     * @param array $points one dimensional array filled with coordinates of annotation
     * @param Shape $shape shape of given annotation
     *
     * @return SVGNodeContainer annotation as SVG
     *
     */
    protected function getSVGAnnotation(array $points, Shape $shape): SVGNodeContainer
    {
        $tuples = [];
        if ($shape !== Shape::CIRCLE) {
            for ($i = 0; $i < sizeof($points) - 1; $i = $i + 2) {
                $tuples[] = [$points[$i], $points[$i + 1]];
            }
        }

        $annotation = match ($shape) {
            Shape::POINT => new SVGCircle($points[0], $points[1], 10),
            Shape::CIRCLE => new SVGCircle($points[0], $points[1], $points[2]),
            Shape::POLYGON => new SVGPolygon($tuples),
            Shape::LINE => new SVGPolyline($tuples),
            Shape::RECTANGLE => $this->getRectangleSvgAnnotation($tuples),
            Shape::ELLIPSE => $this->getEllipseSvgAnnotation($tuples),
            default => null,
        };

        if ($shape !== Shape::POINT) {
            $annotation->setAttribute('fill', 'none');
            $annotation->setAttribute('vector-effect', 'non-scaling-stroke');
        }

        if ($annotation instanceof SVGPolyline) {
            $annotation->setAttribute('stroke-linecap', 'round');
        }

        if (!($annotation instanceof SVGCircle)) {
            $annotation->setAttribute('stroke-linejoin', 'round');
        }

        $outline = clone $annotation;

        if ($shape === Shape::POINT) {
            $outline->setAttribute('r', 12);
            $outline->setAttribute('fill', '#fff');
            $annotation->setAttribute('fill', '#666');
        } else {
            $outline->setAttribute('stroke', '#fff');
            $outline->setAttribute('stroke-width', '5px');
            $annotation->setAttribute('stroke', '#666');
            $annotation->setAttribute('stroke-width', '3px');
        }

        $group = new SVGGroup;
        $group->addChild($outline);
        $group->addChild($annotation);

        return $group;
    }

    /**
     * Get an SVG rectangle element.
     */
    protected function getRectangleSvgAnnotation(array $tuples): SVGRect
    {
        $sortedCoords = $this->getOrientedCoordinates($tuples, Shape::RECTANGLE);

        $upperLeft = $sortedCoords['UL'];
        $width = sqrt(pow($sortedCoords['UR'][0] - $upperLeft[0], 2) + pow($sortedCoords['UR'][1] - $upperLeft[1], 2));
        $height = sqrt(pow($upperLeft[0] - $sortedCoords['LL'][0], 2) + pow($upperLeft[1] - $sortedCoords['LL'][1], 2));
        $rect = new SVGRect($upperLeft[0], $upperLeft[1], $width, $height);

        // Add rotation
        $vecLR = [$sortedCoords['UR'][0] - $upperLeft[0], $sortedCoords['UR'][1] - $upperLeft[1]];
        $u = [$width, 0];
        $cos = $this->computeRotationAngle($vecLR, $u);
        $rect->setAttribute('transform', 'rotate(' . $cos . ',' . $upperLeft[0] . ',' . $upperLeft[1] . ')');

        return $rect;
    }

    /**
     * Get an SVG ellipse element.
     */
    protected function getEllipseSvgAnnotation(array $tuples): SVGEllipse
    {
        $sortedCoords = $this->getOrientedCoordinates($tuples, Shape::ELLIPSE);

        $vecLR = [$sortedCoords['R'][0] - $sortedCoords['L'][0], $sortedCoords['R'][1] - $sortedCoords['L'][1]];
        $vecUD = [$sortedCoords['D'][0] - $sortedCoords['U'][0], $sortedCoords['D'][1] - $sortedCoords['U'][1]];
        $radiusX = sqrt(pow($vecLR[0], 2) + pow($vecLR[1], 2)) / 2.0;
        $radiusY = sqrt(pow($vecUD[0], 2) + pow($vecUD[1], 2)) / 2.0;
        $center = [0.5 * $vecLR[0] + $sortedCoords['L'][0], 0.5 * $vecLR[1] + $sortedCoords['L'][1]];
        $elps = new SVGEllipse($center[0], $center[1], $radiusX, $radiusY);

        // Add rotation
        $v = [$sortedCoords['R'][0] - $sortedCoords['L'][0], $sortedCoords['R'][1] - $sortedCoords['L'][1]];
        $u = [$center[0], 0];
        $cos = $this->computeRotationAngle($v, $u);

        $elps->setAttribute('transform', 'rotate(' . $cos . ',' . $center[0] . ',' . $center[1] . ')');

        return $elps;
    }

    /**
     * Computes angle between two vectors
     *
     * @param array $v first vector
     * @param array $u second vector
     * @return float rotation angle in degree
     * **/
    protected function computeRotationAngle(array $v, array $u): float
    {
        // If (upper) left and (upper) right coordinate have equal y coordinate, then there is no rotation
        if (intval($v[1]) === 0) {
            return 0;
        }

        // Compute angle
        $scalarProd = 0;
        $vNorm = 0;
        $uNorm = 0;
        for ($i = 0; $i < count($v); $i++) {
            $scalarProd += $v[$i] * $u[$i];
            $vNorm += pow($v[$i], 2);
            $uNorm += pow($u[$i], 2);
        }
        $deg = rad2deg(acos($scalarProd / (sqrt($vNorm) * sqrt($uNorm))));

        // Use opposite angle, if rotation is needed in counter clock wise direction
        return $v[1] > 0 ? $deg : 360 - $deg;
    }

    /**
     * Determines position of coordinate
     *
     * @param array $tuples coordinates array
     * @param Shape $shape shapeId of given annotation
     *
     * @return array with coordinates assigned to their position on the plane
     *
     */
    protected function getOrientedCoordinates(array $tuples, Shape $shape): array
    {
        $assigned = [];

        // Sort x values in ascending order
        usort($tuples, fn ($a, $b) => $a[0] <=> $b[0]);

        // Note: y-axis is inverted
        if ($shape === Shape::RECTANGLE) {
            $assigned['LL'] = $tuples[0][1] > $tuples[1][1] ? $tuples[0] : $tuples[1];
            $assigned['UL'] = $tuples[0][1] < $tuples[1][1] ? $tuples[0] : $tuples[1];
            $assigned['LR'] = $tuples[2][1] > $tuples[3][1] ? $tuples[2] : $tuples[3];
            $assigned['UR'] = $tuples[2][1] < $tuples[3][1] ? $tuples[2] : $tuples[3];
        } elseif ($shape === Shape::ELLIPSE) {
            $assigned['L'] = $tuples[0];
            $assigned['R'] = end($tuples);
            $assigned['U'] = $tuples[1][1] < $tuples[2][1] ? $tuples[1] : $tuples[2];
            $assigned['D'] = $tuples[1][1] > $tuples[2][1] ? $tuples[1] : $tuples[2];
        }

        return $assigned;
    }

    /**
     * Dispatch a copy of this job with a delay.
     */
    protected function redispatch(): void
    {
        static::dispatch(
            $this->file,
            $this->only,
            $this->skipPatches,
            $this->skipFeatureVectors,
            $this->skipSvgs,
            $this->targetDisk,
            $this->redispatchTries + 1
        )->onConnection($this->connection)->onQueue($this->queue)->delay(60);
    }

    /**
     * Get the vips image instance for submission to the Python worker for feature
     * vectors.
     */
    protected function getVipsImageForPyworker(string $path, array $options = [])
    {
        // Make sure the image is in RGB format before sending it to the pyworker.
        $image = Image::newFromFile($path, $options)->colourspace('srgb');
        if ($image->hasAlpha()) {
            $image = $image->flatten();
        }

        return $image;
    }
}
