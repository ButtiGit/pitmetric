<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

final class OperationalReadinessController extends Controller
{
    public function __invoke(): JsonResponse
    {
        try {
            DB::select('SELECT 1');
            Cache::get('pitmetric:operations:readiness');
        } catch (Throwable) {
            return response()->json(['status' => 'unavailable'], 503, ['Cache-Control' => 'no-store, private']);
        }

        return response()->json(['status' => 'ok'], 200, ['Cache-Control' => 'no-store, private']);
    }
}
