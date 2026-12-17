<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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
            'storage' => $this->privateStorageWritable(),
        ];

        $healthy = ! in_array(false, $checks, true);

        return response()
            ->json(['status' => $healthy ? 'ok' : 'unavailable', 'checks' => $checks], $healthy ? 200 : 503)
            ->header('Cache-Control', 'no-store');
    }

    /** The private CV disk exists and is writable (false if its root cannot even be created). */
    private function privateStorageWritable(): bool
    {
        try {
            $root = Storage::disk('local')->path('');

            return is_dir($root) && is_writable($root);
        } catch (Throwable) {
            return false;
        }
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
