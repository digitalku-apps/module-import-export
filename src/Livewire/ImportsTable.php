<?php

declare(strict_types=1);

namespace Digitalku\Modules\ImportExport\Livewire;

use Digitalku\Core\UI\Table\Action;
use Digitalku\Core\UI\Table\Column;
use Digitalku\Core\UI\Table\DataTable;
use Digitalku\Core\UI\Table\Filter;
use Digitalku\Modules\ImportExport\Import\ImporterRegistry;
use Digitalku\Modules\ImportExport\ImportRecord;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/** Import history: own imports, or everyone's with import-export.imports.view_all. */
class ImportsTable extends DataTable
{
    public const STATUSES = ['uploaded', 'queued', 'running', 'done', 'failed'];

    protected function query(): Builder
    {
        return ImportRecord::query()->with('user')
            ->when(! Gate::allows('import-export.imports.view_all'), fn (Builder $q) => $q->where('user_id', auth()->id()));
    }

    protected function tableKey(): string
    {
        return 'import-export.imports';
    }

    protected function defaultOrder(Builder $query): void
    {
        $query->orderByDesc('id');
    }

    protected function columns(): array
    {
        $t = fn (string $k) => __('import-export::import-export.'.$k);
        $registry = app(ImporterRegistry::class);
        $status = collect(self::STATUSES)->mapWithKeys(fn ($s) => [$s => $t('statuses.'.$s)])->all();

        return [
            Column::make('created_at')->label($t('columns.time'))->dateTime()->sortable(),
            Column::make('importer')->label($t('columns.data'))->format(fn ($v) => $registry->get((string) $v)?->label() ?? $v),
            Column::make('file_name')->label($t('columns.file'))->searchable()->priority(2),
            Column::make('status')->label($t('columns.status'))
                ->badge([$status['done'] => 'success', $status['failed'] => 'danger', $status['running'] => 'warning', $status['queued'] => 'info'])
                ->format(fn ($v) => [$status[$v] ?? (string) $v]),
            Column::make('total')->label($t('columns.rows'))->alignEnd()->priority(2),
            Column::make('created')->label($t('columns.created'))->alignEnd(),
            Column::make('updated')->label($t('columns.updated'))->alignEnd()->priority(2),
            Column::make('failed')->label($t('columns.failed'))->alignEnd(),
            Column::make('user.name')->label($t('columns.user'))->priority(3)->hidden(! Gate::allows('import-export.imports.view_all')),
        ];
    }

    protected function filters(): array
    {
        return [
            Filter::select('status')->label(__('import-export::import-export.columns.status'))
                ->options(collect(self::STATUSES)->mapWithKeys(fn ($s) => [$s => __('import-export::import-export.statuses.'.$s)])->all()),
        ];
    }

    protected function actions(): array
    {
        return [
            Action::make('open')->label(__('import-export::import-export.actions.open'))->icon('eye')
                ->url(fn (Model $r) => route('dk.import-export.admin.imports.show', $r->getKey())),
            Action::make('failed')->label(__('import-export::import-export.actions.failed_rows'))->icon('file-warning')
                ->visible(fn (Model $r) => $r->getAttribute('failed_path') !== null)
                ->url(fn (Model $r) => route('dk.import-export.admin.imports.failed', $r->getKey())),
        ];
    }
}
