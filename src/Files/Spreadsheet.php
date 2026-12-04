<?php

declare(strict_types=1);

namespace Digitalku\Modules\ImportExport\Files;

use DateTimeInterface;
use Generator;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\CSV\Options as CsvReaderOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\CSV\Options as CsvWriterOptions;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\WriterInterface;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use RuntimeException;

/**
 * Excel (XLSX) and CSV files through openspout, streaming row by row.
 *
 * Text that starts with = + - @ is never written as a formula: XLSX cells are
 * plain text cells and CSV values get a leading apostrophe (CSV injection).
 */
class Spreadsheet
{
    public const FORMATS = ['xlsx', 'csv'];

    /**
     * @param  list<array{name: string, headings: list<string>, rows: iterable<array<int, mixed>>, widths?: list<float>}>  $sheets
     * @return int data rows written (all sheets)
     */
    public function write(string $path, string $format, array $sheets): int
    {
        $writer = $this->writer($format);
        $writer->openToFile($path);
        $bold = (new Style)->setFontBold();
        $count = 0;

        try {
            foreach ($sheets as $i => $sheet) {
                if ($i > 0) {
                    if (! $writer instanceof XlsxWriter) {
                        break; // CSV has one sheet
                    }
                    $writer->addNewSheetAndMakeItCurrent();
                }
                if ($writer instanceof XlsxWriter) {
                    $current = $writer->getCurrentSheet();
                    $current->setName(mb_substr(preg_replace('/[\\\\\/?*\[\]:]/', ' ', $sheet['name']) ?? 'Data', 0, 31));
                    foreach ($sheet['widths'] ?? [] as $col => $width) {
                        $current->setColumnWidth($width, $col + 1);
                    }
                }
                $writer->addRow(new Row(array_map(fn ($h) => new StringCell($this->safeText((string) $h, $format), null), $sheet['headings']), $bold));
                foreach ($sheet['rows'] as $values) {
                    $writer->addRow(new Row(array_map(fn ($v) => $this->cell($v, $format), $values)));
                    $count++;
                }
            }
        } finally {
            $writer->close();
        }

        return $count;
    }

    /**
     * Rows of the first sheet; the first non-empty row is the header row.
     *
     * @return array{headers: list<string>, rows: Generator<int, list<mixed>>} rows are keyed by file line number
     */
    public function read(string $path, string $format): array
    {
        $rows = $this->rows($path, $format);
        $headers = [];
        while ($rows->valid()) {
            $first = $rows->current();
            $rows->next();
            if (array_filter($first, fn ($v) => $v !== null && $v !== '') !== []) {
                $headers = array_map(fn ($v) => trim($this->text($v)), $first);
                break;
            }
        }

        // A fresh generator so callers can foreach it (a started generator cannot be rewound).
        $rest = (function () use ($rows): Generator {
            while ($rows->valid()) {
                yield $rows->key() => $rows->current();
                $rows->next();
            }
        })();

        return ['headers' => $headers, 'rows' => $rest];
    }

    /** @return Generator<int, list<mixed>> line number → values */
    private function rows(string $path, string $format): Generator
    {
        $reader = match ($format) {
            'xlsx' => new XlsxReader,
            'csv' => new CsvReader($this->csvOptions($path)),
            default => throw new RuntimeException("Unsupported format {$format}"),
        };
        $reader->open($path);

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                $line = 0;
                foreach ($sheet->getRowIterator() as $row) {
                    $line++;
                    yield $line => array_map(fn (Cell $c) => $c->getValue(), $row->getCells());
                }
                break; // first sheet only
            }
        } finally {
            $reader->close();
        }
    }

    /** Cell value as text (dates as Y-m-d / Y-m-d H:i). */
    public function text(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            $value instanceof DateTimeInterface => $value->format('H:i:s') === '00:00:00' ? $value->format('Y-m-d') : $value->format('Y-m-d H:i'),
            is_bool($value) => $value ? '1' : '0',
            is_float($value) && floor($value) === $value && abs($value) < 1e15 => (string) (int) $value,
            is_scalar($value) => (string) $value,
            default => '',
        };
    }

    private function writer(string $format): WriterInterface
    {
        return match ($format) {
            'xlsx' => new XlsxWriter,
            'csv' => new CsvWriter(new CsvWriterOptions), // UTF-8 with BOM so Excel shows accents correctly
            default => throw new RuntimeException("Unsupported format {$format}"),
        };
    }

    private function cell(mixed $value, string $format): Cell
    {
        if (is_int($value) || is_float($value) || is_bool($value) || $value === null) {
            return Cell::fromValue($value);
        }
        if ($value instanceof DateTimeInterface) {
            return Cell::fromValue($this->text($value));
        }

        return new StringCell($this->safeText(is_scalar($value) || $value instanceof \Stringable ? (string) $value : '', $format), null);
    }

    private function safeText(string $value, string $format): string
    {
        if ($format === 'csv' && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }

    /** Detect ; or tab separated files (common when Excel saves CSV in Indonesian locale). */
    private function csvOptions(string $path): CsvReaderOptions
    {
        $options = new CsvReaderOptions;
        $handle = fopen($path, 'r');
        $line = $handle !== false ? (string) fgets($handle) : '';
        if ($handle !== false) {
            fclose($handle);
        }
        $counts = [',' => substr_count($line, ','), ';' => substr_count($line, ';'), "\t" => substr_count($line, "\t")];
        arsort($counts);
        $options->FIELD_DELIMITER = (string) array_key_first($counts);

        return $options;
    }
}
