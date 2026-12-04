<?php

use Digitalku\Core\Access\PermissionRegistry;
use Digitalku\Core\UI\Table\ExportSource;
use Digitalku\Core\Users\UsersTable;
use Digitalku\Modules\ImportExport\ExportManager;
use Digitalku\Modules\ImportExport\ExportRecord;
use Digitalku\Modules\ImportExport\Files\Spreadsheet;
use Digitalku\Modules\ImportExport\Notifications\ExportReady;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = makeUser('admin', [PermissionRegistry::ADMIN]);
    makeUser('ani');
    makeUser('budi');
    $this->actingAs($this->admin);
});

it('adds an export menu to tables that opt in', function () {
    Livewire::test(UsersTable::class)->assertSee(__('dk::ui.table.export'))->assertSee('Excel (XLSX)');

    $staff = makeUser('staf', [PermissionRegistry::USER]);
    $staff->givePermissionTo('core.users.view');
    $this->actingAs($staff);
    Livewire::test(UsersTable::class)->assertDontSee(__('dk::ui.table.export'))->call('runExport', 'csv')->assertForbidden();
});

it('downloads the rows as shown (search, columns) in xlsx, csv and pdf', function () {
    $response = Livewire::test(UsersTable::class)->set('search', 'ani')->call('runExport', 'xlsx');
    $response->assertFileDownloaded();

    // The same export, written directly, to check the content.
    $source = ExportSource::restore(UsersTable::class, ['search' => 'ani', 'hidden' => ['last_login_at']]);
    $path = tempnam(sys_get_temp_dir(), 'dkie').'.csv';
    app(ExportManager::class)->write($source, 'csv', $path);
    $rows = iterator_to_array(app(Spreadsheet::class)->read($path, 'csv')['rows']);

    expect(count($rows))->toBe(1)->and(array_values($rows)[0][0])->toBe('Ani')
        ->and($source->headings())->not->toContain(__('dk::users.columns.last_login'));

    Livewire::test(UsersTable::class)->call('runExport', 'pdf')->assertFileDownloaded();
    Livewire::test(UsersTable::class)->call('runExport', 'csv')->assertFileDownloaded();
});

it('queues large exports and notifies with a signed link', function () {
    Notification::fake();
    config(['dk-import-export.queue_threshold' => 1]);

    Livewire::test(UsersTable::class)->call('runExport', 'xlsx')->assertDispatched('dk-toast');

    $record = ExportRecord::query()->sole();
    expect($record->status)->toBe('done')->and($record->rows)->toBe(3);
    Storage::disk('local')->assertExists($record->path);
    Notification::assertSentTo($this->admin, ExportReady::class, function (ExportReady $n) use ($record) {
        $this->get($n->link)->assertOk()->assertDownload();
        $this->get(route('dk.import-export.admin.exports.download', $record->id))->assertForbidden(); // unsigned

        return true;
    });

    $this->actingAs(makeUser('other', [PermissionRegistry::ADMIN]));
    $this->get(app(ExportManager::class)->downloadUrl($record))->assertForbidden();
});

it('refuses big PDFs and prunes expired files', function () {
    config(['dk-import-export.pdf_max_rows' => 1]);
    Livewire::test(UsersTable::class)->call('runExport', 'pdf')->assertDispatched('dk-toast')->assertNoRedirect();

    Storage::disk('local')->put('dk-exports/old.xlsx', 'x');
    ExportRecord::query()->create(['table' => UsersTable::class, 'title' => 'x', 'format' => 'xlsx', 'status' => 'done', 'path' => 'dk-exports/old.xlsx', 'expires_at' => now()->subHour()]);
    $this->artisan('dk:import-export:prune')->assertSuccessful();
    Storage::disk('local')->assertMissing('dk-exports/old.xlsx');
});
