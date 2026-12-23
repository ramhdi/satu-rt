<?php

namespace App\Support\Reports;

/** A finished report, independent of its output format. */
final readonly class ReportData
{
    /**
     * @param  list<ReportTable>  $tables
     * @param  string  $view  Blade view for the PDF; R2 has its own so the official template can replace it (spec §9)
     * @param  bool  $landscape  paper orientation of the PDF
     */
    public function __construct(
        public string $id,
        public string $title,
        public string $subtitle,
        public array $tables,
        public string $view = 'reports.generic',
        public bool $landscape = false,
    ) {}

    public function rowCount(): int
    {
        return array_sum(array_map(fn (ReportTable $t): int => count($t->rows), $this->tables));
    }

    public function fileName(string $extension): string
    {
        return "satu-rt-{$this->id}-".now()->format('Ymd').".{$extension}";
    }
}
