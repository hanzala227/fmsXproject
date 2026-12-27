<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>STATEMENT OF ACCOUNT - {{ $statementNo }}</title>
    <style>
        @page {
            size: portrait;
            margin: 10mm;
        }

        * {
            box-sizing: border-box;
        }

        html,
        body {
            height: auto !important;
            min-height: 100%;
            overflow-x: hidden;
            overflow-y: auto !important;
        }

        body {
            margin: 0;
            padding: 20px 20px 40px;
            background: #f1f5f9;
            color: #1e293b;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 9px;
            line-height: 1.35;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .screen-toolbar {
            max-width: 820px;
            margin: 0 auto 12px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 8px 14px;
        }

        .toolbar-meta {
            font-size: 12px;
            color: #1e3a5f;
            font-weight: 600;
        }

        .toolbar-actions {
            display: flex;
            gap: 8px;
        }

        .btn-tool {
            appearance: none;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            color: #1e293b;
            font-size: 12px;
            font-weight: 500;
            padding: 6px 14px;
            border-radius: 4px;
            cursor: pointer;
        }

        .btn-tool-primary {
            background: #1a4378;
            border-color: #1a4378;
            color: #ffffff;
        }

        .soa-page {
            max-width: 820px;
            margin: 0 auto 24px;
            background: #ffffff;
            padding: 26px 32px;
            box-shadow: 0 1px 4px rgba(0, 0, 0, 0.08);
            display: flex;
            flex-direction: column;
        }

        /* Header */
        .header-top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 18px;
            padding-bottom: 12px;
            border-bottom: 2px solid #1a4378;
            margin-bottom: 12px;
        }

        .brand-col {
            min-width: 145px;
        }

        .brand-name {
            margin: 0;
            font-size: 22px;
            font-weight: 700;
            color: #1a4378;
            line-height: 1.1;
        }

        .brand-sub {
            margin: 3px 0 0;
            font-size: 8px;
            font-weight: 700;
            color: #1a4378;
            letter-spacing: 0.03em;
            line-height: 1.25;
        }

        .company-col {
            flex: 1;
            font-size: 8.5px;
            color: #334155;
            line-height: 1.4;
        }

        .company-col .cname {
            font-size: 13px;
            font-weight: 700;
            color: #1a4378;
            margin-bottom: 2px;
        }

        .services-col {
            text-align: right;
            font-size: 7.5px;
            font-weight: 700;
            color: #1a4378;
            letter-spacing: 0.04em;
            max-width: 210px;
            line-height: 1.5;
        }

        /* Title & Statement Meta */
        .title-split {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
            margin-bottom: 12px;
        }

        .doc-title {
            margin: 0;
            font-size: 20px;
            font-weight: 700;
            color: #1a4378;
            letter-spacing: 0.01em;
        }

        .meta-box {
            width: 250px;
            border-collapse: collapse;
        }

        .meta-box td {
            padding: 2.5px 4px;
            font-size: 8.5px;
        }

        .meta-box .lbl {
            color: #1e293b;
            font-weight: 700;
            width: 45%;
        }

        .meta-box .val {
            color: #0f172a;
            font-weight: 600;
            text-align: left;
            font-variant-numeric: tabular-nums;
        }

        /* Section Bars & Tables */
        .sec-bar {
            background: #e2eaf4;
            color: #1a4378;
            font-size: 9px;
            font-weight: 700;
            text-transform: uppercase;
            padding: 5px 8px;
            border: 1px solid #94a3b8;
            border-bottom: none;
            letter-spacing: 0.02em;
        }

        .sec-bar-dark {
            background: #1a4378;
            color: #ffffff;
            border-color: #1a4378;
        }

        .grid-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
            table-layout: fixed;
        }

        .grid-table th,
        .grid-table td {
            border: 1px solid #cbd5e1;
            padding: 4.5px 6px;
            font-size: 8px;
            vertical-align: middle;
            word-wrap: break-word;
        }

        .grid-table thead th {
            background: #1a4378;
            color: #ffffff;
            font-weight: 700;
            border-color: #1a4378;
            text-align: left;
        }

        .grid-table tbody tr:nth-child(even) {
            background: #f8fafc;
        }

        .cust-lbl {
            background: #f1f5f9;
            color: #334155;
            font-weight: 700;
            width: 17%;
        }

        .cust-val {
            color: #0f172a;
            font-weight: 600;
            width: 33%;
        }

        .num {
            text-align: right !important;
            font-variant-numeric: tabular-nums;
        }

        .center {
            text-align: center !important;
        }

        .fw-bold {
            font-weight: 700;
        }

        /* Bottom Remarks + Summary Split */
        .bottom-split {
            display: flex;
            gap: 14px;
            margin-bottom: 14px;
            align-items: stretch;
        }

        .remarks-box {
            flex: 1;
            border: 1px solid #cbd5e1;
            padding: 8px 10px;
            background: #f8fafc;
            font-size: 8px;
            color: #334155;
        }

        .remarks-title {
            font-weight: 700;
            color: #1a4378;
            margin-bottom: 4px;
            font-size: 8.5px;
        }

        .remarks-list {
            margin: 0;
            padding-left: 14px;
            line-height: 1.45;
        }

        .totals-box {
            width: 280px;
            border-collapse: collapse;
        }

        .totals-box td {
            border: 1px solid #cbd5e1;
            padding: 5px 8px;
            font-size: 8.5px;
            font-variant-numeric: tabular-nums;
        }

        .totals-box .t-lbl {
            font-weight: 700;
            color: #1e293b;
            background: #f8fafc;
        }

        .totals-box .t-val {
            text-align: right;
            font-weight: 600;
            color: #0f172a;
            width: 38%;
        }

        .totals-box .grand-row td {
            background: #1a4378;
            color: #ffffff;
            border-color: #1a4378;
            font-weight: 700;
            font-size: 9px;
        }

        /* Signatures */
        .sig-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
        }

        .sig-table th {
            background: #e2eaf4;
            color: #1a4378;
            font-size: 8.5px;
            font-weight: 700;
            text-align: left;
            padding: 5px 8px;
            border: 1px solid #cbd5e1;
            width: 50%;
        }

        .sig-table td {
            border: 1px solid #cbd5e1;
            padding: 6px 8px;
            font-size: 8px;
            color: #334155;
        }

        .sig-space {
            height: 28px;
        }

        .tagline {
            font-size: 8.5px;
            font-weight: 700;
            color: #1a4378;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            margin-top: 2px;
        }

        .doc-footer {
            margin-top: auto;
            padding-top: 12px;
            border-top: 1px solid #cbd5e1;
            display: flex;
            justify-content: space-between;
            font-size: 7.5px;
            color: #64748b;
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

            .soa-page {
                max-width: none;
                width: 100%;
                padding: 0;
                box-shadow: none;
                min-height: 98vh;
            }
        }
    </style>
