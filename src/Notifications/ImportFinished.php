<?php

declare(strict_types=1);

namespace Digitalku\Modules\ImportExport\Notifications;

use Digitalku\Core\Notifications\DkNotification;

/** An import finished (with or without failed rows). */
class ImportFinished extends DkNotification
{
    public function __construct(
        public readonly int $importId,
        public readonly string $importerLabel,
        public readonly int $created,
        public readonly int $updated,
        public readonly int $failed,
    ) {}

    public function type(): string
    {
        return 'import-export.import_finished';
    }

    public function title(): string
    {
        return __('import-export::import-export.notifications.import_title', ['name' => $this->importerLabel]);
    }

    public function lines(): array
    {
        return [__('import-export::import-export.notifications.import_body', ['created' => $this->created, 'updated' => $this->updated, 'failed' => $this->failed])];
    }

    public function url(): ?string
    {
        return route('dk.import-export.admin.imports.show', $this->importId);
    }

    public function icon(): string
    {
        return 'upload';
    }

    public function level(): string
    {
        return $this->failed > 0 ? 'warning' : 'success';
    }
}
