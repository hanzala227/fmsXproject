<x-layout>
    <div class="page-content" x-data="ediHubModule()">
        <!-- Breadcrumbs -->
        <div class="page-bar mb-3">
            <ul class="page-breadcrumb">
                <li><i class="fa fa-home"></i> <a href="/">Home</a> <i class="fa fa-angle-right"></i></li>
                <li><a href="javascript:void(0);">Operations</a> <i class="fa fa-angle-right"></i></li>
                <li><span style="color: #333; font-weight: 700;">EDI Transmission Center</span></li>
            </ul>
        </div>

        <!-- Header / Banner -->
        <div style="background: linear-gradient(135deg, #1e293b 0%, #0f172a 100%); color: #fff; border-radius: 8px; padding: 20px 24px; margin-bottom: 20px; box-shadow: 0 4px 12px rgba(0,0,0,0.15); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px;">
            <div>
                <div style="display: flex; align-items: center; gap: 10px;">
                    <span style="background: rgba(56, 189, 248, 0.2); color: #38bdf8; border: 1px solid rgba(56, 189, 248, 0.4); border-radius: 6px; padding: 6px 10px; font-size: 18px;">
                        <i class="fa fa-exchange"></i>
                    </span>
                    <h1 style="font-size: 20px; font-weight: 800; margin: 0; color: #fff; letter-spacing: 0.5px;">
                        EDI TRANSMISSION CENTER
                    </h1>
                </div>
                <p style="margin: 6px 0 0 0; color: #94a3b8; font-size: 12px;">
                    Electronic Data Interchange engine for ocean carriers (UN/EDIFACT D96A IFTMIN & D16A VERMAS SOLAS VGM) and air carriers (IATA Cargo-IMP e-AWB FWB/16 & FHL/4).
                </p>
            </div>
            <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                <button type="button" @click="showConnectionModal = true" class="btn-default-gf"
                        style="background: {{ ($activeConnection && !$activeConnection->sandbox_mode && $activeConnection->endpoint_url) ? '#065f46' : '#78350f' }}; color: #fff; border: 1px solid rgba(255,255,255,0.2); display: inline-flex; align-items: center; gap: 6px; cursor: pointer;">
                    <i class="fa fa-plug"></i>
                    @if($activeConnection && !$activeConnection->sandbox_mode && $activeConnection->endpoint_url)
                        API Live ({{ strtoupper($activeConnection->provider) }})
                    @else
                        API Aggregator (Sandbox)
                    @endif
                </button>
                <a href="{{ route('ocean-export.index') }}" class="btn-default-gf" style="background: #334155; color: #f8fafc; border: 1px solid #475569; display: inline-flex; align-items: center; gap: 6px; text-decoration: none;">
                    <i class="fa fa-ship"></i> Ocean Export List
                </a>
                <a href="{{ route('air-export.index') }}" class="btn-default-gf" style="background: #334155; color: #f8fafc; border: 1px solid #475569; display: inline-flex; align-items: center; gap: 6px; text-decoration: none;">
                    <i class="fa fa-plane"></i> Air Export List
                </a>
            </div>
        </div>

        <!-- Format Badges & Info Strip -->
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; margin-bottom: 20px;">
            <div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 12px 16px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                <div style="font-size: 11px; font-weight: 700; color: #2563eb; text-transform: uppercase;"><i class="fa fa-ship"></i> UN/EDIFACT IFTMIN</div>
                <div style="font-size: 12px; font-weight: 600; color: #1e293b; margin-top: 2px;">Shipping Instructions (D96A)</div>
                <div style="font-size: 10px; color: #64748b; margin-top: 4px;">Electronic Booking &amp; B/L SI data for shipping lines.</div>
            </div>
            <div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 12px 16px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                <div style="font-size: 11px; font-weight: 700; color: #059669; text-transform: uppercase;"><i class="fa fa-balance-scale"></i> UN/EDIFACT VERMAS</div>
                <div style="font-size: 12px; font-weight: 600; color: #1e293b; margin-top: 2px;">SOLAS VGM Certified Weight (D16A)</div>
                <div style="font-size: 10px; color: #64748b; margin-top: 4px;">Certified Gross Mass reporting per container.</div>
            </div>
            <div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 12px 16px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                <div style="font-size: 11px; font-weight: 700; color: #0284c7; text-transform: uppercase;"><i class="fa fa-plane"></i> IATA Cargo-IMP FWB/16</div>
                <div style="font-size: 12px; font-weight: 600; color: #1e293b; margin-top: 2px;">Electronic Air Waybill (e-MAWB)</div>
                <div style="font-size: 10px; color: #64748b; margin-top: 4px;">Direct electronic AWB data for airlines.</div>
            </div>
            <div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 12px 16px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                <div style="font-size: 11px; font-weight: 700; color: #7c3aed; text-transform: uppercase;"><i class="fa fa-list-ul"></i> IATA Cargo-IMP FHL/4</div>
                <div style="font-size: 12px; font-weight: 600; color: #1e293b; margin-top: 2px;">Consolidation List (e-HAWB)</div>
                <div style="font-size: 10px; color: #64748b; margin-top: 4px;">House waybill manifest for consolidated flights.</div>
            </div>
        </div>

        <!-- Tab Switcher -->
        <div style="border-bottom: 2px solid #e2e8f0; margin-bottom: 16px; display: flex; gap: 8px;">
            <button type="button" @click="activeTab = 'ocean'" 
                    :style="activeTab === 'ocean' ? 'border-bottom: 3px solid #2563eb; color: #2563eb; font-weight: 700;' : 'color: #64748b; font-weight: 500; border-bottom: 3px solid transparent;'"
                    style="background: none; border-top: none; border-left: none; border-right: none; padding: 10px 18px; font-size: 13px; cursor: pointer; display: flex; align-items: center; gap: 8px; transition: all 0.15s ease;">
                <i class="fa fa-ship"></i> Ocean Export EDI (IFTMIN &amp; VERMAS)
                <span style="background: #eff6ff; color: #1d4ed8; padding: 2px 7px; border-radius: 10px; font-size: 10px; font-weight: 700;">{{ $oceanExports->total() }}</span>
            </button>
            <button type="button" @click="activeTab = 'air'" 
                    :style="activeTab === 'air' ? 'border-bottom: 3px solid #0284c7; color: #0284c7; font-weight: 700;' : 'color: #64748b; font-weight: 500; border-bottom: 3px solid transparent;'"
                    style="background: none; border-top: none; border-left: none; border-right: none; padding: 10px 18px; font-size: 13px; cursor: pointer; display: flex; align-items: center; gap: 8px; transition: all 0.15s ease;">
                <i class="fa fa-plane"></i> Air Export EDI (IATA Cargo-IMP)
                <span style="background: #e0f2fe; color: #0369a1; padding: 2px 7px; border-radius: 10px; font-size: 10px; font-weight: 700;">{{ $airExports->total() }}</span>
            </button>
            <button type="button" @click="activeTab = 'history'" 
                    :style="activeTab === 'history' ? 'border-bottom: 3px solid #059669; color: #059669; font-weight: 700;' : 'color: #64748b; font-weight: 500; border-bottom: 3px solid transparent;'"
                    style="background: none; border-top: none; border-left: none; border-right: none; padding: 10px 18px; font-size: 13px; cursor: pointer; display: flex; align-items: center; gap: 8px; transition: all 0.15s ease;">
                <i class="fa fa-history"></i> Transmission History
                <span style="background: #ecfdf5; color: #047857; padding: 2px 7px; border-radius: 10px; font-size: 10px; font-weight: 700;">{{ $transmissions->count() }}</span>
            </button>
        </div>

        <!-- Ocean Freight Table -->
        <div x-show="activeTab === 'ocean'" style="background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; font-size: 11px;">
                    <thead>
                        <tr style="background: #f8fafc; border-bottom: 1px solid #e2e8f0; color: #475569; text-align: left;">
                            <th style="padding: 10px 14px;">FILE / BOOKING NO</th>
                            <th style="padding: 10px 14px;">MB/L NO</th>
                            <th style="padding: 10px 14px;">CARRIER</th>
                            <th style="padding: 10px 14px;">ROUTING</th>
                            <th style="padding: 10px 14px;">VESSEL / VOYAGE</th>
                            <th style="padding: 10px 14px; text-align: center;">CONTAINERS</th>
                            <th style="padding: 10px 14px; text-align: right;">EDI TRANSMISSION ACTIONS</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($oceanExports as $oe)
                        <tr style="border-bottom: 1px solid #f1f5f9;" onmouseover="this.style.background='#f8fafc'" onmouseout="this.style.background='#fff'">
                            <td style="padding: 10px 14px;">
                                <a href="{{ route('ocean-export.edit', $oe->id) }}" style="font-weight: 700; color: #2563eb; text-decoration: none;">
                                    {{ $oe->file_no ?: 'SI #' . $oe->id }}
                                </a>
                                @if($oe->booking_no)
                                    <div style="color: #64748b; font-size: 10px;">BK: {{ $oe->booking_no }}</div>
                                @endif
                            </td>
                            <td style="padding: 10px 14px; font-weight: 600; color: #334155;">
                                {{ $oe->mbl_no ?: '-' }}
                            </td>
                            <td style="padding: 10px 14px; color: #334155;">
                                {{ $oe->carrier?->name ?: ($oe->carrier?->code ?: 'Standard Line') }}
                            </td>
                            <td style="padding: 10px 14px; color: #475569;">
                                <span>{{ $oe->pol?->code ?: ($oe->pol?->name ?: '-') }}</span>
                                <i class="fa fa-arrow-right" style="font-size: 9px; color: #94a3b8; margin: 0 4px;"></i>
                                <span>{{ $oe->pod?->code ?: ($oe->pod?->name ?: '-') }}</span>
                            </td>
                            <td style="padding: 10px 14px; color: #475569;">
                                <div>{{ $oe->vessel?->name ?: '-' }}</div>
                                @if($oe->voyage)
                                    <div style="font-size: 10px; color: #64748b;">Voy: {{ $oe->voyage }}</div>
                                @endif
                            </td>
                            <td style="padding: 10px 14px; text-align: center;">
                                <span style="background: #f1f5f9; color: #334155; padding: 2px 8px; border-radius: 4px; font-weight: 700; font-size: 10px;">
                                    {{ $oe->containers->count() }} Cont.
                                </span>
                            </td>
                            <td style="padding: 10px 14px; text-align: right;">
                                <div style="display: inline-flex; gap: 6px; align-items: center;">
                                    <!-- Preview IFTMIN -->
                                    <button type="button" @click="openModal('iftmin', {{ $oe->id }})" 
                                            class="btn-default-gf" style="padding: 4px 8px; font-size: 10px; background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; cursor: pointer; display: inline-flex; align-items: center; gap: 4px;">
                                        <i class="fa fa-eye"></i> IFTMIN Preview
                                    </button>
                                    <!-- Download IFTMIN -->
                                    <a href="{{ route('edi.ocean-export.iftmin.download', $oe->id) }}" 
                                       class="btn-default-gf" style="padding: 4px 8px; font-size: 10px; background: #2563eb; color: #fff; border: 1px solid #1d4ed8; text-decoration: none; display: inline-flex; align-items: center; gap: 4px;">
                                        <i class="fa fa-download"></i> .edi (SI)
                                    </a>
                                    <!-- Preview VERMAS (SOLAS) -->
                                    <button type="button" @click="openModal('vermas', {{ $oe->id }})" 
                                            class="btn-default-gf" style="padding: 4px 8px; font-size: 10px; background: #f0fdf4; color: #166534; border: 1px solid #bbf7d0; cursor: pointer; display: inline-flex; align-items: center; gap: 4px;">
                                        <i class="fa fa-balance-scale"></i> SOLAS VGM
                                    </button>
                                    <!-- Transmit IFTMIN -->
                                    <button type="button" @click="transmitEdi('/edi/ocean-export/{{ $oe->id }}/iftmin/transmit', 'IFTMIN')"
                                            class="btn-default-gf" style="padding: 4px 8px; font-size: 10px; background: #0f766e; color: #fff; border: 1px solid #115e59; cursor: pointer; display: inline-flex; align-items: center; gap: 4px;">
                                        <i class="fa fa-paper-plane"></i> Send SI
                                    </button>
                                    <!-- Transmit VERMAS -->
                                    <button type="button" @click="transmitEdi('/edi/ocean-export/{{ $oe->id }}/vermas/transmit', 'VERMAS')"
                                            class="btn-default-gf" style="padding: 4px 8px; font-size: 10px; background: #047857; color: #fff; border: 1px solid #065f46; cursor: pointer; display: inline-flex; align-items: center; gap: 4px;">
                                        <i class="fa fa-paper-plane"></i> Send VGM
                                    </button>
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="7" style="text-align: center; padding: 30px; color: #94a3b8;">
                                No ocean export shipments available for EDI generation.
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($oceanExports->hasPages())
                <div style="padding: 12px 16px; border-top: 1px solid #e2e8f0;">
                    {{ $oceanExports->links() }}
                </div>
            @endif
        </div>

        <!-- Air Freight Table -->
        <div x-show="activeTab === 'air'" style="background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; font-size: 11px;">
                    <thead>
                        <tr style="background: #f8fafc; border-bottom: 1px solid #e2e8f0; color: #475569; text-align: left;">
                            <th style="padding: 10px 14px;">FILE / MAWB NO</th>
                            <th style="padding: 10px 14px;">CARRIER</th>
                            <th style="padding: 10px 14px;">FLIGHT NO</th>
                            <th style="padding: 10px 14px;">ROUTING</th>
                            <th style="padding: 10px 14px; text-align: center;">PIECES / WEIGHT</th>
                            <th style="padding: 10px 14px; text-align: right;">IATA CARGO-IMP TRANSMISSION</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($airExports as $ae)
                        <tr style="border-bottom: 1px solid #f1f5f9;" onmouseover="this.style.background='#f8fafc'" onmouseout="this.style.background='#fff'">
                            <td style="padding: 10px 14px;">
                                <a href="{{ route('air-export.create', ['id' => $ae->id]) }}" style="font-weight: 700; color: #0284c7; text-decoration: none;">
                                    {{ $ae->file_no ?: 'AE #' . $ae->id }}
                                </a>
                                @if($ae->mawb_no)
                                    <div style="color: #64748b; font-size: 10px;">MAWB: {{ $ae->mawb_no }}</div>
                                @endif
                            </td>
                            <td style="padding: 10px 14px; color: #334155;">
                                {{ $ae->carrier?->name ?: ($ae->carrier?->code ?: 'Airline') }}
                            </td>
                            <td style="padding: 10px 14px; font-weight: 600; color: #334155;">
                                {{ $ae->flight_no ?: '-' }}
                            </td>
                            <td style="padding: 10px 14px; color: #475569;">
                                <span>{{ $ae->depPort?->code ?: ($ae->depPort?->name ?: '-') }}</span>
                                <i class="fa fa-arrow-right" style="font-size: 9px; color: #94a3b8; margin: 0 4px;"></i>
                                <span>{{ $ae->dstPort?->code ?: ($ae->dstPort?->name ?: '-') }}</span>
                            </td>
                            <td style="padding: 10px 14px; text-align: center;">
                                <span style="background: #f1f5f9; color: #334155; padding: 2px 8px; border-radius: 4px; font-weight: 600; font-size: 10px;">
                                    {{ $ae->pkg_qty ?: 0 }} pcs / {{ number_format((float) $ae->gross_weight, 1) }} kg
                                </span>
                            </td>
                            <td style="padding: 10px 14px; text-align: right;">
                                <div style="display: inline-flex; gap: 6px; align-items: center;">
                                    <!-- Download FWB -->
                                    <a href="{{ route('edi.air-export.fwb.download', $ae->id) }}" 
                                       class="btn-default-gf" style="padding: 4px 8px; font-size: 10px; background: #0284c7; color: #fff; border: 1px solid #0369a1; text-decoration: none; display: inline-flex; align-items: center; gap: 4px;">
                                        <i class="fa fa-download"></i> e-MAWB (FWB/16)
                                    </a>
                                    <!-- Download FHL -->
                                    <a href="{{ route('edi.air-export.fhl.download', $ae->id) }}" 
                                       class="btn-default-gf" style="padding: 4px 8px; font-size: 10px; background: #7c3aed; color: #fff; border: 1px solid #6d28d9; text-decoration: none; display: inline-flex; align-items: center; gap: 4px;">
                                        <i class="fa fa-download"></i> e-HAWB (FHL/4)
                                    </a>
                                    <!-- Transmit FWB -->
                                    <button type="button" @click="transmitEdi('/edi/air-export/{{ $ae->id }}/fwb/transmit', 'FWB')"
                                            class="btn-default-gf" style="padding: 4px 8px; font-size: 10px; background: #0f766e; color: #fff; border: 1px solid #115e59; cursor: pointer; display: inline-flex; align-items: center; gap: 4px;">
                                        <i class="fa fa-paper-plane"></i> Send FWB
                                    </button>
                                    <!-- Transmit FHL -->
                                    <button type="button" @click="transmitEdi('/edi/air-export/{{ $ae->id }}/fhl/transmit', 'FHL')"
                                            class="btn-default-gf" style="padding: 4px 8px; font-size: 10px; background: #6d28d9; color: #fff; border: 1px solid #5b21b6; cursor: pointer; display: inline-flex; align-items: center; gap: 4px;">
                                        <i class="fa fa-paper-plane"></i> Send FHL
                                    </button>
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="6" style="text-align: center; padding: 30px; color: #94a3b8;">
                                No air export shipments available for EDI generation.
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($airExports->hasPages())
                <div style="padding: 12px 16px; border-top: 1px solid #e2e8f0;">
                    {{ $airExports->links() }}
                </div>
            @endif
        </div>

        <!-- Transmission History Table -->
        <div x-show="activeTab === 'history'" style="background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; font-size: 11px;">
                    <thead>
                        <tr style="background: #f8fafc; border-bottom: 1px solid #e2e8f0; color: #475569; text-align: left;">
                            <th style="padding: 10px 14px;">DATE</th>
                            <th style="padding: 10px 14px;">TYPE</th>
                            <th style="padding: 10px 14px;">CONTROL REF</th>
                            <th style="padding: 10px 14px;">CARRIER</th>
                            <th style="padding: 10px 14px;">EXT. TX ID</th>
                            <th style="padding: 10px 14px;">STATUS</th>
                            <th style="padding: 10px 14px;">ACK / ERROR</th>
                            <th style="padding: 10px 14px; text-align: right;">ACTION</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($transmissions as $tx)
                        <tr style="border-bottom: 1px solid #f1f5f9;">
                            <td style="padding: 10px 14px; color: #475569;">{{ $tx->created_at?->format('Y-m-d H:i') }}</td>
                            <td style="padding: 10px 14px; font-weight: 700; color: #1e293b;">{{ $tx->message_type }}</td>
                            <td style="padding: 10px 14px;"><code>{{ $tx->control_reference }}</code></td>
                            <td style="padding: 10px 14px;">{{ $tx->carrier_scac }}</td>
                            <td style="padding: 10px 14px; color: #64748b;">{{ $tx->external_transaction_id ?: '-' }}</td>
                            <td style="padding: 10px 14px;">
                                @php
                                    $badgeStyle = match($tx->status) {
                                        'ACKNOWLEDGED', 'DELIVERED' => 'background:#dcfce7;color:#166534;',
                                        'TRANSMITTED', 'QUEUED'     => 'background:#dbeafe;color:#1d4ed8;',
                                        'FAILED'                    => 'background:#fee2e2;color:#991b1b;',
                                        default                     => 'background:#f1f5f9;color:#475569;',
                                    };
                                @endphp
                                <span style="{{ $badgeStyle }} padding: 2px 8px; border-radius: 10px; font-size: 10px; font-weight: 700;">{{ $tx->status }}</span>
                            </td>
                            <td style="padding: 10px 14px; max-width: 240px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: {{ $tx->error_message ? '#b91c1c' : '#64748b' }};" title="{{ $tx->error_message ?: $tx->ack_code }}">
                                {{ $tx->error_message ?: ($tx->ack_code ?: '-') }}
                            </td>
                            <td style="padding: 10px 14px; text-align: right;">
                                @if(in_array($tx->status, ['FAILED', 'QUEUED']))
                                    <button type="button" @click="retryTransmission({{ $tx->id }})" class="btn-default-gf" style="padding: 4px 8px; font-size: 10px; background: #fff7ed; color: #c2410c; border: 1px solid #fed7aa; cursor: pointer;">
                                        <i class="fa fa-refresh"></i> Retry
                                    </button>
                                @else
                                    <span style="color: #94a3b8; font-size: 10px;">-</span>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="8" style="text-align: center; padding: 30px; color: #94a3b8;">No EDI transmissions logged yet.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- API Aggregator Connection Settings Modal -->
        <div x-show="showConnectionModal" class="modal-overlay" style="display:none; position: fixed; inset: 0; background: rgba(0,0,0,0.6); z-index: 99999; display: flex; align-items: center; justify-content: center;" x-cloak>
            <div style="max-width: 640px; width: 92%; background: #fff; border-radius: 8px; overflow: hidden; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.3);">
                <div style="background: #1e293b; color: #fff; padding: 12px 18px; display: flex; align-items: center; justify-content: space-between;">
                    <span style="font-size: 13px; font-weight: 700;"><i class="fa fa-plug" style="color:#38bdf8;"></i> Paid EDI API Aggregator Connection</span>
                    <button type="button" @click="showConnectionModal = false" style="background: none; border: none; color: #94a3b8; font-size: 20px; cursor: pointer;">&times;</button>
                </div>
                <div style="padding: 16px; display: grid; grid-template-columns: 1fr 1fr; gap: 12px; font-size: 12px; max-height: 75vh; overflow-y: auto;">
                    <div>
                        <label style="font-weight: 600; display: block; margin-bottom: 4px;">Aggregator Provider</label>
                        <select x-model="connForm.provider" style="width: 100%; padding: 6px 8px; border: 1px solid #cbd5e1; border-radius: 4px;">
                            @foreach(config('edi.providers', []) as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label style="font-weight: 600; display: block; margin-bottom: 4px;">Auth Type</label>
                        <select x-model="connForm.auth_type" style="width: 100%; padding: 6px 8px; border: 1px solid #cbd5e1; border-radius: 4px;">
                            <option value="bearer">Bearer Token</option>
                            <option value="api_key_header">API Key Header</option>
                            <option value="basic">Basic Auth</option>
                        </select>
                    </div>
                    <div style="grid-column: span 2;">
                        <label style="font-weight: 600; display: block; margin-bottom: 4px;">API Endpoint URL</label>
                        <input type="url" x-model="connForm.endpoint_url" placeholder="https://api.edi-aggregator.com/v1/transmissions" style="width: 100%; padding: 6px 8px; border: 1px solid #cbd5e1; border-radius: 4px;">
                    </div>
                    <div>
                        <label style="font-weight: 600; display: block; margin-bottom: 4px;">API Key / Token</label>
                        <input type="password" x-model="connForm.api_key" placeholder="{{ $activeConnection?->api_key ? '•••••••• (saved)' : 'Enter API key' }}" style="width: 100%; padding: 6px 8px; border: 1px solid #cbd5e1; border-radius: 4px;">
                    </div>
                    <div>
                        <label style="font-weight: 600; display: block; margin-bottom: 4px;">API Secret (optional)</label>
                        <input type="password" x-model="connForm.api_secret" placeholder="{{ $activeConnection?->api_secret ? '•••••••• (saved)' : 'Optional secret' }}" style="width: 100%; padding: 6px 8px; border: 1px solid #cbd5e1; border-radius: 4px;">
                    </div>
                    <div>
                        <label style="font-weight: 600; display: block; margin-bottom: 4px;">UNB Sender ID</label>
                        <input type="text" x-model="connForm.sender_id" placeholder="e.g. FREIGHTX01" style="width: 100%; padding: 6px 8px; border: 1px solid #cbd5e1; border-radius: 4px;">
                    </div>
                    <div>
                        <label style="font-weight: 600; display: block; margin-bottom: 4px;">Webhook Secret (HMAC-SHA256)</label>
                        <input type="password" x-model="connForm.webhook_secret" placeholder="{{ $activeConnection?->webhook_secret ? '•••••••• (saved)' : 'Webhook signing secret' }}" style="width: 100%; padding: 6px 8px; border: 1px solid #cbd5e1; border-radius: 4px;">
                    </div>
                    <div style="grid-column: span 2; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 4px; padding: 8px 10px; font-size: 11px; color: #475569;">
                        <strong>Inbound Webhook URL:</strong> <code x-text="window.location.origin + '/api/webhooks/edi/' + connForm.provider"></code>
                    </div>
                    <div style="grid-column: span 2; display: flex; gap: 16px; align-items: center;">
                        <label style="display: inline-flex; align-items: center; gap: 6px; cursor: pointer;">
                            <input type="checkbox" x-model="connForm.sandbox_mode"> Sandbox Mode (simulate locally)
                        </label>
                        <label style="display: inline-flex; align-items: center; gap: 6px; cursor: pointer;">
                            <input type="checkbox" x-model="connForm.is_active"> Active
                        </label>
                    </div>
                </div>
                <div style="padding: 10px 16px; background: #f8fafc; border-top: 1px solid #e2e8f0; display: flex; justify-content: flex-end; gap: 8px;">
                    <button type="button" class="btn-default-gf" @click="showConnectionModal = false">Cancel</button>
                    <button type="button" class="btn-freightx" @click="saveConnection" style="padding: 6px 14px;">Save Connection</button>
                </div>
            </div>
        </div>

        <!-- Global EDI Preview Modal -->
        <div x-show="showModal" class="modal-overlay" style="display:none; position: fixed; inset: 0; background: rgba(0,0,0,0.6); z-index: 99999; display: flex; align-items: center; justify-content: center;" x-cloak>
            <div style="max-width: 850px; width: 92%; background: #fff; border-radius: 8px; overflow: hidden; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.3); display: flex; flex-direction: column;">
                <div style="background: #1e293b; color: #fff; padding: 12px 18px; display: flex; align-items: center; justify-content: space-between;">
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <i class="fa fa-exchange" style="color: #38bdf8;"></i>
                        <span style="font-size: 13px; font-weight: 700; letter-spacing: 0.5px;" x-text="currentType === 'iftmin' ? 'UN/EDIFACT D96A IFTMIN (SHIPPING INSTRUCTIONS)' : 'UN/EDIFACT D16A VERMAS (SOLAS VGM CERTIFIED WEIGHT)'"></span>
                    </div>
                    <button type="button" @click="showModal = false" style="background: none; border: none; color: #94a3b8; font-size: 20px; cursor: pointer;">&times;</button>
                </div>

                <div style="padding: 16px; max-height: 70vh; overflow-y: auto;">
                    <!-- Metadata Strip -->
                    <div x-show="previewData" style="display: flex; gap: 14px; background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 6px; padding: 8px 12px; font-size: 11px; color: #166534; margin-bottom: 12px; flex-wrap: wrap;">
                        <div><strong>Message:</strong> <span x-text="previewData?.message_type"></span></div>
                        <div><strong>Control Ref:</strong> <code x-text="previewData?.control_ref" style="font-size: 10px; background: #dcfce7; padding: 1px 4px; border-radius: 3px;"></code></div>
                        <div><strong>Segments:</strong> <span x-text="previewData?.segment_count"></span></div>
                        <div><strong>Target File:</strong> <span x-text="previewData?.file_name"></span></div>
                    </div>

                    <!-- Loading -->
                    <div x-show="loading" style="text-align: center; padding: 40px; color: #64748b;">
                        <i class="fa fa-spinner fa-spin" style="font-size: 28px; color: #2563eb;"></i>
                        <p style="margin-top: 10px; font-size: 12px;">Compiling standard UN/EDIFACT segments...</p>
                    </div>

                    <!-- Raw EDI Output -->
                    <div x-show="!loading && previewData">
                        <pre style="background: #0f172a; color: #38bdf8; font-family: 'Courier New', Courier, monospace; font-size: 11px; line-height: 1.5; padding: 14px; border-radius: 6px; max-height: 380px; overflow-y: auto; white-space: pre-wrap; word-break: break-all; border: 1px solid #1e293b;" x-text="previewData?.raw_edi"></pre>
                    </div>
                </div>

                <div style="padding: 10px 16px; background: #f8fafc; border-top: 1px solid #e2e8f0; display: flex; align-items: center; justify-content: space-between;">
                    <button type="button" class="btn-default-gf" @click="showModal = false">Close</button>
                    <div style="display: flex; gap: 8px;">
                        <button type="button" @click="copyEdi" class="btn-default-gf" style="display: inline-flex; align-items: center; gap: 5px;">
                            <i class="fa fa-copy"></i> Copy EDI
                        </button>
                        <a :href="downloadUrl" class="btn-freightx" style="display: inline-flex; align-items: center; gap: 5px; text-decoration: none; padding: 6px 14px;">
                            <i class="fa fa-download"></i> Download .edi
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        function ediHubModule() {
            return {
                activeTab: 'ocean',
                showModal: false,
                showConnectionModal: false,
                currentType: 'iftmin',
                currentShipmentId: null,
                loading: false,
                previewData: null,
                downloadUrl: '#',
                connForm: {
                    provider: @json($activeConnection?->provider ?? 'aggregator_api'),
                    auth_type: @json($activeConnection?->auth_type ?? 'bearer'),
                    endpoint_url: @json($activeConnection?->endpoint_url ?? ''),
                    sender_id: @json($activeConnection?->sender_id ?? ''),
                    api_key: '',
                    api_secret: '',
                    webhook_secret: '',
                    sandbox_mode: @json($activeConnection ? (bool) $activeConnection->sandbox_mode : true),
                    is_active: @json($activeConnection ? (bool) $activeConnection->is_active : true),
                },

                openModal(type, shipmentId) {
                    this.currentType = type;
                    this.currentShipmentId = shipmentId;
                    this.previewData = null;
                    this.showModal = true;
                    this.fetchPreview();
                },

                fetchPreview() {
                    this.loading = true;
                    let url = this.currentType === 'iftmin'
                        ? `/edi/ocean-export/${this.currentShipmentId}/iftmin/preview`
                        : `/edi/ocean-export/${this.currentShipmentId}/vermas/preview`;

                    this.downloadUrl = this.currentType === 'iftmin'
                        ? `/edi/ocean-export/${this.currentShipmentId}/iftmin/download`
                        : `/edi/ocean-export/${this.currentShipmentId}/vermas/download`;

                    fetch(url, { headers: { 'Accept': 'application/json' } })
                        .then(r => r.json())
                        .then(data => {
                            this.loading = false;
                            if (data.success) {
                                this.previewData = data;
                            } else {
                                alert(data.message || 'Error generating EDI');
                            }
                        })
                        .catch(() => {
                            this.loading = false;
                            alert('Network or server error generating EDI preview.');
                        });
                },

                copyEdi() {
                    if (!this.previewData || !this.previewData.raw_edi) return;
                    navigator.clipboard.writeText(this.previewData.raw_edi).then(() => {
                        alert('EDI message copied to clipboard!');
                    });
                },

                transmitEdi(url, msgType) {
                    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                    fetch(url, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrf
                        },
                        body: JSON.stringify({ protocol: 'API' })
                    })
                    .then(async r => {
                        const data = await r.json();
                        if (!r.ok || !data.success) {
                            alert((data.errors && data.errors.join('\n')) || data.message || `Failed to transmit ${msgType}`);
                            return;
                        }
                        alert(data.message || `${msgType} queued for transmission.`);
                        window.location.reload();
                    })
                    .catch(() => alert('Network error while transmitting EDI.'));
                },

                retryTransmission(id) {
                    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                    fetch(`/edi/transmissions/${id}/retry`, {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }
                    })
                    .then(r => r.json())
                    .then(data => {
                        alert(data.message || 'Retry queued.');
                        window.location.reload();
                    })
                    .catch(() => alert('Network error while retrying transmission.'));
                },

                saveConnection() {
                    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                    fetch('/edi/connections', {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrf
                        },
                        body: JSON.stringify(this.connForm)
                    })
                    .then(async r => {
                        const data = await r.json();
                        if (!r.ok || !data.success) {
                            alert(data.message || 'Failed to save EDI connection.');
                            return;
                        }
                        alert(data.message || 'Saved!');
                        window.location.reload();
                    })
                    .catch(() => alert('Network error saving EDI connection.'));
                }
            }
        }
    </script>
</x-layout>
