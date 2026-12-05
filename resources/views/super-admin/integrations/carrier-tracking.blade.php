@extends('super-admin.layout')

@push('styles')
<style>
    .ct-page { padding: 16px 20px 100px; max-width: 1200px; margin: 0 auto; }
    .ct-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; margin-bottom: 14px; }
    .ct-title { font-size: 15px; font-weight: 600; color: #1e293b; margin: 0 0 3px; display: flex; align-items: center; gap: 6px; }
    .ct-title i { color: #405189; font-size: 13px; }
    .ct-sub { margin: 0; font-size: 10px; color: #64748b; line-height: 1.55; max-width: 760px; }

    .ct-btn { display: inline-flex; align-items: center; justify-content: center; gap: 5px; height: 28px; padding: 0 12px; font-size: 10px; font-weight: 600; border-radius: 3px; text-decoration: none; cursor: pointer; border: 1px solid transparent; white-space: nowrap; transition: all .15s; }
    .ct-btn i { font-size: 10px; }
    .ct-btn-outline { background: #fff; border-color: #cbd5e1; color: #475569; }
    .ct-btn-outline:hover { background: #f8fafc; border-color: #94a3b8; color: #1e293b; }
    .ct-btn-ghost { background: #eff6ff; border-color: #bfdbfe; color: #1d4ed8; }
    .ct-btn-ghost:hover { background: #dbeafe; border-color: #93c5fd; }
    .ct-btn-primary { background: #0ab39c; color: #fff; }
    .ct-btn-primary:hover { background: #099c88; }
    .ct-btn-primary:disabled { opacity: .65; cursor: not-allowed; }
    .ct-btn-danger { height: 24px; padding: 0 10px; font-size: 9px; font-weight: 700; background: #fee2e2; border-color: #fecaca; color: #991b1b; }
    .ct-btn-danger:hover { background: #fecaca; }

    .ct-tabs { display: flex; gap: 18px; border-bottom: 1px solid #e2e8f0; margin-bottom: 14px; overflow-x: auto; }
    .ct-tab { text-decoration: none; padding: 0 2px 8px; font-size: 11px; font-weight: 500; color: #64748b; border-bottom: 2px solid transparent; white-space: nowrap; transition: color .15s, border-color .15s; }
    .ct-tab:hover { color: #405189; border-bottom-color: #cbd5e1; }
    .ct-tab.is-active { color: #0ab39c; border-bottom-color: #0ab39c; font-weight: 600; }

    .ct-alert { margin-bottom: 12px; padding: 9px 12px; background: #dcfce7; border: 1px solid #bbf7d0; border-radius: 4px; color: #166534; font-size: 11px; display: flex; align-items: center; gap: 7px; }
    .ct-alert i { font-size: 12px; }

    .ct-carrier-bar { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 14px; padding-bottom: 12px; border-bottom: 1px solid #e2e8f0; }
    .ct-carrier-btn { display: inline-flex; align-items: center; gap: 7px; height: 30px; padding: 0 12px; border: 1px solid #cbd5e1; border-radius: 4px; background: #fff; color: #475569; font-size: 11px; cursor: pointer; transition: all .15s; }
    .ct-carrier-btn:hover { border-color: #94a3b8; color: #1e293b; background: #f8fafc; }
    .ct-carrier-btn.is-active { background: #405189; border-color: #405189; color: #fff; font-weight: 600; box-shadow: 0 1px 3px rgba(64,81,137,.35); }
    .ct-carrier-tag { font-size: 8px; font-weight: 700; letter-spacing: .5px; padding: 2px 5px; border-radius: 3px; background: #eef1f5; color: #64748b; }
    .ct-carrier-btn.is-active .ct-carrier-tag { background: rgba(255,255,255,.22); color: #fff; }

    .ct-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; margin-bottom: 14px; overflow: hidden; }
    .ct-card-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; padding: 11px 16px; border-bottom: 1px solid #e2e8f0; background: #f8fafc; }
    .ct-card-title { margin: 0 0 2px; font-size: 12px; font-weight: 600; color: #1e293b; display: flex; align-items: center; gap: 6px; }
    .ct-card-title i { font-size: 11px; color: #405189; }
    .ct-card-sub { font-size: 10px; color: #64748b; }
    .ct-card-sub a { color: #3b82f6; text-decoration: none; }
    .ct-card-sub a:hover { text-decoration: underline; }
    .ct-card-actions { display: flex; align-items: center; gap: 8px; }

    .ct-status { font-size: 8.5px; font-weight: 700; letter-spacing: .6px; padding: 3px 8px; border-radius: 9px; text-transform: uppercase; }
    .ct-status.is-on { background: #dcfce7; color: #166534; }
    .ct-status.is-off { background: #fee2e2; color: #991b1b; }

    .ct-form { padding: 16px; }
    .ct-webhook { display: flex; align-items: center; flex-wrap: wrap; gap: 6px; margin-bottom: 14px; padding: 10px 12px; background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 4px; font-size: 10px; line-height: 1.6; color: #166534; }
    .ct-webhook code { background: #dcfce7; padding: 2px 6px; border-radius: 3px; font-size: 10px; color: #14532d; }
    .ct-webhook .ct-webhook-note { color: #15803d; margin-left: 2px; }

    .ct-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px; }
    .ct-field { min-width: 0; }
    .ct-label { display: block; font-size: 10px; font-weight: 600; color: #475569; margin-bottom: 4px; }
    .ct-label .req { color: #ef4444; }
    .ct-input { width: 100%; height: 30px; padding: 0 9px; font-size: 11px; color: #1e293b; background: #fff; border: 1px solid #cbd5e1; border-radius: 3px; outline: none; box-sizing: border-box; transition: border-color .15s, box-shadow .15s; }
    .ct-input:focus { border-color: #405189; box-shadow: 0 0 0 2px rgba(64,81,137,.12); }
    .ct-input.is-mono { font-family: monospace; font-size: 10.5px; }

    .ct-form-foot { display: flex; align-items: center; flex-wrap: wrap; gap: 18px; margin-top: 14px; padding-top: 12px; border-top: 1px solid #f1f5f9; }
    .ct-check { display: inline-flex; align-items: center; gap: 6px; padding: 3px 0; font-size: 10px; font-weight: 500; color: #334155; cursor: pointer; }
    .ct-check input { margin: 0; cursor: pointer; accent-color: #405189; }
    .ct-save { margin-left: auto; }

    .ct-table-wrap { overflow-x: auto; }
    .ct-table { width: 100%; border-collapse: collapse; font-size: 11px; text-align: left; }
    .ct-table thead th { padding: 8px 12px; font-size: 8.5px; font-weight: 700; letter-spacing: .5px; text-transform: uppercase; color: #64748b; background: #f8fafc; border-bottom: 1px solid #e2e8f0; white-space: nowrap; }
    .ct-table tbody td { padding: 8px 12px; border-bottom: 1px solid #f1f5f9; color: #475569; vertical-align: middle; }
    .ct-table tbody tr:last-child td { border-bottom: none; }
    .ct-table tbody tr:hover { background: #f8fafc; }
    .ct-mono { font-family: monospace; font-size: 10px; color: #64748b; }
    .ct-endpoint { font-family: monospace; font-size: 10px; color: #334155; max-width: 280px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .ct-endpoint strong { color: #0284c7; }
    .ct-pill { display: inline-block; padding: 2px 7px; border-radius: 3px; font-size: 9px; font-weight: 700; letter-spacing: .3px; }
    .ct-pill.is-carrier { background: #e0e7ff; color: #3730a3; }
    .ct-pill.is-ok { background: #dcfce7; color: #166534; }
    .ct-pill.is-err { background: #fee2e2; color: #991b1b; }
    .ct-empty { padding: 20px; text-align: center; color: #94a3b8; font-size: 11px; }
    .ct-pager { padding: 10px 16px; border-top: 1px solid #e2e8f0; }

    .ct-modal-card { background: #fff; border-radius: 6px; max-width: 580px; width: 100%; margin: auto; overflow: hidden; box-shadow: 0 25px 50px -12px rgba(0,0,0,.35); position: relative; }
    .ct-modal-head { padding: 11px 16px; border-bottom: 1px solid #e2e8f0; background: #f8fafc; display: flex; align-items: center; justify-content: space-between; }
    .ct-modal-title { margin: 0; font-size: 12px; font-weight: 600; color: #1e293b; display: flex; align-items: center; gap: 6px; }
    .ct-modal-title i { color: #3b82f6; font-size: 11px; }
    .ct-modal-close { background: none; border: none; font-size: 16px; line-height: 1; color: #94a3b8; cursor: pointer; padding: 2px 4px; }
    .ct-modal-close:hover { color: #475569; }
    .ct-modal-body { padding: 16px; }
    .ct-modal-banner { padding: 11px 12px; border-radius: 4px; border: 1px solid; margin-bottom: 12px; font-size: 10px; line-height: 1.6; }
    .ct-modal-banner .ct-modal-banner-title { font-weight: 700; margin-bottom: 3px; font-size: 11px; }
    .ct-stat-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 12px; font-size: 10px; }
    .ct-stat { padding: 8px 10px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 4px; }
    .ct-stat span { display: block; color: #64748b; }
    .ct-stat strong { font-size: 12px; color: #1e293b; }
    .ct-pre-label { font-size: 9px; font-weight: 700; letter-spacing: .5px; text-transform: uppercase; color: #64748b; display: block; margin-bottom: 5px; }
    .ct-pre { background: #0f172a; color: #38bdf8; padding: 10px; border-radius: 4px; font-size: 10px; max-height: 200px; overflow-y: auto; margin: 0; }
    .ct-modal-foot { padding: 10px 16px; border-top: 1px solid #e2e8f0; background: #f8fafc; text-align: right; }

    @media (max-width: 900px) {
        .ct-page { padding: 12px 12px 100px; }
        .ct-head { flex-direction: column; }
        .ct-grid, .ct-stat-grid { grid-template-columns: 1fr; }
        .ct-save { margin-left: 0; width: 100%; }
        .ct-save .ct-btn { width: 100%; }
    }
</style>
@endpush

@section('content')
<div class="ct-page" x-data="carrierTrackingAdmin()">

    <!-- Header -->
    <div class="ct-head">
        <div>
            <h2 class="ct-title">
                <i class="fa fa-ship"></i> Carrier Tracking API Integrations
            </h2>
            <p class="ct-sub">
                Unified ShipmentBeat multi-carrier tracking gateway covering 18 major ocean lines (MSC, Maersk, Hapag-Lloyd, COSCO, ONE, etc.).
            </p>
        </div>
        <div>
            <a href="{{ route('admin.tracking') }}" target="_blank" class="ct-btn ct-btn-outline">
                <i class="fa fa-external-link"></i> Open Admin Tracking Center
            </a>
        </div>
    </div>

    {{-- Sub-Navigation Tabs --}}
    <div class="ct-tabs">
        <a href="{{ route('super-admin.carrier-tracking.index') }}" class="ct-tab is-active">
            <i class="fa fa-ship" style="margin-right: 4px;"></i> Carrier Tracking (ShipmentBeat)
        </a>
        <a href="{{ route('super-admin.ai-settings.index') }}" class="ct-tab">
            <i class="fa fa-microchip" style="margin-right: 4px;"></i> AI Engine API (Gemini)
        </a>
        <a href="{{ route('super-admin.integrations.api-keys') }}" class="ct-tab">
            <i class="fa fa-key" style="margin-right: 4px;"></i> API Keys &amp; Webhooks Console
        </a>
    </div>

    @if(session('success'))
        <div style="display: none;" class="ct-alert">
            <i class="fa fa-check-circle"></i> {{ session('success') }}
        </div>
    @endif

    <!-- Carrier Selection Tabs -->
    <div class="ct-carrier-bar">
        <button type="button"
                @click="activeCarrier = 'shipmentbeat'"
                :class="activeCarrier === 'shipmentbeat' ? 'is-active' : ''"
                class="ct-carrier-btn">
            <i class="fa fa-globe"></i> ShipmentBeat (Unified Multi-Carrier)
            <span class="ct-carrier-tag">PRIMARY</span>
        </button>
    </div>

    <!-- Carrier Config Form Cards -->
    @foreach(['shipmentbeat'] as $code)
        @php
            $c = $carriers[$code] ?? null;
        @endphp
        <div x-show="activeCarrier === '{{ $code }}'" x-cloak class="ct-card">

            <div class="ct-card-head">
                <div>
                    <h3 class="ct-card-title">
                        <i class="fa fa-sliders"></i> {{ $c->name ?? 'ShipmentBeat' }} Configuration
                    </h3>
                    <span class="ct-card-sub">
                        Developer portal &amp; documentation: <a href="https://www.shipmentbeat.com/developers/docs" target="_blank">shipmentbeat.com/developers/docs</a> (18 ocean carriers supported)
                    </span>
                </div>
                <div class="ct-card-actions">
                    <span class="ct-status {{ ($c->is_active ?? true) ? 'is-on' : 'is-off' }}">
                        {{ ($c->is_active ?? true) ? 'Active' : 'Disabled' }}
                    </span>
                    <button type="button"
                            @click="runTestConnection('{{ $code }}')"
                            :disabled="testingCarrier === '{{ $code }}'"
                            class="ct-btn ct-btn-ghost">
                        <i class="fa fa-plug" :class="testingCarrier === '{{ $code }}' ? 'fa-spin' : ''"></i>
                        <span x-text="testingCarrier === '{{ $code }}' ? 'Testing...' : 'Test Connection'"></span>
                    </button>
                </div>
            </div>

            <form action="{{ route('super-admin.carrier-tracking.update') }}" method="POST" class="ct-form">
                @csrf
                <input type="hidden" name="carrier_code" value="{{ $code }}">

                <!-- Live Webhook Notification Banner -->
                <div class="ct-webhook">
                    <strong><i class="fa fa-link"></i> Live Webhook Endpoint:</strong>
                    <code>{{ url('/api/webhooks/shipmentbeat') }}</code>
                    <span class="ct-webhook-note">(Registered in ShipmentBeat Developer Dashboard for automatic event delivery)</span>
                </div>

                <div class="ct-grid">
                    <div class="ct-field">
                        <label class="ct-label">
                            Base API URL <span class="req">*</span>
                        </label>
                        <input type="text"
                               name="base_url"
                               value="{{ old('base_url', $c->base_url ?? 'https://api.shipmentbeat.com') }}"
                               placeholder="https://api.shipmentbeat.com"
                               class="ct-input">
                    </div>

                    <div class="ct-field">
                        <label class="ct-label">
                            Environment
                        </label>
                        <select name="environment" class="ct-input">
                            <option value="production" {{ ($c->environment ?? 'production') === 'production' ? 'selected' : '' }}>Production (Live Carriers)</option>
                            <option value="sandbox" {{ ($c->environment ?? '') === 'sandbox' ? 'selected' : '' }}>Sandbox / Test</option>
                        </select>
                    </div>
                </div>

                <div class="ct-field">
                    <label class="ct-label">
                        ShipmentBeat Live Bearer API Key <span class="req">*</span>
                    </label>
                    <input type="text"
                           name="api_key"
                           value="{{ old('api_key', $c->api_key ?? '') }}"
                           placeholder="sb_live_..."
                           class="ct-input is-mono">
                </div>

                <div class="ct-form-foot">
                    <label class="ct-check">
                        <input type="checkbox" name="is_active" value="1" {{ ($c->is_active ?? true) ? 'checked' : '' }}>
                        Enable Live Tracking Sync
                    </label>

                    <label class="ct-check">
                        <input type="checkbox" name="enable_simulation" value="1" {{ ($c->enable_simulation ?? false) ? 'checked' : '' }}>
                        Allow Fallback Simulation if Carrier Down
                    </label>

                    <div class="ct-save">
                        <button type="submit" class="ct-btn ct-btn-primary">
                            <i class="fa fa-save"></i> Save Configuration
                        </button>
                    </div>
                </div>
            </form>
        </div>
    @endforeach

    <!-- Test Diagnostic Result Modal -->
    <div x-show="showDiagnosticModal" x-cloak
         class="fixed inset-0 z-[999999] flex items-center justify-center p-4"
         style="position: fixed; inset: 0; width: 100vw; height: 100vh; background: rgba(15,23,42,0.65); z-index: 999999; display: flex !important; align-items: center !important; justify-content: center !important; padding: 16px; backdrop-filter: blur(4px);"
         @click.self="showDiagnosticModal = false">
        <div class="ct-modal-card">
            <div class="ct-modal-head">
                <h4 class="ct-modal-title">
                    <i class="fa fa-stethoscope"></i> Connection Diagnostic Result
                </h4>
                <button type="button" @click="showDiagnosticModal = false" class="ct-modal-close">&times;</button>
            </div>
            <div class="ct-modal-body">
                <div :style="diagnosticResult.success ? 'background:#dcfce7; border-color:#86efac; color:#166534;' : 'background:#fee2e2; border-color:#fca5a5; color:#991b1b;'" class="ct-modal-banner">
                    <div class="ct-modal-banner-title" x-text="diagnosticResult.success ? 'Connection Successful!' : 'Connection Warning / Failed'"></div>
                    <div x-text="diagnosticResult.message"></div>
                </div>

                <div class="ct-stat-grid">
                    <div class="ct-stat">
                        <span>HTTP Status:</span>
                        <strong x-text="diagnosticResult.status_code || (diagnosticResult.success ? 200 : 400)"></strong>
                    </div>
                    <div class="ct-stat">
                        <span>Latency:</span>
                        <strong x-text="(diagnosticResult.latency_ms || 0) + ' ms'"></strong>
                    </div>
                </div>

                <div>
                    <span class="ct-pre-label">Response Details:</span>
                    <pre class="ct-pre" x-text="JSON.stringify(diagnosticResult.details || {}, null, 2)"></pre>
                </div>
            </div>
            <div class="ct-modal-foot">
                <button type="button" @click="showDiagnosticModal = false" class="ct-btn ct-btn-primary">Close</button>
            </div>
        </div>
    </div>

    <!-- Carrier API Logs Table -->
    <div class="ct-card">
        <div class="ct-card-head">
            <div>
                <h3 class="ct-card-title">
                    <i class="fa fa-history"></i> Carrier API Request &amp; Audit Logs
                </h3>
                <span class="ct-card-sub">Live record of all DCSA queries made to Hapag-Lloyd, Maersk, and DCSA gateways.</span>
            </div>
            @if($logs->isNotEmpty())
                <form method="POST" action="{{ route('super-admin.carrier-tracking.clear-logs') }}" onsubmit="return confirm('Clear all carrier API logs?');" style="margin: 0;">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="ct-btn ct-btn-danger">
                        <i class="fa fa-trash"></i> Clear Logs
                    </button>
                </form>
            @endif
        </div>

        <div class="ct-table-wrap">
            <table class="ct-table">
                <thead>
                    <tr>
                        <th>Time</th>
                        <th>Carrier</th>
                        <th>Method &amp; Endpoint</th>
                        <th>Tracking No.</th>
                        <th>Status</th>
                        <th>Latency</th>
                        <th>User / Tenant</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($logs as $log)
                        <tr>
                            <td class="ct-mono">{{ $log->created_at->format('Y-m-d H:i:s') }}</td>
                            <td>
                                <span class="ct-pill is-carrier">{{ strtoupper($log->carrier_code) }}</span>
                            </td>
                            <td>
                                <div class="ct-endpoint"><strong>{{ $log->method }}</strong> {{ $log->endpoint }}</div>
                            </td>
                            <td class="ct-mono" style="color: #1e293b; font-weight: 600;">{{ $log->tracking_number ?: '-' }}</td>
                            <td>
                                <span class="ct-pill {{ $log->response_status >= 200 && $log->response_status < 300 ? 'is-ok' : 'is-err' }}">
                                    HTTP {{ $log->response_status }}
                                </span>
                            </td>
                            <td class="ct-mono">{{ $log->duration_ms }} ms</td>
                            <td>{{ $log->user->name ?? 'System' }} {{ $log->company ? '(' . $log->company->name . ')' : '' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="ct-empty">
                                No carrier API transactions recorded yet. Click "Test Connection" or perform a tracking sync to generate logs.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($logs->hasPages())
            <div class="ct-pager">
                {{ $logs->links() }}
            </div>
        @endif
    </div>
</div>

<script>
function carrierTrackingAdmin() {
    return {
        activeCarrier: 'shipmentbeat',
        testingCarrier: null,
        showDiagnosticModal: false,
        diagnosticResult: {},

        runTestConnection(carrierCode) {
            this.testingCarrier = carrierCode;
            var apiKeyInput = document.querySelector('input[name="api_key"]');
            var baseUrlInput = document.querySelector('input[name="base_url"]');
            var payload = {
                carrier_code: carrierCode,
                api_key: apiKeyInput ? apiKeyInput.value.trim() : '',
                base_url: baseUrlInput ? baseUrlInput.value.trim() : ''
            };

            fetch('{{ route("super-admin.carrier-tracking.test") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify(payload)
            })
            .then(res => res.json())
            .then(data => {
                this.diagnosticResult = data;
                this.showDiagnosticModal = true;
            })
            .catch(err => {
                this.diagnosticResult = {
                    success: false,
                    message: err.message || 'Request failed',
                    status_code: 500,
                    latency_ms: 0,
                    details: { error: String(err) }
                };
                this.showDiagnosticModal = true;
            })
            .finally(() => {
                this.testingCarrier = null;
            });
        }
    };
}
</script>
@endsection
