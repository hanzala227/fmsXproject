<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $manifest['title'] }} - {{ $manifest['file_no'] ?: $manifest['master_no'] }}</title>
    <style>
        @page {
            size: landscape;
            margin: 10mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 20px;
            background: #f3f4f6;
            color: #111827;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 10px;
            line-height: 1.35;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .screen-toolbar {
            max-width: 1120px;
            margin: 0 auto 12px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: #ffffff;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            padding: 8px 14px;
        }

        .toolbar-meta {
            font-size: 12px;
            color: #374151;
            font-weight: 500;
        }

        .toolbar-actions {
            display: flex;
            gap: 8px;
        }

        .btn-tool {
            appearance: none;
            border: 1px solid #d1d5db;
            background: #ffffff;
            color: #111827;
            font-size: 12px;
            font-weight: 500;
            padding: 6px 14px;
            border-radius: 4px;
            cursor: pointer;
            transition: background-color 0.15s ease, border-color 0.15s ease;
        }

        .btn-tool:hover {
            background: #f9fafb;
            border-color: #9ca3af;
        }

        .btn-tool-primary {
            background: #111827;
            border-color: #111827;
            color: #ffffff;
        }

        .btn-tool-primary:hover {
            background: #1f2937;
            border-color: #1f2937;
        }

        .manifest-sheet {
            max-width: 1120px;
            margin: 0 auto;
            background: #ffffff;
            padding: 24px 28px;
            box-shadow: 0 1px 4px rgba(0, 0, 0, 0.08);
        }

        /* Header */
        .header-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 24px;
            margin-bottom: 14px;
        }

        .company-block {
            flex: 1;
        }

        .company-name {
            margin: 0 0 2px;
            font-size: 20px;
            font-weight: 700;
            color: #111827;
            letter-spacing: -0.01em;
        }

        .company-line {
            margin: 0;
            font-size: 8.5px;
            color: #4b5563;
            line-height: 1.35;
        }

        .prepared-line {
            margin: 2px 0 0;
            font-size: 8.5px;
            color: #4b5563;
        }

        .title-block {
            text-align: right;
            min-width: 440px;
        }

        .doc-title {
            margin: 0 0 8px;
            font-size: 20px;
            font-weight: 700;
            color: #111827;
            letter-spacing: 0.01em;
        }

        .ref-table {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid #333333;
        }

        .ref-table td {
            border: 1px solid #9ca3af;
            padding: 5px 8px;
            font-size: 8.5px;
            vertical-align: middle;
        }

        .ref-label {
            background: #f3f4f6;
            color: #4b5563;
            font-weight: 600;
            text-transform: uppercase;
            white-space: nowrap;
            width: 18%;
            text-align: left;
        }

        .ref-value {
            color: #111827;
            font-weight: 700;
            width: 32%;
            text-align: left;
            font-variant-numeric: tabular-nums;
        }

        /* Metadata Grid */
        .meta-table {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid #333333;
            margin-bottom: 18px;
        }

        .meta-table td {
            border: 1px solid #9ca3af;
            padding: 7px 8px;
            font-size: 8.5px;
            vertical-align: middle;
        }

        .meta-label {
            background: #f3f4f6;
            color: #4b5563;
            font-weight: 600;
            text-transform: uppercase;
            white-space: nowrap;
        }

        .meta-value {
            color: #111827;
            font-weight: 700;
            font-variant-numeric: tabular-nums;
        }

        /* Main Cargo Table */
        .cargo-table {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid #333333;
            table-layout: fixed;
        }

        .cargo-table thead th {
            background: #f3f4f6;
            color: #374151;
            font-size: 7.5px;
            font-weight: 700;
            text-transform: uppercase;
            text-align: left;
            padding: 7px 5px;
            border: 1px solid #9ca3af;
            line-height: 1.25;
            word-wrap: break-word;
        }

        .cargo-table tbody td {
            font-size: 8px;
            color: #111827;
            padding: 12px 5px;
            border: 1px solid #9ca3af;
            vertical-align: middle;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }

        .cargo-table tbody tr {
            page-break-inside: avoid;
        }

        .cargo-table tfoot td {
            background: #f3f4f6;
            color: #111827;
            font-size: 8px;
            font-weight: 700;
            padding: 8px 5px;
            border: 1px solid #9ca3af;
            vertical-align: middle;
            font-variant-numeric: tabular-nums;
        }

        .col-no       { width: 3%; }
        .col-hbl      { width: 8%; }
        .col-shipper  { width: 10%; }
        .col-cnee     { width: 9%; }
        .col-notify   { width: 9%; }
        .col-fdest    { width: 10%; }
        .col-feta     { width: 7%; }
        .col-comm     { width: 11%; }
        .col-kgs      { width: 5.5%; }
        .col-lbs      { width: 5.5%; }
        .col-cbm      { width: 5%; }
        .col-cft      { width: 5.5%; }
        .col-term     { width: 6.5%; }
        .col-amount   { width: 5%; }

        .fw-bold {
            font-weight: 700;
        }

        .num {
            font-variant-numeric: tabular-nums;
        }

        .empty-state {
            text-align: center;
            color: #6b7280;
            padding: 24px 8px;
        }

        @media print {
            body {
                background: #ffffff;
                padding: 0;
                margin: 0;
            }

            .screen-toolbar {
                display: none !important;
            }

            .manifest-sheet {
                max-width: none;
                width: 100%;
                padding: 0;
                box-shadow: none;
            }
        }
    </style>
