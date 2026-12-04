<?php

declare(strict_types=1);

namespace Digitalku\Modules\ImportExport\Import;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;

/**
 * A data type that can be imported from Excel/CSV. Modules and apps extend this
 * and register it: app(ImporterRegistry::class)->add(StudentsImporter::class).
 *
 * Each row is cast (ImportColumn), validated (column rules + rules()), then
 * saved with create() or — in "add + update" mode — update() when find()
 * returns an existing record (matched on keyColumn(), e.g. NIM).
 */
abstract class Importer
{
    /** Unique key, e.g. "siakad.students". */
    abstract public function key(): string;

    abstract public function label(): string;

    /** @return list<ImportColumn> */
    abstract public function columns(): array;

    /** @param  array<string, mixed>  $row */
    abstract public function create(array $row): void;

    /** Permission needed to use this importer (null = anyone with module access). */
    public function permission(): ?string
    {
        return null;
    }

    public function description(): ?string
    {
        return null;
    }

    /** Column that identifies an existing record; enables the "add + update" mode. */
    public function keyColumn(): ?string
    {
        return null;
    }

    /** @param  array<string, mixed>  $row */
    public function find(array $row): ?Model
    {
        return null;
    }

    /** @param  array<string, mixed>  $row */
    public function update(Model $record, array $row): void {}

    /**
     * Extra rules for a row (on top of the column rules), e.g. unique checks
     * that ignore the record being updated.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, list<mixed>>
     */
    public function rules(array $row, ?Model $existing): array
    {
        return [];
    }

    /**
     * Last check before saving; return an error message to refuse the row
     * (e.g. "you may not change this user").
     *
     * @param  array<string, mixed>  $row
     */
    public function authorizeRow(array $row, ?Model $existing): ?string
    {
        return null;
    }

    /**
     * Extra lines for the template's instructions sheet.
     *
     * @return list<string>
     */
    public function instructions(): array
    {
        return [];
    }

    public function supportsUpdate(): bool
    {
        return $this->keyColumn() !== null;
    }

    /**
     * @param  array<string, mixed>  $row  cast values
     * @return array<string, string> column name → first error message
     */
    public function validate(array $row, ?Model $existing): array
    {
        $rules = [];
        $labels = [];
        foreach ($this->columns() as $column) {
            $rules[$column->name] = $column->getRules();
            $labels[$column->name] = $column->getLabel();
        }
        foreach ($this->rules($row, $existing) as $name => $extra) {
            $rules[$name] = [...($rules[$name] ?? []), ...$extra];
        }

        $validator = Validator::make($row, $rules, [], $labels);
        $errors = [];
        foreach ($validator->errors()->messages() as $field => $messages) {
            $errors[explode('.', (string) $field)[0]] ??= (string) $messages[0];
        }

        return $errors;
    }
}
