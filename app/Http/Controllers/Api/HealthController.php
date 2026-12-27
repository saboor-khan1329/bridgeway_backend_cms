<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class HealthController extends Controller
{
    /** Reports only whether each dependency answers, never why it failed. */
    public function __invoke(): JsonResponse
    {
        $checks = [
            'database' => $this->passes(fn () => DB::select('select 1') !== []),
            'cache' => $this->passes(function () {
                $key = 'health:'.Str::random(8);
                Cache::put($key, 'ok', 10);

                return Cache::pull($key) === 'ok';
            }),
        ];
        $healthy = ! in_array(false, $checks, true);

        return response()
            ->json(['status' => $healthy ? 'ok' : 'error', 'checks' => $checks], $healthy ? 200 : 503)
            ->header('Cache-Control', 'no-store');
    }

    private function passes(callable $check): bool
    {
        try {
            return (bool) $check();
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }
}
