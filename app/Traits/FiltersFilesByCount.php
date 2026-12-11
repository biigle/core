<?php

namespace Biigle\Traits;

use Biigle\Volume;
use DB;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Optionally restricts the files returned by a volume file filter by the number of
 * matching items (e.g. annotations) per file.
 */
trait FiltersFilesByCount
{
    /**
     * Validate the optional count restriction of the request.
     *
     * @param Request $request
     *
     * @return array|null Array of the operator and the count or null if no restriction was requested.
     */
    protected function validateCountRestriction(Request $request): ?array
    {
        // No file has less than 0 matching items, so "less than" requires a count of 1 or more.
        $minCount = $request->input('operator') === 'lt' ? 1 : 0;

        $request->validate([
            'operator' => 'required_with:count|in:lt,eq,gt',
            'count' => "required_with:operator|integer|min:{$minCount}",
        ]);

        if (!$request->filled('operator')) {
            return null;
        }

        return [$request->input('operator'), (int) $request->input('count')];
    }

    /**
     * Get the IDs of the files that match the count restriction.
     *
     * @param Builder|EloquentBuilder|Relation $query Query that returns one row per matching item, joined with the files table.
     * @param Volume $volume Volume of the files.
     * @param string $fileKey Qualified column name of the file ID in the query.
     * @param string $countKey Qualified column name of the counted item ID in the query.
     * @param array|null $restriction Operator and count as returned by validateCountRestriction().
     *
     * @return Collection
     */
    protected function pluckFileIdsByCount($query, Volume $volume, string $fileKey, string $countKey, ?array $restriction): Collection
    {
        if (is_null($restriction)) {
            return $query->select($fileKey)->distinct()->pluck($fileKey);
        }

        [$operator, $count] = $restriction;

        if ($operator === 'gt') {
            return $this->havingCount($query, $fileKey, $countKey, '>', $count)
                ->pluck($fileKey);
        }

        if ($operator === 'eq' && $count > 0) {
            return $this->havingCount($query, $fileKey, $countKey, '=', $count)
                ->pluck($fileKey);
        }

        // The remaining cases ("less than n" and "equals 0") must include files without
        // any matching item. These are all files of the volume except the ones with at
        // least n (or 1) matching items.
        $threshold = $operator === 'lt' ? $count : 1;
        $excluded = $this->havingCount($query, $fileKey, $countKey, '>=', $threshold);
        $filesKey = $volume->files()->getRelated()->getQualifiedKeyName();

        return $volume->files()->whereNotIn($filesKey, $excluded)->pluck($filesKey);
    }

    /**
     * Restrict the query to files having a number of matching items that satisfies the
     * comparison.
     *
     * @param Builder|EloquentBuilder|Relation $query
     * @param string $fileKey
     * @param string $countKey
     * @param string $sign Comparison operator.
     * @param int $count
     *
     * @return Builder|EloquentBuilder|Relation
     */
    protected function havingCount($query, string $fileKey, string $countKey, string $sign, int $count)
    {
        $countKey = DB::getQueryGrammar()->wrap($countKey);

        return $query->select($fileKey)
            ->groupBy($fileKey)
            ->havingRaw("COUNT(DISTINCT {$countKey}) {$sign} ?", [$count]);
    }
}
