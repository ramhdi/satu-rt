<?php

namespace App\Support\Reports;

use App\Models\Setting;
use Barryvdh\DomPDF\Facade\Pdf;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/** Turns a ReportData into a PDF (bytes) or an Excel file (a temporary file the caller deletes after sending). */
final class ReportRenderer
{
    public function pdf(ReportData $report): string
    {
        return Pdf::loadView($report->view, [
            'report' => $report,
            'setting' => Setting::current(),
            'generatedOn' => now()->translatedFormat('j F Y'),
        ])->setPaper('a4', $report->landscape ? 'landscape' : 'portrait')->output();
    }

    /** @return string path of a temporary file holding the workbook */
    public function xlsx(ReportData $report): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'satu-rt-'); // the extension does not matter: the download names the file

        $writer = new Writer;
        $writer->openToFile($path);

        $first = true;
        foreach ($report->tables as $i => $table) {
            if (! $first) {
                $writer->addNewSheetAndMakeItCurrent();
            }
            $first = false;
            $writer->getCurrentSheet()->setName($this->sheetName($table->title, $i));

            $writer->addRow(Row::fromValues([$report->title]));
            $writer->addRow(Row::fromValues([$report->subtitle]));
            $writer->addRow(Row::fromValues([]));
            $writer->addRow(Row::fromValues($table->columns));
            foreach ($table->rows as $row) {
                $writer->addRow(Row::fromValues($row));
            }
            if ($table->footer !== null) {
                $writer->addRow(Row::fromValues($table->footer));
            }
        }

        $writer->close();

        return $path;
    }

    /** Excel sheet names: at most 31 characters, none of `\ / ? * [ ] :`, unique. */
    private function sheetName(string $title, int $index): string
    {
        $clean = trim((string) preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $title));

        return mb_substr(($index + 1).'. '.$clean, 0, 31);
    }
}
