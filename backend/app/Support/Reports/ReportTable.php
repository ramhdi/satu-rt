<?php

namespace App\Support\Reports;

/** One table of a report: the same data feeds the PDF (a Blade view) and the Excel sheet. */
final readonly class ReportTable
{
    /**
     * @param  list<string>  $columns
     * @param  list<list<int|float|string|null>>  $rows
     * @param  list<int|float|string|null>|null  $footer  a totals row
     */
    public function __construct(
        public string $title,
        public array $columns,
        public array $rows,
        public ?array $footer = null,
    ) {}
}
