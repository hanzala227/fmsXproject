<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\SuperAdminAuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Throwable;

class ReleaseManagementController extends Controller
{
    /**
     * Show Releases, Version Changelogs, and Database Migration Status
     */
    public function index()
    {
        $totalMigrations = DB::table('migrations')->count();
        $lastBatch = DB::table('migrations')->max('batch');
        $recentMigrations = DB::table('migrations')->latest('id')->take(8)->get();

        $dbConnected = false;
        $dbLatency = 0;
        try {
            $dbStart = microtime(true);
            DB::select('SELECT 1');
            $dbLatency = round((microtime(true) - $dbStart) * 1000, 1);
            $dbConnected = true;
        } catch (Throwable $e) {
            $dbConnected = false;
        }

        $systemHealth = [
            'database_status' => $dbConnected ? 'HEALTHY' : 'DISCONNECTED',
            'database_latency' => $dbLatency . ' ms',
            'memory_usage' => round(memory_get_usage(true) / 1024 / 1024, 1) . ' MB',
            'peak_memory' => round(memory_get_peak_usage(true) / 1024 / 1024, 1) . ' MB',
            'memory_limit' => ini_get('memory_limit') ?: '512M',
            'storage_status' => is_writable(storage_path()) ? 'WRITABLE' : 'READ-ONLY',
            'disk_free' => function_exists('disk_free_space') ? round(@disk_free_space(storage_path()) / (1024 * 1024 * 1024), 1) . ' GB' : 'Available',
            'cache_driver' => strtoupper(config('cache.default', 'file')),
            'queue_driver' => strtoupper(config('queue.default', 'sync')),
            'environment' => strtoupper(config('app.env', 'production')),
        ];

        $versionInfo = [
            'version' => 'v2.4.0',
            'edition' => 'FreightX SaaS Enterprise Cloud',
            'channel' => 'Stable Production (LTS)',
            'release_date' => 'November 12, 2026',
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'total_migrations' => $totalMigrations,
            'last_migration_batch' => $lastBatch,
        ];

        $changelog = [
            [
                'version' => 'v2.4.0',
                'title' => 'Unified Multi-Carrier Gateway & Universal AI Engine',
                'release_date' => 'Nov 12, 2026',
                'badge' => 'CURRENT RELEASE',
                'badge_color' => '#10b981',
                'highlights' => [
                    'Integrated ShipmentBeat multi-carrier tracking covering 18 major ocean lines (MSC, Maersk, COSCO, Hapag-Lloyd, ONE, Evergreen).',
                    'Universal Google Gemini 3.5 AI Engine configuration with live interactive chat & document parsing tester.',
                    'Central API Keys & Webhook Telemetry Console with real-time probe verification and payload inspection.',
                    'International Multi-Branch Freight Station Management conforming to IATA, UN/LOCODE, and customs regulations.',
                    'Knowledge Base & Freight Forwarding SOP Library replacing legacy placeholders with 6 standard operating procedures.',
                    'Overview snapshot date filtering across all tenant financial and multimodal logistics metrics.'
                ]
            ],
            [
                'version' => 'v2.3.8',
                'title' => 'Dual-Entry Freight Accounting & GL Integrity',
                'release_date' => 'Oct 28, 2026',
                'badge' => 'SECURITY & COMPLIANCE',
                'badge_color' => '#3b82f6',
                'highlights' => [
                    'Automated real-time balance sheet ledger generation with date-range filters.',
                    'Strict chart of accounts validation preventing zero-amount unbalanced journal entries.',
                    'Tenant billing currency auto-conversion based on company base currency settings.',
                    'Multi-branch operational voucher numbering with prefix separation.'
                ]
            ],
            [
                'version' => 'v2.3.0',
                'title' => 'Multimodal Operations & Carrier EDI Ingestion',
                'release_date' => 'Sep 15, 2026',
                'badge' => 'MAJOR FEATURE',
                'badge_color' => '#6366f1',
                'highlights' => [
                    'Ocean, Air, and Land transport modules linked to central freight operations pulse.',
                    'Container seal verification, ISO 6346 equipment check-digit validation.',
                    'Master Air Waybill (MAWB) & House Air Waybill (HAWB) automated documentation.'
                ]
            ],
        ];

        return view('super-admin.system.releases', compact('versionInfo', 'changelog', 'recentMigrations', 'systemHealth'));
    }

    /**
     * System Diagnostics & Health Check API
     */
    public function healthCheck(Request $request)
    {
        if (!$request->wantsJson() && !$request->is('api/*') && auth()->check() && auth()->user()->isSuperAdmin()) {
            return redirect()->route('super-admin.releases.index');
        }

        $dbConnected = false;
        $dbLatency = 0;
        try {
            $dbStart = microtime(true);
            DB::select('SELECT 1');
            $dbLatency = round((microtime(true) - $dbStart) * 1000, 1);
            $dbConnected = true;
        } catch (Throwable $e) {
            $dbConnected = false;
        }

        return response()->json([
            'status' => $dbConnected ? 'ok' : 'error',
            'version' => 'v2.4.0',
            'timestamp' => now()->toIso8601String(),
            'database' => [
                'connected' => $dbConnected,
                'latency_ms' => $dbLatency,
            ],
            'memory' => [
                'usage_mb' => round(memory_get_usage(true) / 1024 / 1024, 1),
                'peak_mb' => round(memory_get_peak_usage(true) / 1024 / 1024, 1),
            ],
            'storage' => [
                'writable' => is_writable(storage_path()),
            ],
            'cache' => [
                'driver' => config('cache.default', 'file'),
            ],
        ], $dbConnected ? 200 : 503);
    }

    /**
     * Non-destructive Cache Flush with SuperAdmin Audit Log
     */
    public function clearCache(Request $request)
    {
        $type = $request->input('type', 'all');

        try {
            switch ($type) {
                case 'config':
                    Artisan::call('config:clear');
                    $msg = 'Configuration cache successfully cleared.';
                    break;
                case 'view':
                    Artisan::call('view:clear');
                    $msg = 'Compiled Blade views cache successfully cleared.';
                    break;
                case 'route':
                    Artisan::call('route:clear');
                    $msg = 'Route cache successfully cleared.';
                    break;
                default:
                    Artisan::call('cache:clear');
                    Artisan::call('view:clear');
                    $msg = 'Application and Blade view caches successfully flushed.';
                    break;
            }

            if (class_exists(SuperAdminAuditLog::class)) {
                SuperAdminAuditLog::log('cache_cleared', 'system', 0, ['cache_type' => $type, 'message' => $msg]);
            }

            return back()->with('success', $msg);
        } catch (Throwable $e) {
            return back()->with('error', 'Failed to clear cache: ' . $e->getMessage());
        }
    }
}
