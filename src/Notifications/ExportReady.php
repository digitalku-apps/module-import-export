<?php

declare(strict_types=1);

namespace Digitalku\Modules\ImportExport\Notifications;

use Digitalku\Core\Notifications\DkNotification;

/** A queued export finished; the link is valid for a limited time. */
class ExportReady extends DkNotification
{
    public function __construct(
        public readonly int $exportId,
        public readonly string $exportTitle,
        public readonly string $format,
        public readonly int $rows,
        public readonly string $link,
    ) {}

    public function type(): string
    {
        return 'import-export.export_ready';
    }

    public function title(): string
    {
        return __('import-export::import-export.notifications.export_title', ['title' => $this->exportTitle]);
    }

    public function lines(): array
    {
        return [
            __('import-export::import-export.notifications.export_body', ['rows' => number_format($this->rows, 0, ',', '.'), 'format' => strtoupper($this->format)]),
            __('import-export::import-export.notifications.export_expires', ['hours' => config('dk-import-export.download_hours', 24)]),
        ];
    }

    public function url(): ?string
    {
        return $this->link;
    }

    public function actionLabel(): ?string
    {
        return __('import-export::import-export.notifications.download');
    }

    public function icon(): string
    {
        return 'download';
    }

    public function level(): string
    {
        return 'success';
    }
}
