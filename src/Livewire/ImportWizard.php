<?php

declare(strict_types=1);

namespace Digitalku\Modules\ImportExport\Livewire;

use Digitalku\Modules\ImportExport\Import\Importer;
use Digitalku\Modules\ImportExport\Import\ImporterRegistry;
use Digitalku\Modules\ImportExport\Import\ImportFailed;
use Digitalku\Modules\ImportExport\ImportManager;
use Digitalku\Modules\ImportExport\ImportRecord;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/** Import steps: upload → mapping → preview → result. */
class ImportWizard extends Component
{
    use WithFileUploads;

    #[Locked]
    public string $importerKey = '';

    #[Locked]
    public ?int $recordId = null;

    public string $step = 'upload';

    /** @var UploadedFile|null */
    public $file = null;

    /** @var array<string, int|string|null> */
    public array $mapping = [];

    public string $mode = 'create';

    public function mount(string $importer, ?int $record = null): void
    {
        $this->importerKey = $importer;
        $this->authorizeImporter();

        if ($record !== null) {
            $model = $this->ownRecord($record);
            $this->recordId = $model->id;
            $this->mapping = $model->mapping ?? [];
            $this->mode = $model->mode;
            $this->step = $model->status === 'uploaded' ? 'mapping' : 'result';
        }
    }

    /** (Not "upload": that name is taken by Livewire's JS file upload helper.) */
    public function submitFile(): void
    {
        $this->authorizeImporter();
        $this->validate(['file' => ['required', 'file', 'max:'.(int) config('dk-import-export.max_upload_kb', 10240), 'extensions:xlsx,csv']], [], ['file' => __('import-export::import-export.wizard.file')]);

        try {
            $record = app(ImportManager::class)->store($this->file, $this->importer(), (int) auth()->id() ?: null);
        } catch (ImportFailed $e) {
            $this->addError('file', $e->getMessage());

            return;
        }
        $this->file = null;
        $this->recordId = $record->id;
        $this->mapping = $record->mapping ?? [];
        $this->step = 'mapping';
    }

    public function toPreview(): void
    {
        $record = $this->record();
        $manager = app(ImportManager::class);
        $record->update(['mapping' => $manager->cleanMapping($record, $this->mapping)]);
        $missing = $manager->missingColumns($record);
        if ($missing !== []) {
            $this->addError('mapping', __('import-export::import-export.import.missing_columns', ['columns' => implode(', ', $missing)]));

            return;
        }
        $this->mapping = $record->mapping ?? [];
        $this->step = 'preview';
    }

    public function backToMapping(): void
    {
        $this->step = 'mapping';
    }

    public function run(): void
    {
        $this->authorizeImporter();
        $record = $this->record();
        abort_unless($record->status === 'uploaded', 409);

        try {
            app(ImportManager::class)->start($record, $this->importer()->supportsUpdate() ? $this->mode : 'create');
        } catch (ImportFailed $e) {
            $this->addError('mapping', $e->getMessage());

            return;
        }
        $this->step = 'result';
    }

    public function render(): View
    {
        $record = $this->recordId !== null ? ImportRecord::query()->find($this->recordId) : null;
        $manager = app(ImportManager::class);
        $preview = $this->step === 'preview' && $record !== null ? $manager->preview($record, $this->mode) : null;

        return view('import-export::livewire.wizard', [
            'importer' => $this->importer(),
            'record' => $record,
            'preview' => $preview,
            'maxMb' => round((int) config('dk-import-export.max_upload_kb', 10240) / 1024, 1),
        ]);
    }

    private function importer(): Importer
    {
        return app(ImporterRegistry::class)->get($this->importerKey) ?? abort(404);
    }

    private function authorizeImporter(): void
    {
        abort_unless(app(ImporterRegistry::class)->allows($this->importer()), 403);
    }

    private function record(): ImportRecord
    {
        abort_if($this->recordId === null, 404);

        return $this->ownRecord($this->recordId);
    }

    private function ownRecord(int $id): ImportRecord
    {
        $record = ImportRecord::query()->where('importer', $this->importerKey)->findOrFail($id);
        abort_unless((int) $record->user_id === (int) auth()->id() || auth()->user()?->can('import-export.imports.view_all'), 403);

        return $record;
    }
}
