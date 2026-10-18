<?php

namespace App\Http\Controllers\Cron;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

class MaintenanceEmailCronController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $configuredToken = trim((string) AppSetting::value('imports.cron_token', config('siwes.imports.cron_token')));
        $requestToken = (string) $request->query('token', '');

        if ($configuredToken === '') {
            return response()->json([
                'message' => 'Queue cron token is not configured.',
            ], 403);
        }

        if (! hash_equals($configuredToken, $requestToken)) {
            return response()->json([
                'message' => 'Invalid queue cron token.',
            ], 403);
        }

        Artisan::call('queue:work', [
            'connection' => 'database',
            '--queue' => 'maintenance-emails',
            '--stop-when-empty' => true,
            '--max-jobs' => 50,
            '--tries' => 3,
            '--timeout' => 30,
        ]);

        return response()->json([
            'message' => 'Maintenance email queue processed.',
            'output' => trim(Artisan::output()),
        ]);
    }
}
