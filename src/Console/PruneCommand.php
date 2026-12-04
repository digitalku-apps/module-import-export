<?php

declare(strict_types=1);

namespace Digitalku\Modules\ImportExport\Console;

use Digitalku\Modules\ImportExport\ExportManager;
use Digitalku\Modules\ImportExport\ImportManager;
use Illuminate\Console\Command;

class PruneCommand extends Command
{
    protected $signature = 'dk:import-export:prune';

    protected $description = 'Delete expired export files and old import files';

    public function handle(ExportManager $exports, ImportManager $imports): int
    {
        $this->info(__('import-export::import-export.console.pruned', ['exports' => $exports->prune(), 'imports' => $imports->prune()]));

        return self::SUCCESS;
    }
}
