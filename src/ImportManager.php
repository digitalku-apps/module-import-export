<?php

declare(strict_types=1);

namespace Digitalku\Modules\ImportExport;

use Digitalku\Core\Audit\Audit;
use Digitalku\Modules\ImportExport\Files\Spreadsheet;
use Digitalku\Modules\ImportExport\Import\ImportColumn;
use Digitalku\Modules\ImportExport\Import\Importer;
use Digitalku\Modules\ImportExport\Import\ImporterRegistry;
use Digitalku\Modules\ImportExport\Import\ImportFailed;
use Digitalku\Modules\ImportExport\Jobs\RunImport;
use Digitalku\Modules\ImportExport\Notifications\ImportFinished;
use Generator;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Import flow (spec 09 §10): template → upload → column mapping → preview with
 * per-row validation → run (queue for big files) → report + failed-row file.
 */
class ImportManager
{
    public const FORMATS = ['xlsx', 'csv'];

    public function __construct(
        private readonly Spreadsheet $spreadsheet,
        private readonly ImporterRegistry $registry,
    ) {}

    public function importer(ImportRecord $record): Importer
    {
        return $this->registry->get($record->importer) ?? throw new ImportFailed(__('import-export::import-export.import.unknown_importer'));
    }

    // ------------------------------------------------------------- template

    /** Template file: a Data sheet (headers + example row) and an Instructions sheet. */
    public function template(Importer $importer, string $format = 'xlsx'): string
    {
        $t = fn (string $key, array $r = []) => __('import-export::import-export.template.'.$key, $r);
        $columns = $importer->columns();
        $path = storage_path('framework/dk-export/'.Str::random(24).'.'.$format);
        File::ensureDirectoryExists(dirname($path));

        $help = array_map(fn (ImportColumn $c) => [
            $c->getLabel(),
            $c->isRequired() ? $t('yes') : $t('no'),
            $t('types.'.$c->getType()),
            (string) $c->getExample(),
            (string) $c->getHint(),
        ], $columns);
        $notes = [[''], [$t('notes_title')], [$t('note_header')], [$t('note_example')]];
        if ($importer->keyColumn() !== null) {
            $key = collect($columns)->first(fn (ImportColumn $c) => $c->name === $importer->keyColumn());
            $notes[] = [$t('note_key', ['column' => $key?->getLabel() ?? $importer->keyColumn()])];
        }
        foreach ($importer->instructions() as $line) {
            $notes[] = [$line];
        }

        $this->spreadsheet->write($path, $format, [
            [
                'name' => $t('data_sheet'),
                'headings' => array_map(fn (ImportColumn $c) => $c->getLabel(), $columns),
                'rows' => [array_map(fn (ImportColumn $c) => (string) $c->getExample(), $columns)],
                'widths' => array_fill(0, count($columns), 22.0),
            ],
            [
                'name' => $t('help_sheet'),
                'headings' => [$t('column'), $t('required'), $t('format'), $t('example'), $t('hint')],
                'rows' => [...$help, ...$notes],
                'widths' => [24.0, 10.0, 22.0, 24.0, 60.0],
            ],
        ]);

        return $path;
    }

    // --------------------------------------------------------------- upload

    public function store(UploadedFile $file, Importer $importer, ?int $userId): ImportRecord
    {
        $format = strtolower($file->getClientOriginalExtension());
        if (! in_array($format, self::FORMATS, true)) {
            throw new ImportFailed(__('import-export::import-export.import.bad_format'));
        }
        $relative = (string) Storage::disk('local')->putFileAs('dk-imports', $file, Str::uuid().'.'.$format);
        $path = Storage::disk('local')->path($relative);

        try {
            $read = $this->spreadsheet->read($path, $format);
            $headers = $read['headers'];
            $total = 0;
            foreach ($read['rows'] as $values) {
                if ($this->isEmpty($values)) {
                    continue;
                }
                if (++$total > (int) config('dk-import-export.max_rows', 50000)) {
                    throw new ImportFailed(__('import-export::import-export.import.too_many', ['max' => config('dk-import-export.max_rows')]));
                }
            }
        } catch (ImportFailed $e) {
            Storage::disk('local')->delete($relative);
            throw $e;
        } catch (Throwable $e) {
            Storage::disk('local')->delete($relative);
            report($e);
            throw new ImportFailed(__('import-export::import-export.import.unreadable'));
        }

        if (array_filter($headers) === []) {
            Storage::disk('local')->delete($relative);
            throw new ImportFailed(__('import-export::import-export.import.no_header'));
        }
        if ($total === 0) {
            Storage::disk('local')->delete($relative);
            throw new ImportFailed(__('import-export::import-export.import.no_rows'));
        }

        return ImportRecord::query()->create([
            'user_id' => $userId,
            'importer' => $importer->key(),
            'file_name' => mb_substr($file->getClientOriginalName(), 0, 250),
            'path' => $relative,
            'headers' => $headers,
            'mapping' => $this->autoMap($headers, $importer),
            'total' => $total,
            'status' => 'uploaded',
        ]);
    }

