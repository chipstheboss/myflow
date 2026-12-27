<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Throwable;

/** Read by the deployment: does this version answer, with its database and its queue? It says nothing more to visitors. */
class HealthController
{
    public function __invoke(): JsonResponse
    {
        try {
            DB::select('select 1 from migrations limit 1');
            Redis::connection()->command('ping');
        } catch (Throwable $e) {
            Log::error('Unhealthy', ['error' => $e::class]);

            return response()->json(['status' => 'error', 'release' => config('myflow.release')], 503);
        }

        return response()->json(['status' => 'ok', 'release' => config('myflow.release')]);
    }
}
