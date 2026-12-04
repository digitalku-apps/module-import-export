<?php

declare(strict_types=1);

namespace Digitalku\Modules\ImportExport\Import;

use Illuminate\Support\Facades\Gate;

/** Importers registered by modules and apps. */
class ImporterRegistry
{
    /** @var array<string, Importer|class-string<Importer>> */
    private array $importers = [];

    /** @param  Importer|class-string<Importer>  $importer */
    public function add(Importer|string $importer, ?string $key = null): self
    {
        $key ??= $importer instanceof Importer ? $importer->key() : app($importer)->key();
        $this->importers[$key] = $importer;

        return $this;
    }

    public function remove(string $key): self
    {
        unset($this->importers[$key]);

        return $this;
    }

    public function get(string $key): ?Importer
    {
        $importer = $this->importers[$key] ?? null;

        return is_string($importer) ? app($importer) : $importer;
    }

    /** @return list<Importer> importers the current user may use */
    public function available(): array
    {
        $out = [];
        foreach (array_keys($this->importers) as $key) {
            $importer = $this->get($key);
            if ($importer !== null && $this->allows($importer)) {
                $out[] = $importer;
            }
        }
        usort($out, fn (Importer $a, Importer $b) => strcmp($a->label(), $b->label()));

        return $out;
    }

    public function allows(Importer $importer): bool
    {
        return Gate::allows('import-export.imports.create') && ($importer->permission() === null || Gate::allows($importer->permission()));
    }
}