    /**
     * @param  list<string>  $headers
     * @return array<string, int|null> column name → header index
     */
    public function autoMap(array $headers, Importer $importer): array
    {
        $normalized = array_map(fn ($h) => ImportColumn::normalize((string) $h), $headers);
        $mapping = [];
        $used = [];
        foreach ($importer->columns() as $column) {
            $mapping[$column->name] = null;
            foreach ($column->matchNames() as $name) {
                $index = array_search($name, $normalized, true);
                if ($index !== false && ! in_array($index, $used, true)) {
                    $mapping[$column->name] = (int) $index;
                    $used[] = (int) $index;
                    break;
                }
            }
        }

        return $mapping;
    }

    /**
     * @param  array<string, mixed>  $mapping
     * @return array<string, int|null> clean mapping
     */
    public function cleanMapping(ImportRecord $record, array $mapping): array
    {
        $count = count($record->headers ?? []);
        $clean = [];
        foreach ($this->importer($record)->columns() as $column) {
            $value = $mapping[$column->name] ?? null;
            $clean[$column->name] = is_numeric($value) && (int) $value >= 0 && (int) $value < $count ? (int) $value : null;
        }

        return $clean;
    }

    /** @return list<string> labels of required columns that are not mapped */
    public function missingColumns(ImportRecord $record): array
    {
        $mapping = $record->mapping ?? [];

        return array_values(array_map(fn (ImportColumn $c) => $c->getLabel(), array_filter(
            $this->importer($record)->columns(),
            fn (ImportColumn $c) => $c->isRequired() && ($mapping[$c->name] ?? null) === null,
        )));
    }

    // -------------------------------------------------------------- preview

    /**
     * Validates every row; returns the first rows for display plus totals.
     *
     * @return array{rows: list<array{line: int, values: array<string, string>, errors: array<string, string>, action: string}>, counts: array{create: int, update: int, skip: int, fail: int}}
     */
    public function preview(ImportRecord $record, string $mode, ?int $limit = null): array
    {
        $limit ??= (int) config('dk-import-export.preview_rows', 100);
        $importer = $this->importer($record);
        $counts = ['create' => 0, 'update' => 0, 'skip' => 0, 'fail' => 0];
        $shown = [];
        $problems = [];
        $seen = [];

        foreach ($this->mappedRows($record) as $line => $row) {
            $result = $this->evaluate($importer, $mode, $row['values'], $seen, $line);
            $counts[$result['action']]++;
            $item = ['line' => $line, 'values' => array_map(fn ($v) => is_array($v) ? implode(', ', $v) : (is_bool($v) ? ($v ? '✓' : '✗') : (string) $v), $row['values']), 'errors' => $result['errors'], 'action' => $result['action']];
            if (count($shown) < $limit) {
                $shown[] = $item;
            } elseif ($result['action'] === 'fail' && count($problems) < $limit) {
                $problems[] = $item; // failing rows further down are shown too
            }
        }

        return ['rows' => [...$shown, ...$problems], 'counts' => $counts];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, int>  $seen  key value → first line
     * @return array{action: 'create'|'update'|'skip'|'fail', errors: array<string, string>, existing: ?Model}
     */
    public function evaluate(Importer $importer, string $mode, array $row, array &$seen, int $line): array
    {
        $key = $importer->keyColumn();
        if ($key !== null && filled($row[$key] ?? null) && is_scalar($row[$key])) {
            $value = mb_strtolower((string) $row[$key]);
            if (isset($seen[$value])) {
                return ['action' => 'fail', 'errors' => [$key => __('import-export::import-export.import.duplicate', ['line' => $seen[$value]])], 'existing' => null];
            }
            $seen[$value] = $line;
        }

        $existing = $importer->find($row);
        if ($existing !== null && ($mode !== 'upsert' || ! $importer->supportsUpdate())) {
            return ['action' => 'skip', 'errors' => ['_' => __('import-export::import-export.import.exists')], 'existing' => $existing];
        }

        $errors = $importer->validate($row, $existing);
        if ($errors === [] && ($refused = $importer->authorizeRow($row, $existing)) !== null) {
            $errors['_'] = $refused;
        }

        return ['action' => $errors !== [] ? 'fail' : ($existing !== null ? 'update' : 'create'), 'errors' => $errors, 'existing' => $existing];
    }

    // ------------------------------------------------------------------ run

    /** Start the import: right away for small files, otherwise in the queue. */
    public function start(ImportRecord $record, string $mode): void
    {
        if ($this->missingColumns($record) !== []) {
            throw new ImportFailed(__('import-export::import-export.import.missing_columns', ['columns' => implode(', ', $this->missingColumns($record))]));
        }
        $record->update(['mode' => in_array($mode, ImportRecord::MODES, true) ? $mode : 'create', 'status' => 'queued']);

        if ($record->total <= (int) config('dk-import-export.import_sync_rows', 300)) {
            $this->run($record);

            return;
        }
        RunImport::dispatch($record->id);
    }

    /** @param  bool  $notify  tell the user when done (queued imports) */
    public function run(ImportRecord $record, bool $notify = false): void
    {
        $record->update(['status' => 'running', 'started_at' => now(), 'error' => null]);
        $user = $record->user;
        $counts = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0];
        $failedRows = [];

        try {
            if ($user instanceof Authenticatable) {
                Auth::setUser($user);
            }
            $importer = $this->importer($record);
            $seen = [];

            foreach ($this->mappedRows($record) as $line => $row) {
                $result = $this->evaluate($importer, $record->mode, $row['values'], $seen, $line);
                $errors = $result['errors'];

                if ($result['action'] === 'skip') {
                    $counts['skipped']++;

                    continue;
                }
                if ($result['action'] !== 'fail') {
                    try {
                        DB::transaction(function () use ($importer, $result, $row) {
                            $result['existing'] !== null ? $importer->update($result['existing'], $row['values']) : $importer->create($row['values']);
                        });
                        $counts[$result['existing'] !== null ? 'updated' : 'created']++;

                        continue;
                    } catch (Throwable $e) {
                        report($e);
                        $errors = ['_' => __('import-export::import-export.import.row_error')];
                    }
                }
                $counts['failed']++;
                $failedRows[] = [$line, ...$row['raw'], $this->errorText($importer, $errors)];
            }

            $failedPath = $failedRows !== [] ? $this->writeFailed($record, $failedRows) : null;
            $record->update([...$counts, 'status' => 'done', 'failed_path' => $failedPath, 'finished_at' => now()]);
        } catch (Throwable $e) {
            report($e);
            $record->update([...$counts, 'status' => 'failed', 'error' => $e instanceof ImportFailed ? $e->getMessage() : __('import-export::import-export.import.run_error'), 'finished_at' => now()]);
        }

        Audit::record('import.finished', log: 'import-export', subject: $record, causer: $user instanceof Model ? $user : null,
            properties: ['importer' => $record->importer, 'mode' => $record->mode, 'file' => $record->file_name] + $counts);

        if ($notify && $user instanceof Model && method_exists($user, 'notify')) {
            $label = $this->registry->get($record->importer)?->label() ?? $record->importer;
            $user->notify(new ImportFinished($record->id, $label, $counts['created'], $counts['updated'], $counts['failed']));
        }
    }

