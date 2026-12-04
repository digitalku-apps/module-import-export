<?php

use Digitalku\Core\Access\PermissionRegistry;
use Digitalku\Modules\ImportExport\Files\Spreadsheet;
use Digitalku\Modules\ImportExport\Import\ImporterRegistry;
use Digitalku\Modules\ImportExport\Import\ImportFailed;
use Digitalku\Modules\ImportExport\ImportManager;
use Digitalku\Modules\ImportExport\ImportRecord;
use Digitalku\Modules\ImportExport\Livewire\ImportWizard;
use Digitalku\Modules\ImportExport\Notifications\ImportFinished;
use Digitalku\Modules\ImportExport\Tests\Fixtures\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    app()->setLocale('id');
    $this->admin = makeUser('admin', [PermissionRegistry::ADMIN]);
    $this->actingAs($this->admin);
    $this->importer = app(ImporterRegistry::class)->get('core.users');
});

function upload(array $rows, string $format = 'xlsx', string $name = 'pengguna'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name.'.'.$format, (string) file_get_contents(sheetFile($rows, $format)));
}

it('builds a template with a data sheet and instructions', function () {
    $path = app(ImportManager::class)->template($this->importer);
    $read = app(Spreadsheet::class)->read($path, 'xlsx');

    expect($read['headers'])->toBe(['Username', 'Nama', 'Email', 'Password', 'Role', 'Aktif'])
        ->and(iterator_to_array($read['rows'])[2][0])->toBe('budi.santoso');

    $this->get(route('dk.import-export.admin.template', ['core.users', 'format' => 'csv']))->assertOk()->assertDownload('template-pengguna.csv');
});

it('maps columns automatically, previews every row and imports', function () {
    makeUser('lama');
    $file = upload([
        ['E-mail', 'nama lengkap', 'username', 'Password', 'Peran', 'Aktif'],
        ['ani@x.test', 'Ani', 'ani', 'Rahasia#2026', 'User', 'Ya'],
        ['bukan-email', 'Budi', 'budi', 'Rahasia#2026', '', ''],
        ['cici@x.test', 'Cici', 'ani', 'Rahasia#2026', '', ''],
        ['lama@x.test', 'Lama Baru', 'lama', '', '', 'tidak'],
        ['dodi@x.test', 'Dodi', 'dodi', 'Rahasia#2026', 'Super Admin', ''],
    ]);
    $manager = app(ImportManager::class);
    $record = $manager->store($file, $this->importer, $this->admin->id);

    expect($record->total)->toBe(5)
        ->and($record->mapping)->toBe(['username' => 2, 'name' => 1, 'email' => 0, 'password' => 3, 'roles' => 4, 'is_active' => 5]);

    $preview = $manager->preview($record, 'create');
    expect($preview['counts'])->toBe(['create' => 1, 'update' => 0, 'skip' => 1, 'fail' => 3])
        ->and($preview['rows'][1]['errors'])->toHaveKey('email')
        ->and($preview['rows'][2]['errors']['username'])->toContain('2')
        ->and($preview['rows'][4]['errors'])->toHaveKey('roles'); // Admin may not grant Super Admin

    $upsert = $manager->preview($record, 'upsert');
    expect($upsert['counts'])->toBe(['create' => 1, 'update' => 1, 'skip' => 0, 'fail' => 3]);

    $manager->start($record, 'upsert');
    $record->refresh();

    expect($record->status)->toBe('done')
        ->and([$record->created, $record->updated, $record->failed])->toBe([1, 1, 3])
        ->and(User::query()->where('username', 'ani')->first()->hasRole(PermissionRegistry::USER))->toBeTrue()
        ->and(User::query()->where('username', 'lama')->value('name'))->toBe('Lama Baru')
        ->and(Hash::check('Secret123', User::query()->where('username', 'lama')->value('password')))->toBeTrue() // password kept
        ->and(User::query()->where('username', 'dodi')->exists())->toBeFalse();

    $failed = app(Spreadsheet::class)->read(Storage::disk('local')->path($record->failed_path), 'xlsx');
    $rows = array_values(iterator_to_array($failed['rows']));
    expect(end($failed['headers']))->toBe('Kesalahan')->and(count($rows))->toBe(3)->and($rows[0][1])->toBe('bukan-email');

    $this->get(route('dk.import-export.admin.imports.failed', $record->id))->assertOk();
    $this->actingAs(makeUser('other', [PermissionRegistry::ADMIN]))->get(route('dk.import-export.admin.imports.failed', $record->id))->assertForbidden();
});

it('refuses unreadable, empty and unmapped files', function () {
    $manager = app(ImportManager::class);
    expect(fn () => $manager->store(UploadedFile::fake()->createWithContent('x.xlsx', 'not a zip'), $this->importer, 1))->toThrow(ImportFailed::class)
        ->and(fn () => $manager->store(upload([['Username', 'Nama']]), $this->importer, 1))->toThrow(ImportFailed::class, __('import-export::import-export.import.no_rows'));

    $record = $manager->store(upload([['Kolom A'], ['x']], 'csv'), $this->importer, 1);
    expect($manager->missingColumns($record))->toContain('Username')
        ->and(fn () => $manager->start($record, 'create'))->toThrow(ImportFailed::class);
    Storage::disk('local')->assertExists($record->path);
});

it('runs big imports in the queue and notifies', function () {
    Notification::fake();
    config(['dk-import-export.import_sync_rows' => 1]);
    $manager = app(ImportManager::class);
    $record = $manager->store(upload([['Username', 'Nama', 'Email', 'Password'], ['a1', 'A1', 'a1@x.test', 'Rahasia#2026'], ['a2', 'A2', 'a2@x.test', 'Rahasia#2026']]), $this->importer, $this->admin->id);
    $manager->start($record, 'create'); // sync queue in tests

    expect($record->refresh()->created)->toBe(2);
    Notification::assertSentTo($this->admin, ImportFinished::class);
});

it('walks through the wizard', function () {
    $this->get(route('dk.import-export.admin.index'))->assertOk()->assertSee(__('dk::menu.users'));
    $this->get(route('dk.import-export.admin.import', 'core.users'))->assertOk()->assertSee(__('import-export::import-export.wizard.template_title'));

    $wizard = Livewire::test(ImportWizard::class, ['importer' => 'core.users'])
        ->set('file', upload([['Username', 'Nama', 'Email', 'Password'], ['eko', 'Eko', 'eko@x.test', 'Rahasia#2026']], 'csv'))
        ->call('submitFile')->assertHasNoErrors()->assertSet('step', 'mapping')
        ->set('mapping.username', '')->call('toPreview')->assertHasErrors('mapping')
        ->set('mapping.username', '0')->call('toPreview')->assertSet('step', 'preview')->assertSee('eko@x.test')
        ->call('run')->assertSet('step', 'result');

    expect(User::query()->where('username', 'eko')->exists())->toBeTrue();
    $record = ImportRecord::query()->sole();
    $this->get(route('dk.import-export.admin.imports.show', $record->id))->assertOk()->assertSee(__('import-export::import-export.result.done_title'));

    $guest = makeUser('guest');
    $this->actingAs($guest)->get(route('dk.import-export.admin.index'))->assertForbidden();
    $this->actingAs($guest)->get(route('dk.import-export.admin.imports.show', $record->id))->assertForbidden();
});
