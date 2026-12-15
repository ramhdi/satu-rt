<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

class HealthController extends Controller
{
    /**
     * Health
     *
     * Checks the dependencies this service needs: the database and the internal OCR service.
     * Returns 200 when everything is up, 503 otherwise. Never exposes error details.
     */
    public function __invoke(): JsonResponse
    {
        $checks = [
            'database' => $this->database(),
            'ocr' => $this->ocr(),
        ];

        $ok = ! in_array('down', $checks, true);

        return response()->json([
            'status' => $ok ? 'ok' : 'degraded',
            'checks' => $checks,
        ], $ok ? 200 : 503);
    }

    private function database(): string
    {
        try {
            DB::select('select 1');

            return 'up';
        } catch (Throwable) {
            return 'down';
        }
    }

    private function ocr(): string
    {
        try {
            $url = rtrim((string) config('services.ocr.url'), '/').'/health';

            return Http::timeout(2)->get($url)->successful() ? 'up' : 'down';
        } catch (Throwable) {
            return 'down';
        }
    }
}
