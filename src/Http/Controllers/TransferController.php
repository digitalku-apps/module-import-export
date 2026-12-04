<?php

declare(strict_types=1);

namespace Digitalku\Modules\ImportExport\Http\Controllers;

use Digitalku\Modules\ImportExport\ExportRecord;
use Digitalku\Modules\ImportExport\Import\ImporterRegistry;
use Digitalku\Modules\ImportExport\ImportManager;
use Digitalku\Modules\ImportExport\ImportRecord;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TransferController
{
    public function wizard(string $importer, ImporterRegistry $registry): View
    {
        $definition = $registry->get($importer);
        abort_if($definition === null, 404);
        abort_unless($registry->allows($definition), 403);

        return view('import-export::import', ['importer' => $definition, 'record' => null]);
    }

    public function template(Request $request, string $importer, ImporterRegistry $registry, ImportManager $manager): BinaryFileResponse
    {
        $definition = $registry->get($importer);
        abort_if($definition === null, 404);
        abort_unless($registry->allows($definition), 403);
        $format = $request->query('format') === 'csv' ? 'csv' : 'xlsx';

        return response()->download($manager->template($definition, $format), 'template-'.Str::slug($definition->label()).'.'.$format)->deleteFileAfterSend();
    }

    public function show(int $import, ImporterRegistry $registry): View
    {
        $record = $this->import($import);
        $definition = $registry->get($record->importer);
        abort_if($definition === null, 404);

        return view('import-export::import', ['importer' => $definition, 'record' => $record]);
    }

    public function failed(int $import): StreamedResponse
    {
        $record = $this->import($import);
        abort_if($record->failed_path === null || ! Storage::disk('local')->exists($record->failed_path), 404);

        return Storage::disk('local')->download($record->failed_path, 'gagal-'.Str::slug(pathinfo($record->file_name, PATHINFO_FILENAME)).'.xlsx');
    }

    public function download(int $export): StreamedResponse
    {
        $record = ExportRecord::query()->findOrFail($export);
        abort_unless((int) $record->user_id === (int) auth()->id() || Gate::allows('import-export.imports.view_all'), 403);
        abort_unless($record->isDownloadable() && Storage::disk('local')->exists((string) $record->path), 410);

        return Storage::disk('local')->download((string) $record->path, Str::slug($record->title).'-'.$record->created_at?->format('Ymd-His').'.'.$record->format);
    }

    private function import(int $id): ImportRecord
    {
        $record = ImportRecord::query()->findOrFail($id);
        abort_unless((int) $record->user_id === (int) auth()->id() || Gate::allows('import-export.imports.view_all'), 403);

        return $record;
    }
}
