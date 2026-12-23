<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

class CronController extends Controller
{
    public function run(Request $request): JsonResponse
    {
        $configured = (string) config('app.cron_token');
        $provided = (string) ($request->bearerToken() ?: $request->header('X-Cron-Token', ''));

        if ($configured === '' || $provided === '' || ! hash_equals($configured, $provided)) {
            logger()->warning('Cron: tentative avec token invalide', ['ip' => $request->ip()]);
            abort(403);
        }

        Artisan::call('schedule:run');
        $scheduleOutput = Artisan::output();

        Artisan::call('queue:work', [
            '--stop-when-empty' => true,
            '--max-time' => 50,
        ]);
        $queueOutput = Artisan::output();

        return response()->json([
            'ok' => true,
            'time' => now()->toDateTimeString(),
            'schedule' => $scheduleOutput,
            'queue' => $queueOutput,
        ]);
    }
}
