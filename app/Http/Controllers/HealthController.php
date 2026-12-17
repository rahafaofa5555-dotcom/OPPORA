<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

/*
 * Health check for uptime monitoring (NFR-04). "Up" means the whole app
 * works: the database answers and private CV storage is writable.
 */
class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $checks = [
            'database' => $this->databaseResponds(),
            'storage' => is_dir(storage_path('app/private')) && is_writable(storage_path('app/private')),
        ];

        $healthy = ! in_array(false, $checks, true);

        return response()
            ->json(['status' => $healthy ? 'ok' : 'unavailable', 'checks' => $checks], $healthy ? 200 : 503)
            ->header('Cache-Control', 'no-store');
    }

    private function databaseResponds(): bool
    {
        try {
            DB::select('select 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