    /** @return Generator<int, array{values: array<string, mixed>, raw: list<mixed>}> line → cast values + raw cells */
    public function mappedRows(ImportRecord $record): Generator
    {
        $columns = $this->importer($record)->columns();
        $mapping = $record->mapping ?? [];
        $width = count($record->headers ?? []);
        $read = $this->spreadsheet->read(Storage::disk('local')->path($record->path), pathinfo($record->path, PATHINFO_EXTENSION));

        foreach ($read['rows'] as $line => $raw) {
            if ($this->isEmpty($raw)) {
                continue;
            }
            $values = [];
            foreach ($columns as $column) {
                $index = $mapping[$column->name] ?? null;
                $values[$column->name] = $column->cast($index !== null ? ($raw[$index] ?? null) : null);
            }
            $raw = array_map(fn ($v) => $this->spreadsheet->text($v), array_slice(array_pad($raw, $width, null), 0, $width));

            yield $line => ['values' => $values, 'raw' => $raw];
        }
    }

    /** @param  array<string, string>  $errors */
    private function errorText(Importer $importer, array $errors): string
    {
        $labels = collect($importer->columns())->mapWithKeys(fn (ImportColumn $c) => [$c->name => $c->getLabel()]);

        return collect($errors)->map(fn ($message, $field) => $field === '_' ? $message : $labels->get($field, $field).': '.$message)->implode('; ');
    }

    /** @param  list<list<mixed>>  $rows */
    private function writeFailed(ImportRecord $record, array $rows): string
    {
        $relative = 'dk-imports/failed-'.$record->id.'-'.Str::random(8).'.xlsx';
        $path = Storage::disk('local')->path($relative);
        File::ensureDirectoryExists(dirname($path));
        $this->spreadsheet->write($path, 'xlsx', [[
            'name' => __('import-export::import-export.report.failed_sheet'),
            'headings' => [__('import-export::import-export.report.line'), ...($record->headers ?? []), __('import-export::import-export.report.errors')],
            'rows' => $rows,
        ]]);

        return $relative;
    }

    /** @param  list<mixed>  $values */
    private function isEmpty(array $values): bool
    {
        return array_filter($values, fn ($v) => $v !== null && $v !== '' && ! (is_string($v) && trim($v) === '')) === [];
    }

    /** Remove old import files and records. @return int records removed */
    public function prune(): int
    {
        $count = 0;
        ImportRecord::query()->where('created_at', '<', now()->subDays((int) config('dk-import-export.keep_days', 7)))
            ->each(function (ImportRecord $record) use (&$count) {
                Storage::disk('local')->delete(array_filter([$record->path, $record->failed_path]));
                $record->delete();
                $count++;
            });

        return $count;
    }
}
