<?php

declare(strict_types=1);

namespace Digitalku\Modules\ImportExport\Importers;

use Digitalku\Core\Auth\PasswordRules;
use Digitalku\Core\Auth\Users;
use Digitalku\Core\Users\UserGuard;
use Digitalku\Modules\ImportExport\Import\ImportColumn;
use Digitalku\Modules\ImportExport\Import\Importer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Core users: username is the key; roles limited to those the importing user may assign. */
class UsersImporter extends Importer
{
    public function key(): string
    {
        return 'core.users';
    }

    public function label(): string
    {
        return __('dk::menu.users');
    }

    public function description(): ?string
    {
        return __('import-export::import-export.users.description');
    }

    public function permission(): ?string
    {
        return 'core.users.create';
    }

    public function keyColumn(): ?string
    {
        return 'username';
    }

    public function columns(): array
    {
        $t = fn (string $k) => __('dk::users.columns.'.$k);
        $h = fn (string $k) => __('import-export::import-export.users.'.$k);

        return [
            ImportColumn::make('username')->label($t('username'))->required()->rules(['string', 'max:50', 'regex:/^[a-zA-Z0-9._-]+$/'])
                ->example('budi.santoso')->hint($h('username_hint')),
            ImportColumn::make('name')->label($t('name'))->required()->rules(['string', 'max:150'])->example('Budi Santoso')->aliases(['nama lengkap', 'full name']),
            ImportColumn::make('email')->label($t('email'))->required()->rules(['string', 'email', 'max:255'])->example('budi@example.ac.id'),
            ImportColumn::make('password')->label(__('dk::users.form.password'))->rules(['string', PasswordRules::make()])
                ->example('Rahasia#2026')->hint($h('password_hint')),
            ImportColumn::make('roles')->label($t('roles'))->list()->rules(['array'])->example('User')->hint($h('roles_hint'))->aliases(['role', 'peran']),
            ImportColumn::make('is_active')->label($t('active'))->boolean()->rules(['boolean'])->example(__('dk::ui.yes'))->hint($h('active_hint')),
        ];
    }

    /** @return list<string> */
    public function instructions(): array
    {
        return [__('import-export::import-export.users.roles_available', ['roles' => implode(', ', array_values(UserGuard::assignableRoles(auth()->user())))])];
    }

    public function find(array $row): ?Model
    {
        $username = $row['username'] ?? null;

        return is_string($username) && $username !== '' ? Users::model()::query()->where('username', $username)->first() : null;
    }

    public function rules(array $row, ?Model $existing): array
    {
        $model = Users::model();
        $table = (new $model)->getTable();

        return [
            'username' => [$existing !== null ? Rule::unique($table, 'username')->ignore($existing->getKey()) : Rule::unique($table, 'username')],
            'email' => [$existing !== null ? Rule::unique($table, 'email')->ignore($existing->getKey()) : Rule::unique($table, 'email')],
            'password' => [$existing === null ? 'required' : 'nullable'],
            'roles.*' => [function (string $attribute, mixed $value, \Closure $fail) {
                if (! isset($this->roleLookup()[Str::lower((string) $value)])) {
                    $fail(__('import-export::import-export.users.unknown_role', ['role' => (string) $value]));
                }
            }],
        ];
    }

    public function authorizeRow(array $row, ?Model $existing): ?string
    {
        if ($existing !== null && ! UserGuard::canManage(auth()->user() instanceof Model ? auth()->user() : null, $existing)) {
            return __('import-export::import-export.users.cannot_manage');
        }

        return null;
    }

    public function create(array $row): void
    {
        $model = Users::model();
        /** @var Model $user */
        $user = new $model;
        $user->forceFill([
            'username' => $row['username'],
            'name' => $row['name'],
            'email' => $row['email'],
            'password' => $row['password'],
            'is_active' => $row['is_active'] ?? true,
        ])->save();
        $this->syncRoles($user, $row['roles'] ?? []);
    }

    public function update(Model $record, array $row): void
    {
        $attributes = ['name' => $row['name'], 'email' => $row['email']];
        if (filled($row['password'] ?? null)) {
            $attributes['password'] = $row['password'];
        }
        if (($row['is_active'] ?? null) !== null && ! $record->is(auth()->user())) {
            $attributes['is_active'] = (bool) $row['is_active'];
        }
        $record->forceFill($attributes)->save();
        if (($row['roles'] ?? []) !== [] && ! $record->is(auth()->user())) {
            $this->syncRoles($record, $row['roles']);
        }
    }

    /** @param  list<string>  $roles  names or labels */
    private function syncRoles(Model $user, array $roles): void
    {
        $lookup = $this->roleLookup();
        $names = array_values(array_unique(array_filter(array_map(fn ($r) => $lookup[Str::lower((string) $r)] ?? null, $roles))));
        if ($names === [] && $roles === []) {
            $names = in_array('user', array_keys(UserGuard::assignableRoles(auth()->user() instanceof Model ? auth()->user() : null)), true) ? ['user'] : [];
        }
        if (method_exists($user, 'syncRoles')) {
            $user->syncRoles($names);
        }
    }

    /** @return array<string, string> lower-case name or label → role name the actor may assign */
    private function roleLookup(): array
    {
        $lookup = [];
        foreach (UserGuard::assignableRoles(auth()->user() instanceof Model ? auth()->user() : null) as $name => $label) {
            $lookup[Str::lower($name)] = $name;
            $lookup[Str::lower($label)] = $name;
        }

        return $lookup;
    }
}
