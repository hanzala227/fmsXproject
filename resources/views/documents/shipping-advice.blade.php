<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shipping Advice - {{ $advice['ref'] }}</title>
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
        }

        .btn-tool:hover {
            background: #f9fafb;
        }

        .btn-tool-primary {
            background: #111827;
            border-color: #111827;
            color: #ffffff;
        }

        .advice-page {
            max-width: 1120px;
            margin: 0 auto 20px;
            background: #ffffff;
            padding: 24px 28px;
            box-shadow: 0 1px 4px rgba(0, 0, 0, 0.08);
            page-break-after: always;
        }

        .advice-page:last-child {
            page-break-after: auto;
        }

        /* Header */
        .header-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 24px;
            margin-bottom: 16px;
        }

        .company-block {
            flex: 1;
        }

        .company-name {
            margin: 0 0 2px;
            font-size: 20px;
            font-weight: 700;
            color: #111827;
        }

        .company-line {
            margin: 0;
            font-size: 8.5px;
            color: #4b5563;
            line-height: 1.35;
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
            padding: 6px 8px;
            font-size: 9px;
            text-align: left;
            font-variant-numeric: tabular-nums;
        }

        .lbl-cell {
            background: #f3f4f6;
            color: #4b5563;
            font-weight: 700;
            text-transform: uppercase;
            font-size: 8px;
        }

        .val-cell {
            color: #111827;
            font-weight: 700;
        }

        /* Top Reference Bar */
        .top-ref-table {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid #333333;
            margin-bottom: 12px;
            table-layout: fixed;
        }

        .top-ref-table th {
            background: #f3f4f6;
            color: #4b5563;
            font-size: 8px;
            font-weight: 700;
            text-transform: uppercase;
            text-align: left;
            padding: 6px 8px;
            border: 1px solid #9ca3af;
        }

        .top-ref-table td {
            color: #111827;
            font-size: 9.5px;
            font-weight: 700;
            padding: 8px;
            border: 1px solid #9ca3af;
            font-variant-numeric: tabular-nums;
        }

        /* Split Body */
        .split-grid {
            display: flex;
            gap: 8px;
            margin-bottom: 12px;
            align-items: stretch;
        }

        .parties-col {
            width: 48%;
        }

        .details-col {
            width: 52%;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .party-table {
            width: 100%;
            height: 100%;
            border-collapse: collapse;
            border: 1px solid #333333;
        }

        .party-table td {
            border: 1px solid #9ca3af;
            padding: 8px;
            vertical-align: top;
            font-size: 9px;
        }

        .party-lbl {
            width: 20%;
            background: #f3f4f6;
            color: #4b5563;
            font-weight: 700;
            text-transform: uppercase;
            font-size: 8px;
        }

        .party-val {
            width: 80%;
            color: #111827;
            font-weight: 700;
            min-height: 50px;
        }

        .info-table {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid #333333;
            table-layout: fixed;
        }

        .info-table th {
            background: #f3f4f6;
            color: #4b5563;
            font-size: 7.5px;
            font-weight: 700;
            text-transform: uppercase;
            text-align: left;
            padding: 5px 7px;
            border: 1px solid #9ca3af;
        }

        .info-table td {
            color: #111827;
            font-size: 9px;
            font-weight: 700;
            padding: 7px;
            border: 1px solid #9ca3af;
            min-height: 28px;
            vertical-align: middle;
            font-variant-numeric: tabular-nums;
            word-wrap: break-word;
        }

        /* Remarks & Footer Banner */
        .remarks-box {
            width: 100%;
            border: 1px solid #333333;
            margin-bottom: 12px;
        }

        .remarks-header {
            background: #f3f4f6;
            color: #374151;
            font-size: 8.5px;
            font-weight: 700;
            text-transform: uppercase;
            padding: 6px 8px;
            border-bottom: 1px solid #9ca3af;
        }

        .remarks-body {
            min-height: 82px;
            padding: 8px;
            font-size: 9px;
            color: #111827;
            white-space: pre-line;
        }

        .footer-banner {
            width: 100%;
            border: 1px solid #333333;
            background: #f3f4f6;
            text-align: center;
            padding: 8px;
            font-size: 8.5px;
            font-weight: 700;
            text-transform: uppercase;
            color: #111827;
            letter-spacing: 0.02em;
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

            .advice-page {
                max-width: none;
                width: 100%;
                margin: 0;
                padding: 0;
                box-shadow: none;
            }
        }
    </style>
</head>
<body>
    <div class="screen-toolbar">
        <div class="toolbar-meta">Shipping Advice &mdash; {{ $advice['ref'] }}</div>
        <div class="toolbar-actions">
            <button type="button" class="btn-tool btn-tool-primary" onclick="window.print()">Print / Save PDF</button>
            <button type="button" class="btn-tool" onclick="window.close()">Close</button>
        </div>
    </div>

    @foreach($advice['pages'] as $page)
        <div class="advice-page">
            <!-- Header -->
            <div class="header-row">
                <div class="company-block">
                    <h1 class="company-name">{{ $advice['company_name'] }}</h1>
                    @foreach($advice['company_address'] as $line)
                        <p class="company-line">{{ strtoupper($line) }}</p>
                    @endforeach
                    @if(!empty($advice['company_phone']))
                        <p class="company-line">TEL: {{ $advice['company_phone'] }}</p>
                    @endif
                    @if(!empty($advice['company_email']))
                        <p class="company-line">EMAIL: {{ $advice['company_email'] }}</p>
                    @endif
                    <p class="company-line">Prepared by {{ $advice['prepared_by'] }} | {{ $advice['prepared_at'] }}</p>
                </div>

                <div class="title-block">
                    <div class="doc-title">SHIPPING ADVICE</div>
                    <table class="ref-table">
                        <tr>
                            <td class="lbl-cell" style="width: 16%;">DATE</td>
                            <td class="val-cell" style="width: 32%;">{{ $advice['date'] }}</td>
                            <td class="lbl-cell" style="width: 24%;">PREPARED BY</td>
                            <td class="val-cell" style="width: 28%;">{{ $advice['prepared_by'] }}</td>
                        </tr>
                    </table>
                </div>
            </div>

            <!-- Reference Bar -->
            <table class="top-ref-table">
                <thead>
                    <tr>
                        <th style="width: 24%;">REFERENCE NO.</th>
                        <th style="width: 24%;">{{ $page['mbl_label'] }}</th>
                        <th style="width: 24%;">{{ $page['hbl_label'] }}</th>
                        <th style="width: 28%;">{{ $page['vessel_label'] }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>{{ $page['reference_no'] }}</td>
                        <td>{{ $page['mbl_no'] }}</td>
                        <td>{{ $page['hbl_no'] }}</td>
                        <td>{{ $page['vessel_voyage'] }}</td>
                    </tr>
                </tbody>
            </table>

            <!-- Main Split Grid -->
            <div class="split-grid">
                <div class="parties-col">
                    <table class="party-table">
                        <tr>
                            <td class="party-lbl">TO</td>
                            <td class="party-val">{{ $page['to'] }}</td>
                        </tr>
                        <tr>
                            <td class="party-lbl">SHIPPER</td>
                            <td class="party-val">{{ $page['shipper'] }}</td>
                        </tr>
                        <tr>
                            <td class="party-lbl">CONSIGNEE</td>
                            <td class="party-val">{{ $page['consignee'] }}</td>
                        </tr>
                        <tr>
                            <td class="party-lbl">NOTIFY</td>
                            <td class="party-val">{{ $page['notify'] }}</td>
                        </tr>
                    </table>
                </div>

                <div class="details-col">
                    <table class="info-table">
                        <tr>
                            <th style="width: 34%;">PLACE OF RECEIPT</th>
                            <th style="width: 34%;">PORT OF LOADING</th>
                            <th style="width: 32%;">ETD</th>
                        </tr>
                        <tr>
                            <td>{{ $page['place_of_receipt'] }}&nbsp;</td>
                            <td>{{ $page['port_of_loading'] }}&nbsp;</td>
                            <td>{{ $page['etd'] }}&nbsp;</td>
                        </tr>
                        <tr>
                            <th>PORT OF DISCHARGE</th>
                            <th>PLACE OF DELIVERY</th>
                            <th>ETA</th>
                        </tr>
                        <tr>
                            <td>{{ $page['port_of_discharge'] }}&nbsp;</td>
                            <td>{{ $page['place_of_delivery'] }}&nbsp;</td>
                            <td>{{ $page['eta'] }}&nbsp;</td>
                        </tr>
                        <tr>
                            <th>FINAL DESTINATION</th>
                            <th>TERMS</th>
                            <th>{{ $page['container_label'] }}</th>
                        </tr>
                        <tr>
                            <td>{{ $page['final_destination'] }}&nbsp;</td>
                            <td>{{ $page['terms'] }}&nbsp;</td>
                            <td>{{ $page['container_no'] }}&nbsp;</td>
                        </tr>
                    </table>

                    <table class="info-table">
                        <tr>
                            <th style="width: 33%;">PACKAGES</th>
                            <th style="width: 33%;">WEIGHT</th>
                            <th style="width: 34%;">MEASUREMENT</th>
                        </tr>
                        <tr>
                            <td>{{ $page['packages'] }}</td>
                            <td>{{ $page['weight'] }}</td>
                            <td>{{ $page['measurement'] }}</td>
                        </tr>
                    </table>
                </div>
            </div>

            <!-- Remarks -->
            <div class="remarks-box">
                <div class="remarks-header">REMARKS</div>
                <div class="remarks-body">{{ $page['remarks'] }}</div>
            </div>

            <!-- Footer Banner -->
            <div class="footer-banner">THIS IS A SYSTEM-GENERATED SHIPPING ADVICE.</div>
        </div>
    @endforeach
</body>
</html>
