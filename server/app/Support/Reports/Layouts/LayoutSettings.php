<?php

namespace App\Support\Reports\Layouts;

use App\Support\Reports\Report;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * How somebody wants a report laid out (ADR 0114): which of its columns, in what
 * order and under what headings, sorted how, under what title, and how its PDF,
 * Excel and CSV files are made.
 *
 * Every layout — saved, shared, or the unsaved one being tried out in the URL —
 * is read through {@see from()} against the report it is for, and that is the
 * guarantee the rest of the module leans on: a layout can only ever pick columns
 * the report itself declares. A column the report no longer has, a heading too
 * long, a paper size nobody offers — each is dropped or bounded here, never
 * passed on. Nothing about a layout widens what a report reads; it only chooses
 * from it.
 *
 * The **standard** layout is the report as its author designed it: its own
 * columns, minus the optional extras, in their natural order.
 */
final class LayoutSettings
{
    /** The paper a PDF may be printed on, by key. */
    public const PAPERS = ['a4' => 'A4', 'letter' => 'Letter', 'legal' => 'Legal'];

    public const ORIENTATIONS = ['auto', 'portrait', 'landscape'];

    /** CSV separators, by key — semicolon for spreadsheets set up for a decimal comma. */
    public const DELIMITERS = ['comma' => ',', 'semicolon' => ';', 'tab' => "\t"];

    public const MAX_LABEL = 60;

    public const MAX_TITLE = 100;

    /** An `auto` PDF with more columns than this is printed landscape. */
    private const PORTRAIT_COLUMNS = 6;

    /** What a PDF carries unless the layout says otherwise. */
    private const PDF = [
        'paper' => 'a4',
        'orientation' => 'auto',
        'letterhead' => true,
        'filters' => true,
        'summary' => true,
        'charts' => false,
        'row_numbers' => true,
        'page_numbers' => true,
        'signature' => false,
    ];

    /** A UTF-8 byte-order mark by default, so Excel opens "Peñaflor" as written. */
    private const CSV = [
        'delimiter' => 'comma',
        'bom' => true,
    ];

    /** The workbook's second sheet: what the report is, its filters and totals. */
    private const EXCEL = [
        'about_sheet' => true,
    ];

    /**
     * @param  list<array{key: string, label: string|null}>  $columns  A null label is the report's own.
     * @param  array{key: string, direction: 'asc'|'desc'}|null  $sort  Null keeps the report's own order.
     * @param  array<string, string|bool>  $pdf
     * @param  array<string, string|bool>  $csv
     * @param  array<string, bool>  $excel
     */
    private function __construct(
        public readonly array $columns,
        public readonly ?array $sort,
        public readonly string $title,
        public readonly array $pdf,
        public readonly array $csv,
        public readonly array $excel,
    ) {}

    /** The report as its author laid it out. */
    public static function standard(Report $report): self
    {
        return new self(
            array_map(fn (array $column): array => ['key' => $column['key'], 'label' => null], self::standardColumns($report)),
            null,
            '',
            self::PDF,
            self::CSV,
            self::EXCEL,
        );
    }

    /**
     * The report's own columns — what it shows before anybody chooses, never its
     * optional extras. What the assistant and the AI read is cut to these, so an
     * extra a layout may add (an email, a phone number) never reaches a model.
     *
     * @return list<array<string, mixed>>
     */
    public static function standardColumns(Report $report): array
    {
        return array_values(array_filter(
            $report->columns(),
            fn (array $column): bool => ! ($column['optional'] ?? false),
        ));
    }

    /**
     * A layout read against its report. Anything unusable falls back to the
     * standard layout's choice: no usable column at all means the standard ones.
     */
    public static function from(Report $report, mixed $settings): self
    {
        $standard = self::standard($report);

        if (! is_array($settings)) {
            return $standard;
        }

        $available = collect($report->columns())->keyBy('key');
        $columns = [];

        foreach (is_array($settings['columns'] ?? null) ? $settings['columns'] : [] as $column) {
            $key = is_array($column) ? ($column['key'] ?? null) : $column;

            if (! is_string($key) || ! $available->has($key) || isset($columns[$key])) {
                continue;
            }

            $own = (string) $available[$key]['label'];
            $label = self::clean(is_array($column) ? ($column['label'] ?? null) : null, self::MAX_LABEL);

            $columns[$key] = ['key' => $key, 'label' => $label === '' || $label === $own ? null : $label];
        }

        $columns = $columns === [] ? $standard->columns : array_values($columns);

        return new self(
            $columns,
            self::sort($settings['sort'] ?? null, array_column($columns, 'key')),
            self::clean($settings['title'] ?? null, self::MAX_TITLE),
            self::options($settings['pdf'] ?? null, self::PDF, [
                'paper' => array_keys(self::PAPERS),
                'orientation' => self::ORIENTATIONS,
            ]),
            self::options($settings['csv'] ?? null, self::CSV, ['delimiter' => array_keys(self::DELIMITERS)]),
            self::options($settings['excel'] ?? null, self::EXCEL),
        );
    }

