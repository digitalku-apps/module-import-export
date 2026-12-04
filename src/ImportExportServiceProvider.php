<?php

declare(strict_types=1);

namespace Digitalku\Modules\ImportExport;

use Barryvdh\DomPDF\ServiceProvider as DomPdfServiceProvider;
use Digitalku\Core\Access\PermissionRegistry;
use Digitalku\Core\Menu\MenuRegistry;
use Digitalku\Core\Modules\ModuleServiceProvider;
use Digitalku\Core\Notifications\NotificationRegistry;
use Digitalku\Core\UI\Table\ExportSource;
use Digitalku\Core\UI\Table\TableExporter;
use Digitalku\Modules\ImportExport\Import\ImporterRegistry;
use Digitalku\Modules\ImportExport\Importers\UsersImporter;
use Digitalku\Modules\ImportExport\Livewire\ExportsTable;
use Digitalku\Modules\ImportExport\Livewire\ImportsTable;
use Digitalku\Modules\ImportExport\Livewire\ImportWizard;
use Illuminate\Console\Scheduling\Schedule;
use Livewire\Livewire;

class ImportExportServiceProvider extends ModuleServiceProvider
{
    public function name(): string
    {
        return 'import-export';
    }

    public function register(): void
    {
        parent::register();

        $this->app->register(DomPdfServiceProvider::class);
        $this->app->singleton(ImporterRegistry::class, fn () => (new ImporterRegistry)->add(UsersImporter::class, 'core.users'));
        $this->app->singleton(ExportManager::class);
        $this->app->singleton(ImportManager::class);
    }

    public function boot(): void
    {
        parent::boot();

        // Export menu on every data table that opts in (DataTable::exportable()).
        $this->app->make(TableExporter::class)->register(ExportManager::FORMATS, fn (ExportSource $source, string $format) => app(ExportManager::class)->handle($source, $format));

        Livewire::component('dk-import-wizard', ImportWizard::class);
        Livewire::component('dk-imports-table', ImportsTable::class);
        Livewire::component('dk-exports-table', ExportsTable::class);

        if ($this->app->runningInConsole()) {
            $this->commands([Console\PruneCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->command('dk:import-export:prune')->hourly());
    }

    public function permissions(PermissionRegistry $permissions): void
    {
        $permissions->group('import-export', 'import-export::import-export.permissions.group')
            ->resource('imports', ['create', 'view_all'], 'import-export::import-export.permissions.imports');
        $permissions->grant(PermissionRegistry::ADMIN, 'import-export.imports.create');
    }

    public function menus(MenuRegistry $menu): void
    {
        $menu->item('import-export')->label('import-export::import-export.menu')->route('dk.import-export.admin.index')
            ->icon('arrow-down-up')->can('import-export.imports.create')->parent('tools')->order(30);
    }

    public function notifications(NotificationRegistry $notifications): void
    {
        $notifications->type('import-export.export_ready', 'import-export::import-export.notifications.export_type')
            ->description('import-export::import-export.notifications.export_type_help')->group('general');
        $notifications->type('import-export.import_finished', 'import-export::import-export.notifications.import_type')
            ->description('import-export::import-export.notifications.import_type_help')->group('general');
    }
}