</head>
<body>
    <div class="screen-toolbar">
        <div class="toolbar-meta">
            {{ $manifest['title'] }} &mdash; {{ $manifest['file_no'] ?: $manifest['master_no'] }}
        </div>
        <div class="toolbar-actions">
            <button type="button" class="btn-tool btn-tool-primary" onclick="window.print()">Print / Save PDF</button>
            <button type="button" class="btn-tool" onclick="window.close()">Close</button>
        </div>
    </div>

    <div class="manifest-sheet">
        <!-- Header -->
        <div class="header-row">
            <div class="company-block">
                <h1 class="company-name">{{ $manifest['company_name'] }}</h1>
                @foreach($manifest['company_address'] as $line)
                    <p class="company-line">{{ strtoupper($line) }}</p>
                @endforeach
                @if(!empty($manifest['company_phone']) || !empty($manifest['company_email']))
                    <p class="company-line">
                        @if(!empty($manifest['company_phone']))TEL: {{ $manifest['company_phone'] }}@endif
                        @if(!empty($manifest['company_phone']) && !empty($manifest['company_email'])) &nbsp; @endif
                        @if(!empty($manifest['company_email']))EMAIL: {{ $manifest['company_email'] }}@endif
                    </p>
                @endif
                <p class="prepared-line">
                    Prepared by {{ $manifest['prepared_by'] }} | {{ $manifest['prepared_at'] }}
                </p>
            </div>

            <div class="title-block">
                <div class="doc-title">{{ $manifest['title'] }}</div>
                <table class="ref-table">
                    <tr>
                        <td class="ref-label">{{ $manifest['master_label'] }}</td>
                        <td class="ref-value">{{ $manifest['master_no'] }}</td>
                        <td class="ref-label">FILE NO.</td>
                        <td class="ref-value">{{ $manifest['file_no'] }}</td>
                    </tr>
                </table>
            </div>
        </div>

        <!-- Shipment Metadata Grid -->
        <table class="meta-table">
            <tr>
                <td class="meta-label" style="width: 8%;">{{ $manifest['meta_row_1'][0]['label'] }}</td>
                <td class="meta-value" style="width: 17%;">{{ $manifest['meta_row_1'][0]['value'] }}</td>
                <td class="meta-label" style="width: 7%;">{{ $manifest['meta_row_1'][1]['label'] }}</td>
                <td class="meta-value" style="width: 10%;">{{ $manifest['meta_row_1'][1]['value'] }}</td>
                <td class="meta-label" style="width: 6%;">{{ $manifest['meta_row_1'][2]['label'] }}</td>
                <td class="meta-value" style="width: 24%;">{{ $manifest['meta_row_1'][2]['value'] }}</td>
                <td class="meta-label" style="width: 6%;">{{ $manifest['meta_row_1'][3]['label'] }}</td>
                <td class="meta-value" style="width: 22%;">{{ $manifest['meta_row_1'][3]['value'] }}</td>
            </tr>
            <tr>
                <td class="meta-label">{{ $manifest['meta_row_2'][0]['label'] }}</td>
                <td class="meta-value">{{ $manifest['meta_row_2'][0]['value'] }}</td>
                <td class="meta-label">{{ $manifest['meta_row_2'][1]['label'] }}</td>
                <td class="meta-value">{{ $manifest['meta_row_2'][1]['value'] }}</td>
                <td class="meta-label">{{ $manifest['meta_row_2'][2]['label'] }}</td>
                <td class="meta-value">{{ $manifest['meta_row_2'][2]['value'] }}</td>
                <td class="meta-label">{{ $manifest['meta_row_2'][3]['label'] }}</td>
                <td class="meta-value">{{ $manifest['meta_row_2'][3]['value'] }}</td>
            </tr>
        </table>

        <!-- Cargo Table -->
        <table class="cargo-table">
            <thead>
                <tr>
                    <th class="col-no">NO.</th>
                    <th class="col-hbl">{{ $manifest['hbl_col_label'] }}</th>
                    <th class="col-shipper">SHIPPER</th>
                    <th class="col-cnee">CONSIGNEE</th>
                    <th class="col-notify">NOTIFY</th>
                    <th class="col-fdest">F. DESTINATION</th>
                    <th class="col-feta">F. ETA</th>
                    <th class="col-comm">COMMODITY / PKG UNIT</th>
                    <th class="col-kgs">KGS</th>
                    <th class="col-lbs">LBS</th>
                    <th class="col-cbm">CBM</th>
                    <th class="col-cft">CFT</th>
                    <th class="col-term">TERM</th>
                    <th class="col-amount">AMOUNT</th>
                </tr>
            </thead>
            <tbody>
                @forelse($manifest['rows'] as $row)
                    <tr>
                        <td class="fw-bold num">{{ $row['no'] }}</td>
                        <td class="fw-bold">{{ $row['hbl_no'] }}</td>
                        <td>{{ $row['shipper'] }}</td>
                        <td>{{ $row['consignee'] }}</td>
                        <td>{{ $row['notify'] }}</td>
                        <td>{{ $row['f_destination'] }}</td>
                        <td class="num">{{ $row['f_eta'] }}</td>
                        <td>{{ $row['commodity_pkg'] }}</td>
                        <td class="num">{{ $row['has_metrics'] ? number_format($row['kgs'], 2) : '' }}</td>
                        <td class="num">{{ $row['has_metrics'] ? number_format($row['lbs'], 2) : '' }}</td>
                        <td class="num">{{ $row['has_metrics'] ? number_format($row['cbm'], 2) : '' }}</td>
                        <td class="num">{{ $row['has_metrics'] ? number_format($row['cft'], 2) : '' }}</td>
                        <td class="fw-bold">{{ $row['term'] }}</td>
                        <td class="num">{{ number_format($row['amount'], 2) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="14" class="empty-state">No house bill or cargo records found for this shipment.</td>
                    </tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="5">TOTAL</td>
                    <td colspan="2">{{ $manifest['totals']['hbl_count'] }} {{ $manifest['hbl_unit_label'] }}</td>
                    <td>{{ floor($manifest['totals']['pcs']) == $manifest['totals']['pcs'] ? number_format($manifest['totals']['pcs'], 0) : number_format($manifest['totals']['pcs'], 2) }} PCS</td>
                    <td class="num">{{ number_format($manifest['totals']['kgs'], 2) }}</td>
                    <td class="num">{{ number_format($manifest['totals']['lbs'], 2) }}</td>
                    <td class="num">{{ number_format($manifest['totals']['cbm'], 2) }}</td>
                    <td class="num">{{ number_format($manifest['totals']['cft'], 2) }}</td>
                    <td></td>
                    <td class="num">{{ number_format($manifest['totals']['amount'], 2) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
</body>
</html>
