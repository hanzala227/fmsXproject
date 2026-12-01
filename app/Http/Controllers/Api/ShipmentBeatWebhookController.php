<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ShipmentTracking;
use App\Models\TrackingEvent;
use App\Services\Tracking\Drivers\ShipmentBeatDriver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ShipmentBeatWebhookController extends Controller
{
    /**
     * Handle incoming webhooks from ShipmentBeat.
     */
    public function handleWebhook(Request $request)
    {
        // Friendly status check when opened in a browser
        if ($request->isMethod('GET')) {
            return response()->json([
                'status' => 'healthy',
                'service' => 'ShipmentBeat Webhook Receiver',
                'message' => 'Endpoint is live and ready to receive POST webhook events.',
                'timestamp' => now()->toIso8601String(),
            ], 200);
        }

        $timestamp = $request->header('X-ShipmentBeat-Timestamp') ?? $request->header('X-Timestamp');
        $signature = $request->header('X-ShipmentBeat-Signature') ?? $request->header('X-Signature');
        $rawPayload = $request->getContent();
        $payload = $request->all();

        // Enforce HMAC-SHA256 signature verification when webhook secret is configured
        $webhookSecret = config('services.shipmentbeat.webhook_secret');

        // PRODUCTION GUARD: If no secret is configured, reject the webhook to prevent open endpoints
        if (empty($webhookSecret)) {
            Log::warning('ShipmentBeat Webhook rejected: SHIPMENTBEAT_WEBHOOK_SECRET is not configured. Set it in .env to enable webhooks.');
            return response()->json([
                'error' => 'Webhook not configured. Set SHIPMENTBEAT_WEBHOOK_SECRET in environment.',
            ], 503);
        }

        if (empty($signature)) {
            Log::warning('ShipmentBeat Webhook rejected: Missing signature header.');
            return response()->json([
                'error' => 'Unauthorized: Missing signature header.',
            ], 401);
        }

        $expectedSignature = hash_hmac('sha256', $rawPayload, $webhookSecret);
        $expectedWithPrefix = 'sha256=' . $expectedSignature;
        $expectedTimestamped = $timestamp ? hash_hmac('sha256', $timestamp . '.' . $rawPayload, $webhookSecret) : null;

        $isValid = hash_equals($expectedSignature, $signature)
            || hash_equals($expectedWithPrefix, $signature)
            || ($expectedTimestamped && hash_equals($expectedTimestamped, $signature));

        if (!$isValid) {
            Log::warning('ShipmentBeat Webhook rejected: Invalid signature verification failed.');
            return response()->json([
                'error' => 'Unauthorized: Invalid signature.',
            ], 401);
        }

        Log::info('ShipmentBeat Webhook Received', [
            'timestamp' => $timestamp,
            'has_signature' => !empty($signature),
            'payload' => $payload,
        ]);

        // Health / verification ping from dashboard
        if (empty($payload) || ($payload['type'] ?? '') === 'ping' || ($payload['event'] ?? '') === 'ping') {
            return response()->json([
                'success' => true,
                'message' => 'ShipmentBeat webhook active and healthy.',
            ], 200);
        }

        // Idempotency: Deduplicate webhook events to prevent replay execution inside timestamp window
        $eventId = $request->header('X-Event-Id') 
            ?? $request->header('X-ShipmentBeat-Event-Id') 
            ?? ($payload['id'] ?? ($payload['eventId'] ?? null));

        if (!$eventId && !empty($rawPayload)) {
            $eventId = 'sb_hash_' . hash('sha256', $rawPayload);
        }

        if ($eventId) {
            $cacheKey = 'shipmentbeat_webhook_event_' . $eventId;
            if (\Illuminate\Support\Facades\Cache::has($cacheKey)) {
                Log::info('ShipmentBeat Webhook deduplicated: Event already processed.', ['event_id' => $eventId]);
                return response()->json([
                    'success' => true,
                    'message' => 'Event already processed (idempotent).',
                    'duplicate' => true,
                ], 200);
            }
            \Illuminate\Support\Facades\Cache::put($cacheKey, true, now()->addHours(24));
        }

        $eventType = $payload['type'] ?? ($payload['event'] ?? null);
        $data = $payload['data'] ?? $payload;

        $trackingNumber = $data['trackingNumber']
            ?? ($data['container_number'] 
            ?? ($data['tracking_number'] 
            ?? ($data['shipment_id'] 
            ?? ($data['bill_of_lading'] 
            ?? null))));

        if ($trackingNumber) {
            $cleanTracking = strtoupper(trim($trackingNumber));
            $trackings = ShipmentTracking::withoutTenant()->where('tracking_number', $cleanTracking)->get();

            $eventDateTime = isset($data['actTime']) 
                ? date('Y-m-d H:i:s', strtotime($data['actTime']))
                : (isset($data['eventTime']) 
                    ? date('Y-m-d H:i:s', strtotime($data['eventTime']))
                    : (isset($payload['createdAt']) ? date('Y-m-d H:i:s', strtotime($payload['createdAt'])) : now()));

            foreach ($trackings as $tracking) {
                $status = $data['trackingStatus'] ?? ($data['status'] ?? $tracking->current_status);
                $eta = isset($data['eta']) ? date('Y-m-d H:i:s', strtotime($data['eta'])) : $tracking->eta;
                $etd = isset($data['etd']) ? date('Y-m-d H:i:s', strtotime($data['etd'])) : $tracking->etd;
                $lifecycle = $data['lifecycleStatus'] ?? '';

                // Recalculate progress from ShipmentBeat status mapping (keeps DB consistent with live API)
                $mapped = ShipmentBeatDriver::mapStatusAndProgress($status, $lifecycle, $etd, $eta);

                $tracking->update([
                    'current_status'      => $mapped['status'],
                    'status_description'  => $data['reason'] ?? ($data['status_description'] ?? $tracking->status_description),
                    'progress_percentage' => $mapped['progress'],
                    'eta'                 => $eta,
                    'etd'                 => $etd,
                    'vessel_name'         => $data['vessel_name'] ?? ($data['vessel'] ?? $tracking->vessel_name),
                    'voyage_no'           => $data['voyage_no'] ?? ($data['voyage'] ?? $tracking->voyage_no),
                    'last_polled_at'      => now(),
                    'raw_payload'         => $payload,
                ]);

                // Record milestone event if available and not duplicate
                $webhookEventId = $payload['id'] ?? ('sb_evt_' . md5($eventType . $eventDateTime . ($data['location'] ?? '')));
                $existingEvent = TrackingEvent::where('shipment_tracking_id', $tracking->id)
                    ->where(function ($q) use ($webhookEventId, $eventDateTime, $eventType) {
                        $q->where('event_id', $webhookEventId)
                          ->orWhere(function ($sq) use ($eventDateTime, $eventType) {
                              $sq->where('event_date_time', $eventDateTime)
                                 ->where('event_type', $eventType ?? 'STATUS_UPDATE');
                          });
                    })
                    ->first();

                if (!$existingEvent) {
                    TrackingEvent::create([
                        'shipment_tracking_id' => $tracking->id,
                        'event_id' => $webhookEventId,
                        'event_type' => $eventType ?? 'STATUS_UPDATE',
                        'event_classifier' => 'ACT',
                        'event_code' => strtoupper(substr($mapped['status'], 0, 10)),
                        'event_date_time' => $eventDateTime,
                        'title' => ucfirst(str_replace(['shipment.', '_'], ['', ' '], $eventType ?? 'Update')),
                        'description' => $data['reason'] ?? "Carrier milestone logged: {$mapped['status']}",
                        'location_name' => $data['location'] ?? ($data['route']['destination'] ?? null),
                        'is_current' => true,
                        'is_manual' => false,
                    ]);
                }
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Webhook received and processed.',
        ], 200);
    }
}
