<?php

declare(strict_types=1);

namespace Digitalku\Modules\ImportExport\Import;

use DateTimeInterface;
use Digitalku\Core\Support\Label;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Throwable;

/** One column an importer understands (template header, mapping, cast, rules). */
class ImportColumn
{
    /** @var string|array<string, string>|null */
    private string|array|null $label = null;

    private bool $required = false;

    /** @var list<mixed> */
    private array $rules = [];

    private ?string $example = null;

    /** @var string|array<string, string>|null */
    private string|array|null $hint = null;

    /** @var list<string> */
    private array $aliases = [];

    private string $type = 'text';

    final public function __construct(public readonly string $name) {}

    public static function make(string $name): static
    {
        return new static($name);
    }

    /** @param  string|array<string, string>  $label  text, translation key or per-locale map */
    public function label(string|array $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function required(bool $required = true): static
    {
        $this->required = $required;

        return $this;
    }

    /** @param  string|list<mixed>  $rules  Laravel validation rules for the cast value */
    public function rules(string|array $rules): static
    {
        $this->rules = is_string($rules) ? explode('|', $rules) : $rules;

        return $this;
    }

    public function example(string $example): static
    {
        $this->example = $example;

        return $this;
    }

    /** @param  string|array<string, string>  $hint */
    public function hint(string|array $hint): static
    {
        $this->hint = $hint;

        return $this;
    }

    /**
     * Other header names that map to this column automatically.
     *
     * @param  list<string>  $aliases
     */
    public function aliases(array $aliases): static
    {
        $this->aliases = $aliases;

        return $this;
    }

    /** Comma/semicolon separated values → list. */
    public function list(): static
    {
        $this->type = 'list';

        return $this;
    }

    /** Ya/Tidak, Yes/No, 1/0, true/false → bool. */
    public function boolean(): static
    {
        $this->type = 'boolean';

        return $this;
    }

    /** Excel dates or text dates → Y-m-d. */
    public function date(): static
    {
        $this->type = 'date';

        return $this;
    }

    public function number(): static
    {
        $this->type = 'number';

        return $this;
    }

    public function getLabel(): string
    {
        return $this->label !== null ? Label::from($this->label)->resolve() : Str::headline($this->name);
    }

    public function getHint(): ?string
    {
        return $this->hint !== null ? Label::from($this->hint)->resolve() : null;
    }

    public function isRequired(): bool
    {
        return $this->required;
    }

    public function getExample(): ?string
    {
        return $this->example;
    }

    public function getType(): string
    {
        return $this->type;
    }

    /** @return list<mixed> */
    public function getRules(): array
    {
        return [$this->required ? 'required' : 'nullable', ...$this->rules];
    }

    /** @return list<string> normalised names that match this column */
    public function matchNames(): array
    {
        return array_values(array_unique(array_map(self::normalize(...), [$this->name, $this->getLabel(), ...$this->aliases])));
    }

    public static function normalize(string $value): string
    {
        return Str::of($value)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', '')->toString();
    }

    /** Cell value → typed value (invalid values are kept as text so validation can report them). */
    public function cast(mixed $value): mixed
    {
        if (is_string($value)) {
            $value = trim($value);
        }
        if ($value === '' || $value === null) {
            return $this->type === 'list' ? [] : null;
        }

        return match ($this->type) {
            'list' => array_values(array_filter(array_map('trim', preg_split('/[,;\n]/', (string) $value) ?: []), fn ($v) => $v !== '')),
            'boolean' => match (self::normalize((string) (is_bool($value) ? ($value ? '1' : '0') : $value))) {
                '1', 'ya', 'y', 'yes', 'true', 'aktif', 'active', 'benar' => true,
                '0', 'tidak', 't', 'no', 'n', 'false', 'nonaktif', 'inactive', 'salah' => false,
                default => (string) $value,
            },
            'date' => $this->castDate($value),
            'number' => is_numeric(str_replace(',', '.', (string) $value)) ? (float) str_replace(',', '.', (string) $value) : (string) $value,
            default => $value instanceof DateTimeInterface ? $value->format('Y-m-d') : (is_scalar($value) ? (is_float($value) && floor($value) === $value ? (string) (int) $value : (string) $value) : ''),
        };
    }

    private function castDate(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        $text = (string) $value;
        foreach (['d/m/Y', 'd-m-Y', 'Y-m-d', 'd.m.Y'] as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, $text);
                if ($date !== null && $date->format($format) === $text) {
                    return $date->format('Y-m-d');
                }
            } catch (Throwable) {
            }
        }

        return $text; // validation ("date") reports it
    }
}
