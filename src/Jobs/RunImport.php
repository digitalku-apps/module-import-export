<?php

declare(strict_types=1);

namespace Digitalku\Modules\ImportExport\Jobs;

use Digitalku\Modules\ImportExport\ImportManager;
use Digitalku\Modules\ImportExport\ImportRecord;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class RunImport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 3600;

    public function __construct(public readonly int $importId) {}

    public function handle(ImportManager $manager): void
    {
        $record = ImportRecord::query()->find($this->importId);
        if ($record !== null && $record->status === 'queued') {
            $manager->run($record, notify: true);
        }
    }
}
