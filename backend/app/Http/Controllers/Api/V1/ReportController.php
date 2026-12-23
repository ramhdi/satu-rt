<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Documents\DocumentChecklist;
use App\Support\Reports\Builders\ResidentList;
use App\Support\Reports\Dashboard;
use App\Support\Reports\ReportCatalog;
use App\Support\Reports\ReportRenderer;
use App\Support\Reports\ResidentFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Dashboard numbers and printable reports (spec §9).
 *
 * @tags Reports
 */
class ReportController extends Controller
{
    use Concerns;

    /**
     * Dashboard
     *
     * Tiles, breakdowns, this month's movements and the documents to chase, all for active residents.
     */
    public function dashboard(): JsonResponse
    {
        return response()->json(['data' => (new Dashboard)->compute()]);
    }

    /**
     * Download a report
     *
     * `id`: `r1` Rekap penduduk, `r2` Mutasi bulanan (`month=YYYY-MM`), `r3` Daftar KK, `r4` Warga per rumah,
     * `r5` Daftar (`list=voters|under_5|elderly|not_living_here|documents|custom`, `key` for documents,
     * `include_nik=1`, and the resident filters). `format=pdf|xlsx`. Every export is written to the audit log.
     */
    public function show(Request $request, string $id, ReportCatalog $catalog, ReportRenderer $renderer): Response|BinaryFileResponse
    {
        Gate::authorize('export-reports');

        $params = $request->validate([
            'format' => ['required', 'in:pdf,xlsx'],
            'month' => ['nullable', 'date_format:Y-m'],
            'list' => ['nullable', 'in:'.implode(',', array_keys(ResidentList::LISTS))],
            'key' => ['nullable', 'in:'.implode(',', DocumentChecklist::KEYS)],
            'include_nik' => ['nullable', 'boolean'],
            ...ResidentFilter::RULES,
        ]);
        $format = $params['format'];
        unset($params['format']);

        $report = $catalog->build($id, $params);

        Audit::record('report_exported', 'report exported', null, [
            'report' => $report->id,
            'format' => $format,
            'rows' => $report->rowCount(),
            'params' => array_diff_key($params, ['search' => 1]), // a name typed into a filter is not logged
        ], $this->actor($request));

        if ($format === 'pdf') {
            return response($renderer->pdf($report), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.$report->fileName('pdf').'"',
                'Cache-Control' => 'no-store',
            ]);
        }

        return response()->download($renderer->xlsx($report), $report->fileName('xlsx'), ['Cache-Control' => 'no-store'])->deleteFileAfterSend();
    }
}
