<?php

use Digitalku\Modules\ImportExport\Files\Spreadsheet;
use Digitalku\Modules\ImportExport\Import\ImportColumn;

it('writes and reads xlsx and csv without turning text into formulas', function (string $format) {
    $path = sheetFile([['Nama', 'Catatan', 'Jumlah'], ['Ani', '=HYPERLINK("http://evil")', 3], ['', '', null], ['Budi', 'ok', 4.5]], $format);
    $read = app(Spreadsheet::class)->read($path, $format);
    $rows = iterator_to_array($read['rows']);

    expect($read['headers'])->toBe(['Nama', 'Catatan', 'Jumlah'])
        ->and($rows[2][0])->toBe('Ani')
        ->and((string) $rows[2][1])->toBe($format === 'csv' ? '\'=HYPERLINK("http://evil")' : '=HYPERLINK("http://evil")');

    if ($format === 'xlsx') {
        $zip = new ZipArchive;
        $zip->open($path);
        expect($zip->getFromName('xl/worksheets/sheet1.xml'))->not->toContain('<f>');
    }
})->with(['xlsx', 'csv']);

it('reads semicolon separated csv files', function () {
    $path = tempnam(sys_get_temp_dir(), 'dkie').'.csv';
    file_put_contents($path, "\u{FEFF}Nama;Email\nAni;ani@x.test\n");
    $read = app(Spreadsheet::class)->read($path, 'csv');

    expect($read['headers'])->toBe(['Nama', 'Email'])->and(iterator_to_array($read['rows'])[2])->toBe(['Ani', 'ani@x.test']);
});

it('casts import values', function () {
    expect(ImportColumn::make('a')->boolean()->cast('Ya'))->toBeTrue()
        ->and(ImportColumn::make('a')->boolean()->cast('tidak'))->toBeFalse()
        ->and(ImportColumn::make('a')->boolean()->cast('mungkin'))->toBe('mungkin')
        ->and(ImportColumn::make('a')->list()->cast('Admin, User;'))->toBe(['Admin', 'User'])
        ->and(ImportColumn::make('a')->date()->cast('31/12/2026'))->toBe('2026-12-31')
        ->and(ImportColumn::make('a')->date()->cast(new DateTimeImmutable('2026-01-02')))->toBe('2026-01-02')
        ->and(ImportColumn::make('a')->cast(12345.0))->toBe('12345')
        ->and(ImportColumn::make('nim')->label('Nomor Induk')->aliases(['NIM Mahasiswa'])->matchNames())->toBe(['nim', 'nomorinduk', 'nimmahasiswa']);
});