    /**
     * The layout as stored and as the workspace edits it.
     *
     * @return array{columns: list<array{key: string, label: string|null}>, sort: array{key: string, direction: string}|null, title: string, pdf: array<string, string|bool>, csv: array<string, string|bool>, excel: array<string, bool>}
     */
    public function toArray(): array
    {
        return [
            'columns' => $this->columns,
            'sort' => $this->sort,
            'title' => $this->title,
            'pdf' => $this->pdf,
            'csv' => $this->csv,
            'excel' => $this->excel,
        ];
    }

    public function equals(self $other): bool
    {
        return $this->toArray() === $other->toArray();
    }

    /**
     * The chosen columns, in order, as the report defines them — under the
     * layout's heading where it gave one.
     *
     * @return list<array<string, mixed>>
     */
    public function columns(Report $report): array
    {
        $definitions = collect($report->columns())->keyBy('key');

        return array_map(fn (array $column): array => [
            ...$definitions[$column['key']],
            'label' => $column['label'] ?? $definitions[$column['key']]['label'],
        ], $this->columns);
    }

    /**
     * The report's rows as this layout presents them: sorted, and cut to the
     * chosen columns in their order. Totals and charts are worked out before
     * this, from every row, so a layout never changes a figure.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    public function arrange(Report $report, Collection $rows): Collection
    {
        if ($this->sort !== null) {
            $type = collect($report->columns())->firstWhere('key', $this->sort['key'])['type'] ?? 'text';
            $rows = $rows->sort($this->comparator($this->sort['key'], $type, $this->sort['direction']));
        }

        $keys = array_column($this->columns, 'key');

        return $rows
            ->map(function (array $row) use ($keys): array {
                $cells = [];

                foreach ($keys as $key) {
                    $cells[$key] = $row[$key] ?? '';
                }

                return $cells;
            })
            ->values();
    }

    /** The heading printed on the files: the layout's title, else the report's name. */
    public function title(Report $report): string
    {
        return $this->title !== '' ? $this->title : $report->name();
    }

    /** `portrait` or `landscape`: an `auto` layout turns once its columns outgrow a portrait page. */
    public function orientation(): string
    {
        $orientation = (string) $this->pdf['orientation'];

        if ($orientation !== 'auto') {
            return $orientation;
        }

        return count($this->columns) > self::PORTRAIT_COLUMNS ? 'landscape' : 'portrait';
    }

    public function delimiter(): string
    {
        return self::DELIMITERS[$this->csv['delimiter']];
    }

    /**
     * Orders two rows by one column. Blanks and dashes go last whichever way it
     * runs, so "no date yet" never heads a list sorted by date.
     *
     * @return \Closure(array<string, mixed>, array<string, mixed>): int
     */
    private function comparator(string $key, string $type, string $direction): \Closure
    {
        $sign = $direction === 'desc' ? -1 : 1;

        return function (array $a, array $b) use ($key, $type, $sign): int {
            $left = $a[$key] ?? '';
            $right = $b[$key] ?? '';
            $leftBlank = self::blank($left);
            $rightBlank = self::blank($right);

            if ($leftBlank || $rightBlank) {
                return $leftBlank <=> $rightBlank;
            }

            if ($type === 'number' && is_numeric($left) && is_numeric($right)) {
                return $sign * ((float) $left <=> (float) $right);
            }

            return $sign * strnatcasecmp((string) $left, (string) $right);
        };
    }

    private static function blank(mixed $value): bool
    {
        return $value === null || $value === '' || $value === '—';
    }

    /**
     * @param  list<string>  $keys  The columns a layout may sort by: its own.
     * @return array{key: string, direction: 'asc'|'desc'}|null
     */
    private static function sort(mixed $sort, array $keys): ?array
    {
        if (! is_array($sort) || ! in_array($sort['key'] ?? null, $keys, true)) {
            return null;
        }

        return [
            'key' => $sort['key'],
            'direction' => ($sort['direction'] ?? 'asc') === 'desc' ? 'desc' : 'asc',
        ];
    }

    /**
     * A group of file options: each one the layout gave that has the default's
     * type — and, for a choice, is one of its choices — else the default.
     *
     * @param  array<string, string|bool>  $defaults
     * @param  array<string, list<string>>  $choices
     * @return array<string, string|bool>
     */
    private static function options(mixed $given, array $defaults, array $choices = []): array
    {
        $options = $defaults;

        if (! is_array($given)) {
            return $options;
        }

        foreach ($defaults as $key => $default) {
            $value = $given[$key] ?? null;

            if (is_bool($default) && is_bool($value)) {
                $options[$key] = $value;
            } elseif (is_string($default) && in_array($value, $choices[$key] ?? [], true)) {
                $options[$key] = $value;
            }
        }

        return $options;
    }

    /** One bounded line of text: no control characters, single spaces. */
    private static function clean(mixed $value, int $limit): string
    {
        if (! is_string($value)) {
            return '';
        }

        $value = (string) preg_replace('/[\p{C}]+/u', ' ', $value);
        $value = trim((string) preg_replace('/\s+/u', ' ', $value));

        return Str::limit($value, $limit, '');
    }
}
