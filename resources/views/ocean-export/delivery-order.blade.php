<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Delivery Order - {{ $shipment->file_no ?? $shipment->booking_no ?? 'OE-DO' }}</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
    <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" defer></script>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 0;
            background: #525659;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 11px;
            color: #333;
        }

        /* Top Header Bar */
        .top-bar {
            position: sticky;
            top: 0;
            left: 0;
            right: 0;
            height: 44px;
            background: #323639;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 20px;
            z-index: 1000;
            box-shadow: 0 2px 5px rgba(0,0,0,0.3);
        }

        .bar-btn {
            background: transparent;
            border: none;
            color: #f1f1f1;
            font-size: 14px;
            padding: 6px 14px;
            cursor: pointer;
            border-radius: 3px;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .bar-btn:hover {
            background: rgba(255,255,255,0.15);
        }

        .top-select {
            background: #fff;
            color: #333;
            border: 1px solid #ccc;
            padding: 3px 8px;
            border-radius: 3px;
            font-size: 11px;
            outline: none;
        }

        /* Document Wrapper */
        .doc-wrapper {
            display: flex;
            justify-content: center;
            padding: 30px 15px;
        }

        .doc-page {
            background: #ffffff;
            width: 880px;
            min-height: 1120px;
            padding: 35px 40px;
            box-shadow: 0 0 15px rgba(0,0,0,0.5);
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        /* Header Section */
        .header-section {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            border-bottom: 2px solid #1e3a8a;
            padding-bottom: 12px;
        }

        .company-title h1 {
            margin: 0;
            font-size: 20px;
            font-weight: bold;
            color: #1e3a8a;
            text-transform: uppercase;
        }
        .company-title p {
            margin: 2px 0;
            font-size: 10px;
            color: #444;
        }

        .doc-title-box {
            border: 2px solid #1e3a8a;
            padding: 12px 24px;
            text-align: center;
            width: 340px;
            background: #f8fafc;
            color: #1e3a8a;
            font-size: 16px;
            font-weight: bold;
            letter-spacing: 1px;
        }

        /* Sub Header Meta */
        .meta-header-grid {
            display: grid;
            grid-template-columns: 180px 200px 200px 1fr;
            gap: 10px;
            align-items: center;
        }

        .meta-box {
            border: 1px solid #777;
            padding: 4px 6px;
            background: #fff;
        }
        .meta-label {
            font-size: 9px;
            font-weight: bold;
            color: #555;
            text-transform: uppercase;
        }
        .meta-input {
            width: 100%;
            border: none;
            outline: none;
            font-size: 11px;
            font-weight: bold;
            font-family: inherit;
        }

        /* Main Form Layout Grid */
        .main-form-grid {
            display: grid;
            grid-template-columns: 280px 1fr;
            gap: 12px;
        }

        /* Left Side Partner Boxes */
        .left-boxes {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .partner-box {
            border: 1px solid #777;
            padding: 6px;
            background: #fff;
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .partner-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .partner-select {
            width: 100%;
            border: 1px solid #cbd5e1;
            padding: 2px 4px;
            font-size: 10px;
            outline: none;
        }

        .partner-textarea {
            width: 100%;
            height: 52px;
            border: 1px solid #e2e8f0;
            padding: 4px;
            font-size: 10px;
            font-family: inherit;
            resize: none;
            outline: none;
        }

        /* Right Side Data Table */
        .right-info-table {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid #777;
        }
        .right-info-table td {
            border: 1px solid #777;
            padding: 4px 6px;
            font-size: 10px;
        }
        .right-info-table td.label {
            background: #f8fafc;
            font-weight: bold;
            color: #334155;
            width: 95px;
            text-transform: uppercase;
        }

        .cell-input {
            width: 100%;
            border: none;
            outline: none;
            font-size: 10px;
            font-family: inherit;
            background: transparent;
        }

        /* Container & Cargo Table */
        .cargo-table {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid #777;
            margin-top: 6px;
        }
        .cargo-table th, .cargo-table td {
            border: 1px solid #777;
            padding: 5px 6px;
            font-size: 10px;
            text-align: left;
            vertical-align: top;
        }
        .cargo-table th {
            background: #f8fafc;
            font-weight: bold;
            text-transform: uppercase;
            font-size: 9px;
            color: #334155;
        }

        /* Instructions & Signatures */
        .instructions-box {
            border: 1px solid #777;
            padding: 8px;
            background: #fbfbfb;
            font-size: 9px;
            line-height: 1.4;
            color: #444;
        }

        .footer-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
            margin-top: 8px;
        }

        .footer-box {
            border: 1px solid #777;
            padding: 8px;
            background: #fff;
            display: flex;
            flex-direction: column;
            gap: 6px;
            min-height: 70px;
        }

        @media print {
            .top-bar { display: none !important; }
            body { background: #fff !important; padding: 0 !important; }
            .doc-wrapper { padding: 0 !important; }
            .doc-page { box-shadow: none !important; width: 100% !important; padding: 0 !important; }
        }
    </style>
</head>
<body x-data="deliveryOrderExportApp()" x-cloak>

    <!-- Top Toolbar -->
    <div class="top-bar">
        <button class="bar-btn" title="Download PDF" @click="window.print()"><i class="fa fa-file-pdf-o"></i> PDF</button>
        <button class="bar-btn" title="Print" @click="window.print()"><i class="fa fa-print"></i> Print</button>
        <button class="bar-btn" title="Email" @click="openEmailModal()"><i class="fa fa-envelope"></i> Email</button>
        <div style="color: #cbd5e1; font-size: 12px; margin-left: auto; padding-right: 20px;">
            <i class="fa fa-shield"></i> Operational Document (Sanitized: No Internal Margins)
        </div>
    </div>

    <!-- Main Print Page -->
    <div class="doc-wrapper">
        <div class="doc-page">
            
            <!-- Company Header -->
            <div class="header-section">
                <div class="company-title">
                    <h1>{{ $shipment->office->name ?? auth()->user()->company->name ?? config('app.name', 'FREIGHT ENTERPRISE') }}</h1>
                    <p>{{ $shipment->office->address ?? 'Headquarters & Global Logistics Center' }}</p>
                    <p>TEL: {{ $shipment->office->phone ?? 'Operational Dispatch' }} | EMAIL: {{ $shipment->office->email ?? 'dispatch@freightx.com' }}</p>
                    <p style="margin-top:4px; font-weight:bold; color:#64748b;">Drayage Work Order & Release Authorization | Generated: {{ date('m-d-Y H:i') }}</p>
                </div>

                <div class="doc-title-box">
                    DELIVERY ORDER
                    <div style="font-size: 10px; font-weight: normal; color: #475569; margin-top: 3px;">OCEAN EXPORT DRAYAGE & GATE-IN</div>
                </div>
            </div>

            <!-- Sub Header Meta -->
            <div class="meta-header-grid">
                <div class="meta-box">
                    <div class="meta-label">DATE</div>
                    <input type="text" class="meta-input" value="{{ date('m-d-Y') }}">
                </div>

                <div class="meta-box">
                    <div class="meta-label">FILE NO.</div>
                    <input type="text" class="meta-input" value="{{ $shipment->file_no ?? 'N/A' }}" readonly>
                </div>

                <div class="meta-box">
                    <div class="meta-label">BOOKING NO.</div>
                    <input type="text" class="meta-input" value="{{ $shipment->booking_no ?? 'N/A' }}">
                </div>

                <div class="meta-box">
                    <div class="meta-label">MBL / SEA WAYBILL NO.</div>
                    <input type="text" class="meta-input" value="{{ $shipment->mbl_no ?? 'N/A' }}">
                </div>
            </div>

            <!-- Main Layout Grid -->
            <div class="main-form-grid">
                
                <!-- Left Side Partner Inputs -->
                <div class="left-boxes">
                    
                    <!-- Trucker -->
                    <div class="partner-box">
                        <div class="partner-header">
                            <span style="font-weight:bold; color:#1e3a8a; font-size:9px;">ASSIGNED TRUCKER / CARRIER</span>
                            <select class="partner-select" style="width:140px;" x-model="truckerId" @change="updateTrucker()">
                                <option value="">Select Trucker...</option>
                                <template x-for="p in partners" :key="p.id">
                                    <option :value="p.id" x-text="p.name" :selected="p.id == truckerId"></option>
                                </template>
                            </select>
                        </div>
                        <textarea class="partner-textarea" x-model="truckerText" placeholder="Trucker name, address, contact..."></textarea>
                    </div>

                    <!-- Pickup Facility (CY / Depot) -->
                    <div class="partner-box">
                        <div class="partner-header">
                            <span style="font-weight:bold; color:#1e3a8a; font-size:9px;">EMPTY PICKUP LOCATION / DEPOT</span>
                            <select class="partner-select" style="width:140px;" x-model="pickupId" @change="updatePickup()">
                                <option value="">Select Depot/CY...</option>
                                <template x-for="p in partners" :key="p.id">
                                    <option :value="p.id" x-text="p.name"></option>
                                </template>
                            </select>
                        </div>
                        <textarea class="partner-textarea" x-model="pickupText" placeholder="CY / Depot address & instructions..."></textarea>
                    </div>

                    <!-- Shipper / Stuffing Facility -->
                    <div class="partner-box">
                        <div class="partner-header">
                            <span style="font-weight:bold; color:#1e3a8a; font-size:9px;">SHIPPER / LOADING ADDRESS</span>
                            <select class="partner-select" style="width:140px;" x-model="shipperId" @change="updateShipper()">
                                <option value="">Select Shipper...</option>
                                <template x-for="p in partners" :key="p.id">
                                    <option :value="p.id" x-text="p.name" :selected="p.id == shipperId"></option>
                                </template>
                            </select>
                        </div>
                        <textarea class="partner-textarea" x-model="shipperText" placeholder="Shipper warehouse / stuffing location..."></textarea>
                    </div>

                    <!-- Delivery Terminal (POL Gate-In) -->
                    <div class="partner-box">
                        <div class="partner-header">
                            <span style="font-weight:bold; color:#1e3a8a; font-size:9px;">DELIVERY PORT TERMINAL (GATE-IN)</span>
                        </div>
                        <textarea class="partner-textarea" x-model="deliveryText" placeholder="Port terminal name & gate instructions..."></textarea>
                    </div>

                    <!-- Bill To Party -->
                    <div class="partner-box">
                        <div class="partner-header">
                            <span style="font-weight:bold; color:#1e3a8a; font-size:9px;">DRAYAGE BILLING ACCOUNT</span>
                            <select class="partner-select" style="width:140px;" x-model="billToId" @change="updateBillTo()">
                                <option value="">Select Bill To...</option>
                                <template x-for="p in partners" :key="p.id">
                                    <option :value="p.id" x-text="p.name" :selected="p.id == billToId"></option>
                                </template>
                            </select>
                        </div>
                        <textarea class="partner-textarea" style="height: 38px;" x-model="billToText" placeholder="Billing party name & ref..."></textarea>
                    </div>
                </div>

                <!-- Right Side Operational Info Table -->
                <div>
                    <table class="right-info-table">
                        <tr>
                            <td class="label">OCEAN CARRIER</td>
                            <td><input type="text" class="cell-input" value="{{ $shipment->carrier->name ?? 'N/A' }}"></td>
                            <td class="label">CONTRACT NO.</td>
                            <td><input type="text" class="cell-input" value="{{ $shipment->contract_no ?? 'N/A' }}"></td>
                        </tr>
                        <tr>
                            <td class="label">VESSEL / VOYAGE</td>
                            <td colspan="3"><input type="text" class="cell-input" value="{{ ($shipment->vessel->name ?? 'TBA') . ' / ' . ($shipment->voyage ?? 'TBA') }}"></td>
                        </tr>
                        <tr>
                            <td class="label">PORT OF LOADING</td>
                            <td><input type="text" class="cell-input" value="{{ $shipment->portOfLoading->name ?? $shipment->pol->name ?? 'N/A' }}"></td>
                            <td class="label">PORT OF DISCHARGE</td>
                            <td><input type="text" class="cell-input" value="{{ $shipment->portOfDischarge->name ?? $shipment->pod->name ?? 'N/A' }}"></td>
                        </tr>
                        <tr>
                            <td class="label">ETD (POL)</td>
                            <td><input type="text" class="cell-input" value="{{ $shipment->etd ? $shipment->etd->format('m-d-Y') : 'TBA' }}"></td>
                            <td class="label">ETA (POD)</td>
                            <td><input type="text" class="cell-input" value="{{ $shipment->eta ? $shipment->eta->format('m-d-Y') : 'TBA' }}"></td>
                        </tr>
                        <tr>
                            <td class="label">TERMINAL CUT-OFF</td>
                            <td><input type="text" class="cell-input" value="{{ $shipment->latest_gate_in ?? ($shipment->etd ? $shipment->etd->copy()->subDays(2)->format('m-d-Y') : 'TBA') }}" style="color: #b91c1c; font-weight: bold;"></td>
                            <td class="label">SERVICE TERM</td>
                            <td><input type="text" class="cell-input" value="{{ ($shipment->serviceTermFrom->name ?? 'CY') . ' / ' . ($shipment->serviceTermTo->name ?? 'CY') }}"></td>
                        </tr>
                        <tr>
                            <td class="label">PLACE OF DELIVERY</td>
                            <td><input type="text" class="cell-input" value="{{ $shipment->placeOfDelivery->name ?? 'N/A' }}"></td>
                            <td class="label">FINAL DESTINATION</td>
                            <td><input type="text" class="cell-input" value="{{ $shipment->finalDestination->name ?? 'N/A' }}"></td>
                        </tr>
                        <tr>
                            <td class="label">OPERATOR</td>
                            <td><input type="text" class="cell-input" value="{{ $shipment->operator->name ?? 'Operations Desk' }}"></td>
                            <td class="label">RELEASE STATUS</td>
                            <td><input type="text" class="cell-input" value="{{ $shipment->is_released ? 'RELEASED / AUTHORIZED' : 'PENDING GATE AUTHORIZATION' }}" style="font-weight:bold; color:{{ $shipment->is_released ? '#15803d' : '#b45309' }};"></td>
                        </tr>
                    </table>

                    <!-- Special Dispatch Instructions -->
                    <div style="margin-top: 10px;">
                        <div style="font-size: 9px; font-weight: bold; color: #1e3a8a; text-transform: uppercase; margin-bottom: 3px;">DRAYAGE & DISPATCH INSTRUCTIONS</div>
                        <div class="instructions-box">
                            1. Trucker must confirm equipment pick-up reference prior to dispatching power unit.<br>
                            2. Clean empty equipment required. Inspect container floor and walls prior to acceptance at depot.<br>
                            3. SOLAS VGM must be reported immediately upon container loading. No container accepted at terminal without verified VGM.<br>
                            4. Containers must gate-in at terminal prior to the stated cut-off deadline to avoid vessel rollover charges.
                        </div>
                    </div>
                </div>
            </div>

            <!-- Container Equipment & Cargo Table -->
            <div>
                <div style="font-size: 10px; font-weight: bold; color: #1e3a8a; text-transform: uppercase; margin-top: 6px; margin-bottom: 3px;">EQUIPMENT & MANIFEST PARTICULARS</div>
                <table class="cargo-table">
                    <thead>
                        <tr>
                            <th style="width: 28px;">#</th>
                            <th style="width: 120px;">CONTAINER NO.</th>
                            <th style="width: 70px;">TYPE</th>
                            <th style="width: 100px;">SEAL NO.</th>
                            <th style="width: 90px;">PICKUP NO.</th>
                            <th style="width: 100px;">WEIGHT (KG / LB)</th>
                            <th style="width: 80px;">MEASURE (CBM)</th>
                            <th>COMMODITY / REMARKS</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($containerList as $idx => $cntr)
                        <tr>
                            <td>{{ $idx + 1 }}</td>
                            <td style="font-weight: bold; font-family: monospace;">{{ $cntr['container_no'] ?: 'TBA' }}</td>
                            <td>{{ $cntr['type'] ?: '40HC' }}</td>
                            <td>{{ $cntr['seal_no'] ?: 'TBA' }}</td>
                            <td>{{ $cntr['pickup_no'] ?: ($shipment->booking_no ?? 'TBA') }}</td>
                            <td>{{ $cntr['weight'] }}</td>
                            <td>{{ $cntr['measure_cbm'] ?? 'N/A' }}</td>
                            <td>{{ $shipment->description ?? 'GENERAL MERCHANDISE (FCL/FCL)' }}</td>
                        </tr>
                        @empty
                        <tr>
                            <td>1</td>
                            <td style="font-weight: bold; font-family: monospace;">TBA</td>
                            <td>40HC</td>
                            <td>TBA</td>
                            <td>{{ $shipment->booking_no ?? 'TBA' }}</td>
                            <td>0.00 KG</td>
                            <td>0.00 CBM</td>
                            <td>{{ $shipment->description ?? 'GENERAL MERCHANDISE' }}</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <!-- Signature & Authorization Block -->
            <div class="footer-grid">
                <div class="footer-box">
                    <span style="font-weight: bold; color: #555; font-size: 9px; text-transform: uppercase;">TRUCKER RECEIPT ACKNOWLEDGEMENT</span>
                    <div style="font-size: 9px; color: #777; margin-top: auto;">
                        Received the above described equipment in good condition.<br>
                        Driver Signature: __________________________ Date: _________
                    </div>
                </div>

                <div class="footer-box">
                    <span style="font-weight: bold; color: #1e3a8a; font-size: 9px; text-transform: uppercase;">ISSUED & AUTHORIZED BY</span>
                    <div style="font-size: 9px; color: #555; margin-top: auto;">
                        For {{ $shipment->office->name ?? auth()->user()->company->name ?? config('app.name', 'Freight Forwarding Co.') }}<br>
                        Authorized Signature: ______________________ Date: {{ date('m-d-Y') }}
                    </div>
                </div>
            </div>

        </div>
    </div>

    <script>
        function deliveryOrderExportApp() {
            return {
                partners: @json($partners ?? []),
                truckerId: '{{ $shipment->trucker_id ?? "" }}',
                truckerText: '{{ addslashes($shipment->trucker->name ?? "") }}\n{{ addslashes($shipment->trucker->billing_address ?? $shipment->trucker->city ?? "") }}',
                shipperId: '{{ $shipment->dm_shipper_id ?? "" }}',
                shipperText: '{{ addslashes($shipment->dmShipper->name ?? "") }}\n{{ addslashes($shipment->dmShipper->billing_address ?? $shipment->dmShipper->city ?? "") }}',
                pickupId: '{{ $shipment->cy_location_id ?? "" }}',
                pickupText: '{{ addslashes($shipment->cyLocation->name ?? $shipment->portOfLoading->name ?? "") }}\nCY Depot Terminal',
                deliveryText: '{{ addslashes($shipment->portOfLoading->name ?? "") }}\nContainer Gate-in Terminal',
                billToId: '{{ $shipment->dm_bill_to_id ?? "" }}',
                billToText: '{{ addslashes($shipment->dmBillTo->name ?? $shipment->dmCustomer->name ?? "") }}',

                updateTrucker() {
                    const p = this.partners.find(item => item.id == this.truckerId);
                    if (p) this.truckerText = p.name + ((p.billing_address || p.city) ? '\n' + (p.billing_address || p.city) : '') + (p.phone ? '\nTEL: ' + p.phone : '');
                },
                updateShipper() {
                    const p = this.partners.find(item => item.id == this.shipperId);
                    if (p) this.shipperText = p.name + ((p.billing_address || p.city) ? '\n' + (p.billing_address || p.city) : '');
                },
                updatePickup() {
                    const p = this.partners.find(item => item.id == this.pickupId);
                    if (p) this.pickupText = p.name + ((p.billing_address || p.city) ? '\n' + (p.billing_address || p.city) : '');
                },
                updateBillTo() {
                    const p = this.partners.find(item => item.id == this.billToId);
                    if (p) this.billToText = p.name;
                },
                openEmailModal() {
                    alert('Preparing Delivery Order email attachment for ' + (this.truckerText.split('\n')[0] || 'Trucker'));
                }
            }
        }
    </script>
</body>
</html>
