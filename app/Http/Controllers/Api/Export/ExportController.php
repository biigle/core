<?php

namespace Biigle\Http\Controllers\Api\Export;

use Biigle\Enums\ExportType;
use Biigle\ExportFile;
use Biigle\Http\Controllers\Api\Controller as BaseController;
use Biigle\Http\Requests\StoreExport;
use Biigle\Jobs\GenerateExportJob;

class ExportController extends BaseController
{
    /**
     * Request a new export file.
     *
     * @api {post} export/:type Request an export
     * @apiGroup Sync
     * @apiName StoreExport
     * @apiPermission admin
     * @apiDescription Type is `volumes`, `label-trees`, or `users`. Exactly one of `except` or `only` must be provided. The export file is generated in the background and the user is notified when it is ready.
     *
     * @apiParam {String} type The export type.
     * @apiParam (Optional arguments) {Number[]} except IDs to exclude from the export.
     * @apiParam (Optional arguments) {Number[]} only IDs to include in the export.
     * @apiParam (Optional arguments) {String} description A description of the export file (max. 255 characters).
     *
     * @param StoreExport $request
     * @param string $type
     * @return ExportFile
     */
    public function store(StoreExport $request, string $type)
    {
        $exportType = ExportType::fromRoute($type);
        if (!$exportType || !in_array($exportType->configName(), config('sync.allowed_exports'))) {
            abort(404);
        }

        $export = new ExportFile;
        $export->user()->associate($request->user());
        $export->type = $exportType;
        $export->description = $request->input('description');
        $export->entity_ids = $this->getIds($request, $exportType);
        $export->ready_at = null;
        $export->save();

        GenerateExportJob::dispatch($export)
            ->onQueue(config('sync.generate_export_queue'));

        $export->unsetRelation('user');

        return $export;
    }

    protected function getIds(StoreExport $request, ExportType $type): array
    {
        $query = $type->query();

        if ($request->filled('except')) {
            $query = $query->whereNotIn('id', $request->input('except'));
        } elseif ($request->filled('only')) {
            $query = $query->whereIn('id', $request->input('only'));
        }

        return $query->pluck('id')->toArray();
    }
}
