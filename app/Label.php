<?php

namespace Biigle;

use Biigle\Observers\LabelObserver;
use Biigle\Traits\ChunksInserts;
use DB;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Annotations on an image can have multiple labels. A label is e.g. the
 * type of the object visible in the region of the annotation. So if
 * you put a circle annotation around a rock, you would label the annotation
 * with `rock`.
 *
 * Labels can be ordered in a tree-like structure.
 *
 * @property int $id
 * @property string $uuid
 */
#[Hidden(['uuid'])]
#[ObservedBy(LabelObserver::class)]
#[WithoutTimestamps]
class Label extends Model
{
    use HasFactory, ChunksInserts;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'parent_id' => 'int',
            'label_tree_id' => 'int',
            'label_source_id' => 'int',
        ];
    }

    /**
     * Scope a query to used labels.
     *
     * @param \Illuminate\Database\Query\Builder $query
     *
     * @return \Illuminate\Database\Query\Builder
     */
    public function scopeUsed($query)
    {
        return $query->where(fn ($query) => $query
            ->whereExists(fn ($query) => $query->select(DB::raw(1))
                ->from('image_annotation_labels')
                ->whereRaw('labels.id = image_annotation_labels.label_id'))
            ->orWhereExists(fn ($query) => $query->select(DB::raw(1))
                ->from('image_labels')
                ->whereRaw('labels.id = image_labels.label_id'))
            ->orWhereExists(fn ($query) => $query->select(DB::raw(1))
                ->from('video_annotation_labels')
                ->whereRaw('labels.id = video_annotation_labels.label_id'))
            ->orWhereExists(fn ($query) => $query->select(DB::raw(1))
                ->from('video_labels')
                ->whereRaw('labels.id = video_labels.label_id')));
    }

    /**
     * The parent label if the labels are ordered in a tree-like structure.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<Label, $this>
     */
    public function parent()
    {
        return $this->belongsTo(self::class);
    }

    /**
     * The label tree this label belongs to.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<LabelTree, $this>
     */
    public function tree()
    {
        return $this->belongsTo(LabelTree::class, 'label_tree_id');
    }

    /**
     * The child labels of this label if they are ordered in a tree-like
     * structue.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<Label, $this>
     */
    public function children()
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * Remove the optional '#' from a hexadecimal color.
     */
    public function setColorAttribute(?string $value)
    {
        if (is_string($value) && $value[0] === '#') {
            $value = substr($value, 1);
        }

        $this->attributes['color'] = $value;
    }

    /**
     * Determines if the label is used anywhere (e.g. attached to an annotation).
     *
     * @return bool
     */
    public function isUsed()
    {
        return static::used()->where('id', $this->id)->exists();
    }

    /**
     * Determines if the label can be deleted.
     *
     * A label can be deleted if it doesn't have any child labels and if it is not used
     * anywhere (e.g. attached to an annotation).
     *
     * @return bool
     */
    public function canBeDeleted()
    {
        return !self::where('parent_id', $this->id)->exists() && !$this->isUsed();
    }
}
