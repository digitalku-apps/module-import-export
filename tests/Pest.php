<?php

use Digitalku\Core\Access\PermissionRegistry;
use Digitalku\Modules\ImportExport\Files\Spreadsheet;
use Digitalku\Modules\ImportExport\Tests\Fixtures\User;
use Digitalku\Modules\ImportExport\Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->beforeEach(function () {
    Storage::fake('local');
})->in('Feature', 'Unit');

function makeUser(string $username, array $roles = []): User
{
    $user = User::create(['name' => ucfirst($username), 'username' => $username, 'email' => "{$username}@example.test", 'password' => 'Secret123']);
    if ($roles !== []) {
        app(PermissionRegistry::class)->sync();
        $user->assignRole($roles);
        $user->enableTwoFactor('totp', ['aaaaa-bbbbb'], 'JBSWY3DPEHPK3PXP');
    }

    return $user;
}

/** Writes rows to a temporary xlsx/csv file and returns its path. */
function sheetFile(array $rows, string $format = 'xlsx'): string
{
    $path = tempnam(sys_get_temp_dir(), 'dkie').'.'.$format;
    $headings = array_shift($rows);
    app(Spreadsheet::class)->write($path, $format, [['name' => 'Data', 'headings' => $headings, 'rows' => $rows]]);

    return $path;
}
