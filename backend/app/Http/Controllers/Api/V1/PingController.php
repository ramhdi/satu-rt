<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class PingController extends Controller
{
    /**
     * Ping
     *
     * Cheap liveness check with no dependencies. The mobile app uses it to tell
     * "server reachable" apart from "no connectivity".
     */
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'app' => 'satu-rt',
            'message' => 'pong',
            'time' => now()->toIso8601String(),
        ]);
    }
}
