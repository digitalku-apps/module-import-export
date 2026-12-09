# Module Import & Export

Data import/export for Digitalku apps. Spec: `docs/spec/09-operasional.md` §10. Packages: `openspout/openspout`, `barryvdh/laravel-dompdf`.

## Export

- An **Export** button (Excel XLSX, CSV, PDF) appears on every table that enables it. The content is the same as what is shown:
  the user's data scope, search, filters, ordering, visible columns.
- Above `dk-import-export.queue_threshold` rows (default 2000) the export is processed in the queue. The user gets a notification
  containing a signed download link, valid for 24 hours. After that the file is deleted (`dk:import-export:prune`, hourly).
- A PDF uses a letterhead: the document logo (Settings → Branding) + the institution's identity. At most `pdf_max_rows` rows.
- Text starting with `= + - @` never becomes a formula (preventing CSV/Excel injection).

Enabling export on a table (core, with no dependency on this module):

```php
protected function exportable(): bool|string
{
    return 'siakad.students.export'; // or true
}

Column::make('name')->html(fn ($r) => ...)->exportUsing(fn ($value, $record) => $record->name);
Column::make('internal')->notExportable();
```

## Import

The flow: download the template (a Data sheet + an Instructions sheet) → upload XLSX/CSV → match columns (automatically from titles/aliases) →
preview, every row is validated, errors are marked per cell → run (queued when over `import_sync_rows`) →
a report + a file of failed rows (with an Errors column) to fix and import again.
Modes: **add new only** or **add + update** (by the key column).

Built in: the **Users** importer (`core.users`, key `username`; roles are limited to those the importer may grant).

An importer owned by a module/app:

```php
class StudentsImporter extends Importer
{
    public function key(): string { return 'siakad.students'; }
    public function label(): string { return __('siakad::students.title'); }
    public function permission(): ?string { return 'siakad.students.create'; }
    public function keyColumn(): ?string { return 'nim'; }

    public function columns(): array
    {
        return [
            ImportColumn::make('nim')->label('NIM')->required()->rules('string|max:20')->example('2026010001'),
            ImportColumn::make('name')->label('Name')->required()->aliases(['nama mahasiswa']),
            ImportColumn::make('birth_date')->label('Date of birth')->date()->rules('date'),
        ];
    }

    public function find(array $row): ?Model { return Student::where('nim', $row['nim'])->first(); }
    public function create(array $row): void { Student::create($row); }
    public function update(Model $record, array $row): void { $record->update($row); }
}

// in the module provider's boot():
if (class_exists(ImporterRegistry::class)) {
    app(ImporterRegistry::class)->add(StudentsImporter::class);
}
```

Permissions: `import-export.imports.create` (Admin) for the Tools → Import & Export page, `import-export.imports.view_all`
to see every user's history. An importer can require its own permission.

## License
AGPL-3.0-only. See `LICENSE`.
