<?php

declare(strict_types=1);

namespace Digitalku\Modules\ImportExport\Livewire;

use Digitalku\Core\UI\Table\Action;
use Digitalku\Core\UI\Table\Column;
use Digitalku\Core\UI\Table\DataTable;
use Digitalku\Modules\ImportExport\ExportManager;
use Digitalku\Modules\ImportExport\ExportRecord;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/** Queued exports (small exports download right away and are not listed). */
class ExportsTable extends DataTable
{
    public const STATUSES = ['queued', 'running', 'done', 'failed'];

    protected function query(): Builder
    {
        return ExportRecord::query()->with('user')
            ->when(! Gate::allows('import-export.imports.view_all'), fn (Builder $q) => $q->where('user_id', auth()->id()));
    }

    protected function tableKey(): string
    {
        return 'import-export.exports';
    }

    protected function defaultOrder(Builder $query): void
    {
        $query->orderByDesc('id');
    }

    protected function columns(): array
    {
        $t = fn (string $k) => __('import-export::import-export.'.$k);
        $status = collect(self::STATUSES)->mapWithKeys(fn ($s) => [$s => $t('statuses.'.$s)])->all();

        return [
            Column::make('created_at')->label($t('columns.time'))->dateTime()->sortable(),
            Column::make('title')->label($t('columns.data'))->searchable(),
            Column::make('format')->label($t('columns.format'))->format(fn ($v) => strtoupper((string) $v)),
            Column::make('rows')->label($t('columns.rows'))->alignEnd()->priority(2),
            Column::make('status')->label($t('columns.status'))
                ->badge([$status['done'] => 'success', $status['failed'] => 'danger', $status['running'] => 'warning', $status['queued'] => 'info'])
                ->format(fn ($v) => [$status[$v] ?? (string) $v]),
            Column::make('expires_at')->label($t('columns.expires'))->dateTime()->priority(3),
            Column::make('user.name')->label($t('columns.user'))->priority(3)->hidden(! Gate::allows('import-export.imports.view_all')),
        ];
    }

    protected function actions(): array
    {
        return [
            Action::make('download')->label(__('import-export::import-export.actions.download'))->icon('download')
                ->visible(fn (Model $r) => $r instanceof ExportRecord && $r->isDownloadable())
                ->url(fn (Model $r) => $r instanceof ExportRecord ? app(ExportManager::class)->downloadUrl($r) : '#'),
        ];
    }
}