</head>
<body>
    <div class="screen-toolbar">
        <div class="toolbar-meta">Statement of Account &mdash; {{ $statementNo }}</div>
        <div class="toolbar-actions">
            <button type="button" class="btn-tool btn-tool-primary" onclick="window.print()">Print / Save PDF</button>
            <button type="button" class="btn-tool" onclick="window.close()">Close</button>
        </div>
    </div>

    <div class="soa-page">
        <!-- Header -->
        <div class="header-top">
            <div class="brand-col">
                @if(!empty($companyLogo))
                    <img src="{{ $companyLogo }}" alt="{{ $companyName }}" style="max-height: 44px; max-width: 140px; object-fit: contain; margin-bottom: 4px;">
                @else
                    <div class="brand-name">FreitX</div>
                @endif
                <div class="brand-sub">FREIGHT FORWARDING<br>ERP</div>
            </div>

            <div class="company-col">
                <div class="cname">{{ $companyName }}</div>
                @foreach(($companyAddressLines ?? []) as $line)
                    <div>{{ $line }}</div>
                @endforeach
                @if(!empty($companyPhone) || !empty($companyEmail))
                    <div>
                        @if(!empty($companyPhone))Tel: {{ $companyPhone }}@endif
                        @if(!empty($companyPhone) && !empty($companyEmail)) | @endif
                        @if(!empty($companyEmail))Email: {{ $companyEmail }}@endif
                    </div>
                @endif
                @if(!empty($companyWebsite))
                    <div>{{ $companyWebsite }}</div>
                @endif
            </div>

            <div class="services-col">
                OCEAN &nbsp; AIR &nbsp; LAND / RORO &nbsp; WAREHOUSE &nbsp; CUSTOMS
            </div>
        </div>

        <!-- Title & Statement Info -->
        <div class="title-split">
            <h1 class="doc-title">STATEMENT OF ACCOUNT</h1>
            <table class="meta-box">
                <tr>
                    <td class="lbl">Statement No.</td>
                    <td class="val">{{ $statementNo }}</td>
                </tr>
                <tr>
                    <td class="lbl">Statement Date</td>
                    <td class="val">{{ $statementDate }}</td>
                </tr>
                <tr>
                    <td class="lbl">Currency</td>
                    <td class="val">{{ $currency }}</td>
                </tr>
            </table>
        </div>

        <!-- Customer Information -->
        <div class="sec-bar">CUSTOMER INFORMATION</div>
        <table class="grid-table">
            <tr>
                <td class="cust-lbl">Customer Code</td>
                <td class="cust-val">{{ $customerInfo['code'] }}</td>
                <td class="cust-lbl">Contact Person</td>
                <td class="cust-val">{{ $customerInfo['contact'] }}</td>
            </tr>
            <tr>
                <td class="cust-lbl">Customer Name</td>
                <td class="cust-val fw-bold">{{ $customerInfo['name'] }}</td>
                <td class="cust-lbl">Phone</td>
                <td class="cust-val">{{ $customerInfo['phone'] }}</td>
            </tr>
            <tr>
                <td class="cust-lbl">Address</td>
                <td class="cust-val">{{ $customerInfo['address'] }}</td>
                <td class="cust-lbl">Email</td>
                <td class="cust-val">{{ $customerInfo['email'] }}</td>
            </tr>
        </table>

        <!-- Transaction Details -->
        <div class="sec-bar">TRANSACTION DETAILS — INVOICES, PAYMENTS, DEBIT &amp; CREDIT NOTES</div>
        <table class="grid-table">
            <thead>
                <tr>
                    <th style="width: 4%;" class="center">SL</th>
                    <th style="width: 10%;">Date</th>
                    <th style="width: 8%;">Type</th>
                    <th style="width: 16%;">Invoice / Receipt No.</th>
                    <th style="width: 14%;">Job No.</th>
                    <th style="width: 21%;">Description</th>
                    <th style="width: 9%;" class="num">Debit ({{ $currency }})</th>
                    <th style="width: 9%;" class="num">Credit ({{ $currency }})</th>
                    <th style="width: 9%;" class="num">Balance ({{ $currency }})</th>
                </tr>
            </thead>
            <tbody>
                @forelse($transactions as $tx)
                    <tr>
                        <td class="center">{{ $tx['sl'] }}</td>
                        <td>{{ $tx['date'] }}</td>
                        <td>{{ $tx['type'] }}</td>
                        <td>{{ $tx['number'] }}</td>
                        <td>{{ $tx['job_no'] }}</td>
                        <td>{{ $tx['description'] }}</td>
                        <td class="num">{{ $tx['debit'] }}</td>
                        <td class="num">{{ $tx['credit'] }}</td>
                        <td class="num fw-bold">{{ $tx['balance'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="center" style="padding: 14px; color: #64748b;">No transactions recorded up to {{ $statementDate }}.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        <!-- Aging Report -->
        <div class="sec-bar sec-bar-dark">AGING REPORT — OUTSTANDING INVOICES ONLY</div>
        <table class="grid-table">
            <thead>
                <tr>
                    <th class="center">Current<br>(0–30 Days)</th>
                    <th class="center">31–60 Days</th>
                    <th class="center">61–90 Days</th>
                    <th class="center">91–120 Days</th>
                    <th class="center">121–180 Days</th>
                    <th class="center">181+ Days</th>
                    <th class="center">Total Outstanding</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="center num">{{ number_format($agingSummary['current'], 2) }}</td>
                    <td class="center num">{{ number_format($agingSummary['days_31_60'], 2) }}</td>
                    <td class="center num">{{ number_format($agingSummary['days_61_90'], 2) }}</td>
                    <td class="center num">{{ number_format($agingSummary['days_91_120'], 2) }}</td>
                    <td class="center num">{{ number_format($agingSummary['days_121_180'], 2) }}</td>
                    <td class="center num">{{ number_format($agingSummary['days_181_plus'], 2) }}</td>
                    <td class="center num fw-bold">{{ number_format($agingSummary['total_outstanding'], 2) }}</td>
                </tr>
            </tbody>
        </table>

        <!-- Outstanding Invoice Details -->
        <div class="sec-bar">OUTSTANDING INVOICE DETAILS</div>
        <table class="grid-table">
            <thead>
                <tr>
                    <th style="width: 17%;">Invoice No.</th>
                    <th style="width: 16%;">Job No.</th>
                    <th style="width: 12%;">Invoice Date</th>
                    <th style="width: 12%;">Due Date</th>
                    <th style="width: 7%;" class="center">Days</th>
                    <th style="width: 9%;" class="num">Invoice</th>
                    <th style="width: 9%;" class="num">Paid</th>
                    <th style="width: 10%;" class="num">Outstanding</th>
                    <th style="width: 8%;" class="center">Aging</th>
                </tr>
            </thead>
            <tbody>
                @forelse($outstandingInvoices as $oi)
                    <tr>
                        <td>{{ $oi['invoice_no'] }}</td>
                        <td>{{ $oi['job_no'] }}</td>
                        <td>{{ $oi['invoice_date'] }}</td>
                        <td>{{ $oi['due_date'] }}</td>
                        <td class="center">{{ $oi['days'] }}</td>
                        <td class="num">{{ number_format($oi['invoice_amount'], 2) }}</td>
                        <td class="num">{{ $oi['paid_amount'] > 0 ? number_format($oi['paid_amount'], 2) : '—' }}</td>
                        <td class="num fw-bold">{{ number_format($oi['outstanding'], 2) }}</td>
                        <td class="center">{{ $oi['aging_bucket'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="center" style="padding: 12px; color: #64748b;">No outstanding invoices as of {{ $statementDate }}.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        <!-- Remarks & Summary Totals -->
        <div class="bottom-split">
            <div class="remarks-box">
                <div class="remarks-title">Remarks</div>
                <ol class="remarks-list">
                    <li>This statement shows invoices, payments, debit notes and credit notes up to {{ $statementDate }}.</li>
                    <li>Please arrange the outstanding balance at your earliest convenience.</li>
                    <li>For any discrepancy, please contact us within 7 days.</li>
                </ol>
            </div>

            <table class="totals-box">
                <tr>
                    <td class="t-lbl">Total Debit ({{ $currency }})</td>
                    <td class="t-val">{{ number_format($totalDebit, 2) }}</td>
                </tr>
                <tr>
                    <td class="t-lbl">Total Credit ({{ $currency }})</td>
                    <td class="t-val">{{ number_format($totalCredit, 2) }}</td>
                </tr>
                <tr class="grand-row">
                    <td>OUTSTANDING BALANCE ({{ $currency }})</td>
                    <td class="num">{{ number_format($outstandingBalance, 2) }}</td>
                </tr>
            </table>
        </div>

        <!-- Signatures -->
        <table class="sig-table">
            <thead>
                <tr>
                    <th>Prepared By</th>
                    <th>Authorized Signature</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="sig-space"></td>
                    <td class="sig-space"></td>
                </tr>
                <tr>
                    <td>Name: {{ $preparedByName ?: '_______________________' }}</td>
                    <td>Name: _______________________</td>
                </tr>
                <tr>
                    <td>Date: {{ $statementDate }}</td>
                    <td>Date: _______________________</td>
                </tr>
            </tbody>
        </table>

        <div class="tagline">CONNECTING BUSINESSES ACROSS THE WORLD</div>

        <div class="doc-footer">
            <span>FreitX Freight Forwarding ERP</span>
            <span>Page 1</span>
        </div>
    </div>
</body>
</html>
