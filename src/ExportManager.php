<?php

declare(strict_types=1);

namespace Digitalku\Modules\ImportExport;

use Digitalku\Core\Audit\Audit;
use Digitalku\Core\UI\Table\ExportSource;
use Digitalku\Modules\ImportExport\Files\Pdf;
use Digitalku\Modules\ImportExport\Files\Spreadsheet;
use Digitalku\Modules\ImportExport\Jobs\RunExport;
use Digitalku\Modules\ImportExport\Notifications\ExportReady;
use Generator;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Table exports (registered as core's TableExporter handler): small ones are
 * downloaded straight away, big ones run in the queue and the user gets a
 * notification with a download link (spec 09 §10).
 */
class ExportManager
{
    public const FORMATS = ['xlsx', 'csv', 'pdf'];

    public function __construct(
        private readonly Spreadsheet $spreadsheet,
        private readonly Pdf $pdf,
    ) {}

    /** Handler for core's TableExporter: a download response, or null after queueing. */
    public function handle(ExportSource $source, string $format): ?BinaryFileResponse
    {
        $count = $source->query()->count();

        if ($format === 'pdf' && $count > (int) config('dk-import-export.pdf_max_rows', 2000)) {
            $this->toast(__('import-export::import-export.export.pdf_too_big', ['max' => config('dk-import-export.pdf_max_rows')]), 'warning');

            return null;
        }

        if ($count > (int) config('dk-import-export.queue_threshold', 2000)) {
            $record = ExportRecord::query()->create([
                'user_id' => Auth::id(), 'table' => $source->table, 'title' => $source->title,
                'format' => $format, 'state' => $source->state, 'status' => 'queued', 'rows' => $count,
            ]);
            RunExport::dispatch($record->id);
            $this->toast(__('import-export::import-export.export.queued'), 'info');

            return null;
        }

        $path = $this->tempPath($format);
        $rows = $this->write($source, $format, $path);
        Audit::record('export.downloaded', log: 'import-export', properties: ['table' => $source->table, 'format' => $format, 'rows' => $rows, 'state' => $source->state]);

        return response()->download($path, $this->fileName($source->title, $format))->deleteFileAfterSend();
    }

    /** Run a queued export as the user who asked for it. */
    public function run(ExportRecord $record): void
    {
        $record->update(['status' => 'running']);
        $user = $record->user;

        try {
            if (! $user instanceof Authenticatable) {
                throw new \RuntimeException('The user who asked for this export no longer exists.');
            }
            Auth::setUser($user);
            $source = ExportSource::restore($record->table, (array) $record->state);

            $relative = 'dk-exports/'.$record->id.'-'.Str::random(16).'.'.$record->format;
            $path = Storage::disk('local')->path($relative);
            File::ensureDirectoryExists(dirname($path));
            $rows = $this->write($source, $record->format, $path);

            $record->update([
                'status' => 'done', 'rows' => $rows, 'path' => $relative, 'error' => null,
                'finished_at' => now(), 'expires_at' => now()->addHours((int) config('dk-import-export.download_hours', 24)),
            ]);
            Audit::record('export.created', log: 'import-export', subject: $record, causer: $user, properties: ['table' => $record->table, 'format' => $record->format, 'rows' => $rows]);
            if (method_exists($user, 'notify')) {
                $user->notify(new ExportReady($record->id, $record->title, $record->format, $rows, $this->downloadUrl($record)));
            }
        } catch (Throwable $e) {
            report($e);
            $record->update(['status' => 'failed', 'error' => mb_strimwidth($e->getMessage(), 0, 1000, '…'), 'finished_at' => now()]);
        }
    }

    public function downloadUrl(ExportRecord $record): string
    {
        return URL::temporarySignedRoute('dk.import-export.admin.exports.download', $record->expires_at ?? now()->addHours(24), ['export' => $record->id]);
    }

    /** @return int rows written */
    public function write(ExportSource $source, string $format, string $path): int
    {
        if ($format === 'pdf') {
            $rows = iterator_to_array($this->rows($source), false);
            $this->pdf->write($path, $source->title, $source->headings(), $rows);

            return count($rows);
        }

        return $this->spreadsheet->write($path, $format, [[
            'name' => $source->title,
            'headings' => $source->headings(),
            'rows' => $this->rows($source),
        ]]);
    }

    /** @return Generator<int, list<string|int|float|null>> */
    private function rows(ExportSource $source): Generator
    {
        foreach ($source->query()->lazy(500) as $record) {
            yield $source->row($record);
        }
    }

    public function fileName(string $title, string $format): string
    {
        return (Str::slug($title) ?: 'export').'-'.now()->format('Ymd-His').'.'.$format;
    }

    private function tempPath(string $format): string
    {
        $dir = storage_path('framework/dk-export');
        File::ensureDirectoryExists($dir);

        return $dir.'/'.Str::random(24).'.'.$format;
    }

    /** Removes expired export files. @return int files removed */
    public function prune(): int
    {
        $count = 0;
        ExportRecord::query()->whereNotNull('path')->where('expires_at', '<', now())->each(function (ExportRecord $record) use (&$count) {
            Storage::disk('local')->delete((string) $record->path);
            $record->update(['path' => null]);
            $count++;
        });
        ExportRecord::query()->where('created_at', '<', now()->subDays((int) config('dk-import-export.keep_days', 7)))->delete();
        foreach (File::glob(storage_path('framework/dk-export/*')) as $file) {
            if (filemtime($file) < time() - 3600) {
                File::delete($file);
            }
        }

        return $count;
    }

    private function toast(string $message, string $type): void
    {
        if (app()->bound('livewire') && ($component = app('livewire')->current()) !== null) {
            $component->dispatch('dk-toast', message: $message, type: $type);
        }
    }
}
