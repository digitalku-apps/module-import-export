<?php

declare(strict_types=1);

namespace Digitalku\Modules\ImportExport\Files;

use Barryvdh\DomPDF\PDF as DomPdf;
use Digitalku\Core\Localization\Locales;

/**
 * Printable PDF table with the institution letterhead (document logo +
 * identity from Settings → General). Remote resources stay disabled.
 */
class Pdf
{
    /**
     * @param  list<string>  $headings
     * @param  iterable<list<mixed>>  $rows
     */
    public function write(string $path, string $title, array $headings, iterable $rows): void
    {
        /** @var DomPdf $pdf */
        $pdf = app('dompdf.wrapper');
        $pdf->setOptions(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans']);
        $pdf->loadView('import-export::pdf.table', [
            'title' => $title,
            'headings' => $headings,
            'rows' => $rows,
            'letterhead' => $this->letterhead(),
            'rtl' => Locales::isRtl(app()->getLocale()),
            'printedAt' => now()->setTimezone((string) preference('general.regional.timezone', null, config('app.timezone'))),
        ]);
        $pdf->setPaper('a4', count($headings) > 6 ? 'landscape' : 'portrait');
        $pdf->save($path);
    }

    /** @return array{logo: ?string, name: string, address: ?string, contact: ?string} */
    public function letterhead(): array
    {
        $contact = array_filter([setting('general.identity.phone'), setting('general.identity.email'), setting('general.identity.website')]);

        return [
            'logo' => $this->logoDataUri((string) setting('branding.logos.logo_document', '')),
            'name' => (string) setting('general.identity.name', config('app.name')),
            'address' => filled(setting('general.identity.address')) ? (string) setting('general.identity.address') : null,
            'contact' => $contact !== [] ? implode(' · ', array_map('strval', $contact)) : null,
        ];
    }

    /** Only images stored on this server (public disk) are embedded. */
    private function logoDataUri(string $url): ?string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        if (! str_starts_with($path, '/storage/') || str_contains($path, '..')) {
            return null;
        }
        $file = storage_path('app/public/'.substr(rawurldecode($path), strlen('/storage/')));
        $mime = is_file($file) ? (mime_content_type($file) ?: '') : '';
        if (! in_array($mime, ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true)) {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($file));
    }
}
