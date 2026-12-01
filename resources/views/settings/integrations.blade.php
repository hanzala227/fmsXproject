<x-layout>
    <div style="padding: 24px; max-width: 1300px; margin: 0 auto;" x-data="tenantIntegrations()">

        {{-- Page Header --}}
        <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 24px; flex-wrap: wrap; gap: 16px;">
            <div>
                <div style="display: flex; align-items: center; gap: 10px;">
                    <div style="width: 40px; height: 40px; border-radius: 10px; background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%); display: flex; align-items: center; justify-content: center; color: #fff; box-shadow: 0 4px 10px rgba(2, 132, 199, 0.25);">
                        <i class="fa fa-plug" style="font-size: 20px;"></i>
                    </div>
                    <div>
                        <h1 style="font-size: 22px; font-weight: 700; color: #0f172a; margin: 0; letter-spacing: -0.02em;">
                            Integrations & API Management
                        </h1>
                        <p style="font-size: 13px; color: #64748b; margin: 3px 0 0;">
                            Manage API keys, carrier tracking endpoints, and autonomous webhook listeners for <strong>{{ $company->name }}</strong>
                        </p>
                    </div>
                </div>
            </div>

            <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                <button type="button" @click="testPing" :disabled="pinging"
                        style="height: 36px; padding: 0 16px; background: #0284c7; color: #fff; border: none; border-radius: 6px; font-size: 12px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; box-shadow: 0 2px 4px rgba(2,132,199,0.3); transition: background 0.15s ease;"
                        onmouseover="this.style.background='#0369a1'" onmouseout="this.style.background='#0284c7'">
                    <i class="fa fa-paper-plane" :class="pinging ? 'fa-spin' : ''"></i>
                    <span x-text="pinging ? 'Sending Probe...' : 'Send Test Webhook Ping'"></span>
                </button>
            </div>
        </div>

        {{-- Flash Alerts --}}
        @if(session('success'))
        <div style="margin-bottom: 20px; padding: 12px 16px; background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 8px; color: #065f46; font-size: 13px; display: flex; align-items: center; justify-content: space-between;">
            <div style="display: flex; align-items: center; gap: 8px;">
                <i class="fa fa-check-circle" style="font-size: 16px; color: #10b981;"></i>
                <span>{{ session('success') }}</span>
            </div>
            <button onclick="this.parentElement.remove()" style="background: none; border: none; color: #065f46; cursor: pointer;"><i class="fa fa-times"></i></button>
        </div>
        @endif

        {{-- Live Probe Notification Banner --}}
        <div x-show="pingResult" x-cloak style="margin-bottom: 20px; padding: 12px 16px; border-radius: 8px; font-size: 13px; display: flex; align-items: center; justify-content: space-between;"
             :style="pingResult && pingResult.success ? 'background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46;' : 'background: #fef2f2; border: 1px solid #fecaca; color: #991b1b;'">
            <div style="display: flex; align-items: center; gap: 10px;">
                <i class="fa" :class="pingResult && pingResult.success ? 'fa-check-circle' : 'fa-exclamation-triangle'" style="font-size: 18px;"></i>
                <div>
                    <strong x-text="pingResult && pingResult.success ? 'Webhook Ingestion Active & Verified' : 'Probe Error'"></strong>
                    <span x-text="pingResult ? ' — ' + pingResult.message + ' (' + pingResult.duration_ms + ' ms latency)' : ''" style="margin-left: 4px;"></span>
                </div>
            </div>
            <button @click="pingResult = null" style="background: none; border: none; font-size: 14px; cursor: pointer; color: inherit;"><i class="fa fa-times"></i></button>
        </div>

        {{-- 4 Metric KPI Cards --}}
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-bottom: 28px;">
            <div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 18px 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.04);">
                <div style="font-size: 11px; font-weight: 700; color: #64748b; text-transform: uppercase;">Total API Requests</div>
                <div style="font-size: 26px; font-weight: 800; color: #0f172a; margin-top: 6px;">{{ number_format($kpis['total_calls']) }}</div>
                <div style="font-size: 11px; color: #64748b; margin-top: 4px;">Telemetry & webhook sync events</div>
            </div>

            <div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 18px 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.04);">
                <div style="font-size: 11px; font-weight: 700; color: #64748b; text-transform: uppercase;">HTTP 2xx Success</div>
                <div style="font-size: 26px; font-weight: 800; color: #10b981; margin-top: 6px;">{{ number_format($kpis['success_calls']) }}</div>
                <div style="font-size: 11px; color: #059669; margin-top: 4px; font-weight: 600;"><i class="fa fa-check"></i> Healthy API responses</div>
            </div>

            <div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 18px 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.04);">
                <div style="font-size: 11px; font-weight: 700; color: #64748b; text-transform: uppercase;">Average Latency</div>
                <div style="font-size: 26px; font-weight: 800; color: #6366f1; margin-top: 6px;">{{ $kpis['avg_latency'] }} <span style="font-size: 14px; font-weight: 600;">ms</span></div>
                <div style="font-size: 11px; color: #64748b; margin-top: 4px;">Average API round-trip duration</div>
            </div>

            <div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 18px 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.04);">
                <div style="font-size: 11px; font-weight: 700; color: #64748b; text-transform: uppercase;">Tracking Gateway</div>
                <div style="font-size: 24px; font-weight: 800; color: #0ab39c; margin-top: 6px;">Connected</div>
                <div style="font-size: 11px; color: #0ab39c; margin-top: 4px; font-weight: 600;"><i class="fa fa-circle" style="font-size: 8px;"></i> ShipmentBeat Multi-Carrier</div>
            </div>
        </div>

        {{-- Credentials & Webhooks Configuration Grid --}}
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(400px, 1fr)); gap: 20px; margin-bottom: 28px;">
            
            {{-- Box 1: Company API Key --}}
            <div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.04);">
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 14px;">
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <i class="fa fa-key" style="color: #0284c7; font-size: 16px;"></i>
                        <h2 style="font-size: 14px; font-weight: 700; color: #0f172a; margin: 0;">Organization Secret API Key</h2>
                    </div>
                    <span style="font-size: 10px; font-weight: 700; background: #ecfdf5; color: #059669; padding: 2px 8px; border-radius: 9999px;">ACTIVE</span>
                </div>
                <p style="font-size: 12px; color: #64748b; margin: 0 0 14px;">
                    Use this secret key to authenticate your ERP external integrations, custom scripts, and third-party accounting bridges.
                </p>

                <div style="background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 8px; padding: 10px 14px; display: flex; align-items: center; justify-content: space-between; margin-bottom: 14px; font-family: monospace; font-size: 13px;">
                    <span x-text="showKey ? apiKey : maskedKey" style="letter-spacing: 0.5px; color: #1e293b;"></span>
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <button type="button" @click="showKey = !showKey" style="background: none; border: none; color: #64748b; cursor: pointer; padding: 4px;" :title="showKey ? 'Hide key' : 'Show key'">
                            <i class="fa" :class="showKey ? 'fa-eye-slash' : 'fa-eye'"></i>
                        </button>
                        <button type="button" @click="copyApiKey" style="background: none; border: none; color: #0284c7; cursor: pointer; padding: 4px;" title="Copy to clipboard">
                            <i class="fa" :class="keyCopied ? 'fa-check text-green-600' : 'fa-copy'"></i>
                        </button>
                    </div>
                </div>

                <div style="display: flex; justify-content: flex-end;">
                    <form method="POST" action="{{ route('settings.integrations.regenerate-key') }}" onsubmit="return confirm('Rotating your API Key will invalidate the current key immediately. Are you sure?');">
                        @csrf
                        <button type="submit" style="font-size: 12px; color: #ef4444; background: none; border: none; cursor: pointer; font-weight: 600; display: inline-flex; align-items: center; gap: 4px;">
                            <i class="fa fa-refresh"></i> Rotate / Regenerate Key
                        </button>
                    </form>
                </div>
            </div>

            {{-- Box 2: Public Webhook Ingestion URL --}}
            <div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.04);">
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 14px;">
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <i class="fa fa-link" style="color: #0ab39c; font-size: 16px;"></i>
                        <h2 style="font-size: 14px; font-weight: 700; color: #0f172a; margin: 0;">Webhook Ingestion URL</h2>
                    </div>
                    <span style="font-size: 10px; font-weight: 700; background: #dcfce7; color: #166534; padding: 2px 8px; border-radius: 9999px;">LISTENING</span>
                </div>
                <p style="font-size: 12px; color: #64748b; margin: 0 0 14px;">
                    Configure this URL inside carrier portals or external webhooks to stream container milestones and shipping events directly into your shipments.
                </p>

                <div style="background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 8px; padding: 10px 14px; display: flex; align-items: center; justify-content: space-between; margin-bottom: 14px; font-family: monospace; font-size: 12px;">
                    <span style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 80%;">{{ $webhookUrl }}</span>
                    <button type="button" @click="copyWebhook" style="background: none; border: none; color: #0ab39c; cursor: pointer; padding: 4px;" title="Copy to clipboard">
                        <i class="fa" :class="webhookCopied ? 'fa-check text-green-600' : 'fa-copy'"></i>
                    </button>
                </div>

                <div style="font-size: 11px; color: #64748b; display: flex; align-items: center; justify-content: space-between;">
                    <span><i class="fa fa-shield" style="color: #6366f1;"></i> Verification Header: <code>X-ShipmentBeat-Signature</code></span>
                    <span style="color: #10b981; font-weight: 600;"><i class="fa fa-check-circle"></i> SSL Secured</span>
                </div>
            </div>

        </div>

        {{-- Telemetry Activity Table --}}
        <div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.04);">
            <div style="padding: 16px 20px; border-bottom: 1px solid #e2e8f0; display: flex; align-items: center; justify-content: space-between;">
                <div>
                    <h3 style="font-size: 14px; font-weight: 700; color: #0f172a; margin: 0 0 2px;">
                        <i class="fa fa-history" style="color: #0284c7; margin-right: 6px;"></i> Recent Integration Telemetry Logs
                    </h3>
                    <span style="font-size: 11px; color: #64748b;">Live record of incoming webhook events and carrier synchronization calls</span>
                </div>
            </div>

            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; font-size: 12px; text-align: left;">
                    <thead>
                        <tr style="background: #f8fafc; border-bottom: 1px solid #e2e8f0; color: #64748b; font-weight: 600; text-transform: uppercase; font-size: 10px; letter-spacing: 0.5px;">
                            <th style="padding: 10px 16px;">Timestamp</th>
                            <th style="padding: 10px 14px;">Service</th>
                            <th style="padding: 10px 14px;">Method</th>
                            <th style="padding: 10px 14px;">Endpoint</th>
                            <th style="padding: 10px 14px;">Tracking Ref</th>
                            <th style="padding: 10px 14px;">Status</th>
                            <th style="padding: 10px 16px; text-align: right;">Latency</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($logs as $log)
                        <tr style="border-bottom: 1px solid #f1f5f9;">
                            <td style="padding: 10px 16px; color: #64748b; font-family: monospace; font-size: 11px;">
                                {{ $log->created_at ? $log->created_at->format('M d, H:i:s') : 'N/A' }}
                            </td>
                            <td style="padding: 10px 14px;">
                                <span style="font-weight: 600; text-transform: uppercase; font-size: 10px; color: #4338ca; background: #e0e7ff; padding: 2px 6px; border-radius: 4px;">
                                    {{ $log->carrier_code }}
                                </span>
                            </td>
                            <td style="padding: 10px 14px;">
                                <span style="font-weight: 700; font-family: monospace; font-size: 11px; color: {{ $log->method === 'POST' ? '#0284c7' : '#059669' }};">
                                    {{ $log->method }}
                                </span>
                            </td>
                            <td style="padding: 10px 14px; font-family: monospace; font-size: 11px; color: #334155;">
                                {{ Str::limit($log->endpoint, 30) }}
                            </td>
                            <td style="padding: 10px 14px; font-weight: 600; color: #1e293b;">
                                {{ $log->tracking_number ?: 'N/A' }}
                            </td>
                            <td style="padding: 10px 14px;">
                                <span style="font-size: 10px; font-weight: 700; padding: 2px 6px; border-radius: 4px; {{ $log->response_status >= 200 && $log->response_status < 300 ? 'background: #dcfce7; color: #166534;' : 'background: #fee2e2; color: #991b1b;' }}">
                                    {{ $log->response_status ?? '200' }}
                                </span>
                            </td>
                            <td style="padding: 10px 16px; text-align: right; color: #64748b; font-family: monospace; font-size: 11px;">
                                {{ $log->duration_ms ?? 0 }} ms
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="7" style="padding: 32px 16px; text-align: center; color: #94a3b8;">
                                <i class="fa fa-exchange" style="font-size: 24px; margin-bottom: 8px; display: block; opacity: 0.5;"></i>
                                No external API or webhook requests logged yet. Use the "Send Test Webhook Ping" button above to verify connectivity.
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

    </div>

    <script>
    function tenantIntegrations() {
        return {
            apiKey: @json($company->api_key),
            maskedKey: '{{ substr($company->api_key, 0, 8) . "••••••••••••••••" . substr($company->api_key, -4) }}',
            showKey: false,
            keyCopied: false,
            webhookUrl: @json($webhookUrl),
            webhookCopied: false,
            pinging: false,
            pingResult: null,

            copyApiKey() {
                navigator.clipboard.writeText(this.apiKey).then(() => {
                    this.keyCopied = true;
                    setTimeout(() => this.keyCopied = false, 2000);
                });
            },

            copyWebhook() {
                navigator.clipboard.writeText(this.webhookUrl).then(() => {
                    this.webhookCopied = true;
                    setTimeout(() => this.webhookCopied = false, 2000);
                });
            },

            async testPing() {
                this.pinging = true;
                this.pingResult = null;
                try {
                    const res = await fetch('{{ route("settings.integrations.test-ping") }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        }
                    });
                    const data = await res.json();
                    this.pingResult = data;
                } catch (e) {
                    this.pingResult = { success: false, message: e.message, duration_ms: 0 };
                } finally {
                    this.pinging = false;
                }
            }
        };
    }
    </script>
</x-layout>
