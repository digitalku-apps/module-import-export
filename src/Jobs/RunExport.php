<?php

declare(strict_types=1);

namespace Digitalku\Modules\ImportExport\Jobs;

use Digitalku\Modules\ImportExport\ExportManager;
use Digitalku\Modules\ImportExport\ExportRecord;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class RunExport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public readonly int $exportId) {}

    public function handle(ExportManager $manager): void
    {
        $record = ExportRecord::query()->find($this->exportId);
        if ($record !== null && $record->status === 'queued') {
            $manager->run($record);
        }
    }
}
