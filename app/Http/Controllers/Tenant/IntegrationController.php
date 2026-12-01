<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\AiSetting;
use App\Models\CarrierApiConfig;
use App\Models\CarrierApiLog;
use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Throwable;

class IntegrationController extends Controller
{
    /**
     * Display tenant integrations and API keys console.
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        if (!$user || !$user->company_id) {
            abort(403, 'Unauthorized access to company integrations.');
        }
        $company = $user->company;

        if (!$company) {
            abort(404, 'Company not found.');
        }

        if (empty($company->api_key)) {
            $company->api_key = 'fms_' . Str::random(32);
            $company->save();
        }

        $shipmentBeat = CarrierApiConfig::where('carrier_code', 'shipmentbeat')->first();
        $aiSetting = AiSetting::current();

        $logs = CarrierApiLog::where('company_id', $company->id)
            ->latest('created_at')
            ->take(15)
            ->get();

        $kpis = [
            'total_calls' => CarrierApiLog::where('company_id', $company->id)->count(),
            'success_calls' => CarrierApiLog::where('company_id', $company->id)->whereBetween('response_status', [200, 299])->count(),
            'failed_calls' => CarrierApiLog::where('company_id', $company->id)->where('response_status', '>=', 400)->count(),
            'avg_latency' => round((float) (CarrierApiLog::where('company_id', $company->id)->avg('duration_ms') ?? 0), 0),
        ];

        $webhookUrl = url('/api/webhooks/shipmentbeat');

        return view('settings.integrations', compact('company', 'shipmentBeat', 'aiSetting', 'logs', 'kpis', 'webhookUrl'));
    }

    /**
     * Test local webhook ping dispatch for tenant.
     */
    public function testPing(Request $request)
    {
        $user = Auth::user();
        if (!$user || !$user->company_id) {
            abort(403, 'Unauthorized access to company integrations.');
        }
        $company = $user->company;
        if (!$company) {
            abort(404, 'Company not found.');
        }
        $startTime = microtime(true);

        $payload = [
            'event' => 'ping',
            'type' => 'TENANT_INTEGRATION_CHECK',
            'timestamp' => now()->toIso8601String(),
            'company_id' => $company->id,
            'company_code' => $company->code,
            'data' => [
                'message' => 'Tenant API connectivity probe from ' . $company->name,
            ],
        ];

        try {
            $subRequest = Request::create(
                '/api/webhooks/shipmentbeat',
                'POST',
                [],
                [],
                [],
                [
                    'CONTENT_TYPE' => 'application/json',
                    'HTTP_X_SHIPMENTBEAT_TIMESTAMP' => (string) time(),
                    'HTTP_X_SHIPMENTBEAT_SIGNATURE' => 'sha256=' . hash_hmac('sha256', json_encode($payload), 'probe_secret'),
                ],
                json_encode($payload)
            );

            $webhookController = app(\App\Http\Controllers\Api\ShipmentBeatWebhookController::class);
            $response = $webhookController->handleWebhook($subRequest);
            $durationMs = round((microtime(true) - $startTime) * 1000);

            // Log ping event
            CarrierApiLog::create([
                'carrier_code' => 'shipmentbeat',
                'endpoint' => '/api/webhooks/shipmentbeat',
                'method' => 'POST',
                'tracking_number' => 'TENANT-PROBE-' . $company->code,
                'request_payload' => $payload,
                'response_status' => $response->getStatusCode(),
                'response_payload' => json_decode($response->getContent(), true),
                'duration_ms' => $durationMs,
                'company_id' => $company->id,
                'user_id' => $user->id,
            ]);

            return response()->json([
                'success' => $response->getStatusCode() === 200,
                'status_code' => $response->getStatusCode(),
                'duration_ms' => $durationMs,
                'message' => 'Integration endpoint reachable and verified (HTTP ' . $response->getStatusCode() . ')',
            ]);
        } catch (Throwable $e) {
            $durationMs = round((microtime(true) - $startTime) * 1000);
            return response()->json([
                'success' => false,
                'status_code' => 500,
                'duration_ms' => $durationMs,
                'message' => 'Probe failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Regenerate tenant API key.
     */
    public function regenerateKey(Request $request)
    {
        $user = Auth::user();
        if (!$user || !$user->company_id) {
            abort(403, 'Unauthorized access to company integrations.');
        }
        $company = $user->company;
        if (!$company) {
            abort(404, 'Company not found.');
        }

        $company->api_key = 'fms_' . Str::random(32);
        $company->save();

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'api_key' => $company->api_key,
                'message' => 'API Key successfully rotated.',
            ]);
        }

        return back()->with('success', 'API Key successfully regenerated and rotated.');
    }
}
