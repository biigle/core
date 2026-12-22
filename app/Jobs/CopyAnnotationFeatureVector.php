<?php

namespace Biigle\Jobs;

use Biigle\AnnotationLabel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

#[DeleteWhenMissingModels]
abstract class CopyAnnotationFeatureVector extends Job
{
    use SerializesModels, InteractsWithQueue;

    /**
     * Copy the feature vector of the annotation associated with the annotation label
     * to create a new feature vector for the annotation label.
     */
    public function __construct(public AnnotationLabel $annotationLabel)
    {
        //
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        try {
            DB::transaction(function () {
                // Wait for concurrent ApplyLargoSession jobs before the insert. The FK
                // checks of the insert could otherwise lock the annotation and then wait
                // for the label that was deleted by the other job, while the other job
                // waits to delete the annotation (deadlock).
                $this->annotationLabel->annotation()->sharedLock()->pluck('id');
                $this->copyFeatureVector();
            });
        } catch (QueryException $e) {
            // SQLSTATE 23503 is a foreign key violation. The annotation label was
            // deleted before the insert. The annotation itself is locked.
            if ($e->getCode() !== '23503') {
                throw $e;
            }
        }
    }

    /**
     * Copy the feature vector without locking the annotation.
     *
     * Use this instead of handle() if the current transaction already holds a lock on
     * the annotation. This avoids a savepoint for each annotation label.
     */
    public function copyFeatureVector(): void
    {
        $vector = $this->getFeatureVectorQuery()->first();

        if (is_null($vector)) {
            return;
        }

        $this->updateOrCreateFeatureVector([
            'id' => $this->annotationLabel->id,
            'annotation_id' => $this->annotationLabel->annotation_id,
            'label_id' => $this->annotationLabel->label_id,
            'label_tree_id' => $this->annotationLabel->label->label_tree_id,
            'volume_id' => $vector->volume_id,
            'vector' => $vector->vector,
        ]);
    }

    /**
     * Get a query for the feature vectors associated with the annotation of this job.
     *
     * @return Builder<\Biigle\ImageAnnotationLabelFeatureVector>|Builder<\Biigle\VideoAnnotationLabelFeatureVector>
     */
    abstract protected function getFeatureVectorQuery(): Builder;

    /**
     * Create a new feature vector model for the annotation of this job.
     */
    abstract protected function updateOrCreateFeatureVector(array $attributes): void;
}
