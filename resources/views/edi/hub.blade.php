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
            <div style="display: flex; gap: 10px;">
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
                currentType: 'iftmin',
                currentShipmentId: null,
                loading: false,
                previewData: null,
                downloadUrl: '#',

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
                }
            }
        }
    </script>
</x-layout>
