<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>DEV/SEG - Container Stuffing & Segregation Guide - {{ $shipment->file_no ?? 'OE-STUFFING' }}</title>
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
            gap: 15px;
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

        .doc-wrapper {
            display: flex;
            justify-content: center;
            padding: 30px 15px;
        }

        .doc-page {
            background: #ffffff;
            width: 880px;
            min-height: 1100px;
            padding: 35px 40px;
            box-shadow: 0 0 15px rgba(0,0,0,0.5);
            display: flex;
            flex-direction: column;
            gap: 14px;
        }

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
        }
        .company-title p {
            margin: 2px 0;
            font-size: 10px;
            color: #444;
        }

        .title-box-container {
            width: 320px;
            border: 2px solid #1e3a8a;
            border-radius: 2px;
            overflow: hidden;
        }
        .title-box-header {
            background: #f8fafc;
            color: #1e3a8a;
            font-weight: bold;
            font-size: 13px;
            padding: 8px;
            text-align: center;
            letter-spacing: 0.5px;
        }

        .meta-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 8px;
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
        .meta-val {
            font-size: 11px;
            font-weight: bold;
            color: #000;
        }

        .table-custom {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid #777;
        }
        .table-custom th, .table-custom td {
            border: 1px solid #777;
            padding: 6px;
            font-size: 10px;
            text-align: left;
        }
        .table-custom th {
            background: #f8fafc;
            font-weight: bold;
            text-transform: uppercase;
            font-size: 9px;
            color: #334155;
        }

        @media print {
            .top-bar { display: none !important; }
            body { background: #fff !important; padding: 0 !important; }
            .doc-wrapper { padding: 0 !important; }
            .doc-page { box-shadow: none !important; width: 100% !important; padding: 0 !important; }
        }
    </style>
</head>
<body>
    <div class="top-bar">
        <button class="bar-btn" title="Download PDF" @click="window.print()"><i class="fa fa-file-pdf-o"></i> PDF</button>
        <button class="bar-btn" title="Print" @click="window.print()"><i class="fa fa-print"></i> Print</button>
        <div style="color: #cbd5e1; font-size: 12px; margin-left: auto; padding-right: 20px;">
            <i class="fa fa-shield"></i> Warehouse Tally & Segregation Guide (Sanitized)
        </div>
    </div>

    <div class="doc-wrapper">
        <div class="doc-page">
            <div class="header-section">
                <div class="company-title">
                    <h1>{{ $shipment->office->name ?? auth()->user()->company->name ?? config('app.name', 'FREIGHT ENTERPRISE') }}</h1>
                    <p>{{ $shipment->office->address ?? 'Global CFS & Container Freight Station' }}</p>
                    <p>TEL: {{ $shipment->office->phone ?? 'Warehouse Dispatch' }} | EMAIL: {{ $shipment->office->email ?? 'cfs@freightx.com' }}</p>
                </div>
                <div class="title-box-container">
                    <div class="title-box-header">DEV/SEG - CONTAINER STUFFING GUIDE</div>
                </div>
            </div>

            <div class="meta-grid">
                <div class="meta-box"><div class="meta-label">FILE NO.</div><div class="meta-val">{{ $shipment->file_no ?? 'N/A' }}</div></div>
                <div class="meta-box"><div class="meta-label">BOOKING NO.</div><div class="meta-val">{{ $shipment->booking_no ?? 'N/A' }}</div></div>
                <div class="meta-box"><div class="meta-label">VESSEL / VOYAGE</div><div class="meta-val">{{ ($shipment->vessel->name ?? 'TBA') . ' / ' . ($shipment->voyage ?? '') }}</div></div>
                <div class="meta-box"><div class="meta-label">PORT OF LOADING</div><div class="meta-val">{{ $shipment->portOfLoading->name ?? $shipment->pol->name ?? 'N/A' }}</div></div>
            </div>

            <div>
                <div style="font-weight: bold; color: #1e3a8a; font-size: 10px; margin-bottom: 4px; text-transform: uppercase;">ASSIGNED CONTAINERS</div>
                <table class="table-custom">
                    <thead>
                        <tr>
                            <th style="width: 30px;">#</th>
                            <th>CONTAINER NO.</th>
                            <th>TYPE</th>
                            <th>SEAL NO.</th>
                            <th>WEIGHT</th>
                            <th>MEASURE</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($containerList as $idx => $c)
                        <tr>
                            <td>{{ $idx + 1 }}</td>
                            <td style="font-weight: bold; font-family: monospace;">{{ $c['container_no'] ?: 'TBA' }}</td>
                            <td>{{ $c['type'] ?: '40HC' }}</td>
                            <td>{{ $c['seal_no'] ?: 'TBA' }}</td>
                            <td>{{ $c['weight'] ?? '0.00 KG' }}</td>
                            <td>{{ $c['measure_cbm'] ?? '0.00 CBM' }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="6" style="text-align: center; color: #777;">No containers assigned</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div>
                <div style="font-weight: bold; color: #1e3a8a; font-size: 10px; margin-bottom: 4px; text-transform: uppercase;">HOUSE BILLS & CARGO MANIFEST SEGREGATION</div>
                <table class="table-custom">
                    <thead>
                        <tr>
                            <th style="width: 30px;">#</th>
                            <th>HBL NO.</th>
                            <th>SHIPPER</th>
                            <th>CONSIGNEE</th>
                            <th>COMMODITY</th>
                            <th>PACKAGES</th>
                            <th>WEIGHT (KG)</th>
                            <th>CBM</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($hblList as $idx => $h)
                        <tr>
                            <td>{{ $idx + 1 }}</td>
                            <td style="font-weight: bold;">{{ $h['hbl_no'] }}</td>
                            <td>{{ $h['shipper_name'] }}</td>
                            <td>{{ $h['consignee_name'] }}</td>
                            <td>{{ $h['commodity'] ?? 'General Cargo' }}</td>
                            <td>{{ $h['packages'] ?? '1 PKG' }}</td>
                            <td>{{ number_format($h['weight_kgs'] ?? 0, 2) }}</td>
                            <td>{{ number_format($h['measure_cbm'] ?? 0, 2) }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="8" style="text-align: center; color: #777;">No house bills recorded</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div style="margin-top: auto; border: 1px solid #777; padding: 10px; background: #fafafa; font-size: 9px; color: #555;">
                <strong>CFS TALLY NOTES:</strong> Ensure all cargo pieces are verified against house manifests prior to container seal application. Record verified gross mass (VGM) immediately upon container scale weighing.
            </div>
        </div>
    </div>
</body>
</html>
