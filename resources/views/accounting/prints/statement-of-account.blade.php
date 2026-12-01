<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>STATEMENT OF ACCOUNT - {{ $statementNo }}</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
<style>
    @page {
        size: A4 portrait;
        margin: 10mm 12mm;
    }
    * {
        box-sizing: border-box;
        margin: 0;
        padding: 0;
    }
    body {
        font-family: Arial, Helvetica, sans-serif;
        font-size: 8.5px;
        color: #1f2d3d;
        background: #525659;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }

    /* Screen-only top toolbar */
    .screen-toolbar {
        width: 820px;
        margin: 12px auto 8px auto;
        display: flex;
        justify-content: space-between;
        align-items: center;
        background: #0b3b70;
        padding: 8px 16px;
        border-radius: 6px;
        box-shadow: 0 4px 10px rgba(0,0,0,0.3);
    }
    .screen-toolbar .title {
        color: #ffffff;
        font-size: 12px;
        font-weight: 700;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .screen-toolbar .actions {
        display: flex;
        gap: 8px;
    }
    .btn-action {
        background: #1769aa;
        color: #ffffff;
        border: none;
        padding: 5px 14px;
        font-size: 11px;
        font-weight: 700;
        border-radius: 4px;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        text-decoration: none;
        transition: background 0.15s;
    }
    .btn-action:hover { background: #0b3b70; }
    .btn-action.secondary {
        background: #2f455c;
        color: #e2e8f0;
    }
    .btn-action.secondary:hover { background: #1f2d3d; }

    /* A4 Document Container */
    .document-page {
        width: 820px;
        min-height: 1140px;
        margin: 0 auto 20px auto;
        background: #ffffff;
        padding: 28px 34px 22px 34px;
        box-shadow: 0 8px 24px rgba(0,0,0,0.25);
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        position: relative;
    }

    /* ── 1. Top Header ── */
    .header-table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 4px;
    }
    .header-table td {
        vertical-align: top;
    }
    .brand-logo-txt {
        font-size: 26px;
        font-weight: 900;
        line-height: 1;
        letter-spacing: -0.5px;
        color: #0b3b70;
    }
    .brand-tagline {
        font-size: 8.5px;
        font-weight: 800;
        color: #1769aa;
        letter-spacing: 0.6px;
        margin-top: 4px;
        line-height: 1.2;
    }
    .company-info-block {
        text-align: center;
        font-size: 8.5px;
        color: #1f2d3d;
        line-height: 1.35;
    }
    .company-info-block .comp-name {
        font-size: 12px;
        font-weight: 800;
        color: #0b3b70;
        margin-bottom: 2px;
    }
    .scope-info-block {
        text-align: right;
        font-size: 8px;
        font-weight: 800;
        color: #1f2d3d;
        line-height: 1.4;
        letter-spacing: 0.3px;
    }
    .header-divider-line {
        border-bottom: 1.5px solid #b8cbdc;
        margin: 6px 0 10px 0;
    }

    /* ── 2. Title & Metadata Bar ── */
    .title-meta-table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 10px;
    }
    .title-meta-table td {
        vertical-align: middle;
    }
    .doc-main-title {
        font-size: 22px;
        font-weight: 900;
        color: #0b3b70;
        letter-spacing: 0.5px;
        text-transform: uppercase;
        line-height: 1;
    }
    .meta-box-table {
        width: 250px;
        border-collapse: collapse;
        border: 1px solid #b8cbdc;
        font-size: 8.5px;
        margin-left: auto;
    }
    .meta-box-table td {
        border: 1px solid #b8cbdc;
        padding: 3px 6px;
        line-height: 1.25;
    }
    .meta-box-table td.meta-label {
        background: #dcecf9;
        color: #1f2d3d;
        font-weight: 700;
        width: 105px;
    }
    .meta-box-table td.meta-val {
        color: #1f2d3d;
        font-weight: 700;
        background: #ffffff;
    }

    /* ── 3. Customer Information Card ── */
    .customer-card-table {
        width: 100%;
        border-collapse: collapse;
        border: 1px solid #b8cbdc;
        margin-bottom: 10px;
    }
    .customer-card-table th {
        background: #dcecf9;
        color: #0b3b70;
        font-size: 9px;
        font-weight: 800;
        text-transform: uppercase;
        padding: 4px 8px;
        border: 1px solid #b8cbdc;
        text-align: left;
        letter-spacing: 0.3px;
    }
    .customer-card-table td {
        border: 1px solid #b8cbdc;
        padding: 6px 8px;
        vertical-align: top;
        font-size: 8.5px;
        color: #1f2d3d;
        background: #ffffff;
        line-height: 1.4;
    }
    .customer-card-table .f-label {
        font-weight: 700;
        color: #1f2d3d;
        width: 105px;
        display: inline-block;
    }

    /* Section Headings */
    .section-title {
        font-size: 9px;
        font-weight: 800;
        color: #0b3b70;
        text-transform: uppercase;
        letter-spacing: 0.4px;
        margin-bottom: 4px;
        display: flex;
        align-items: center;
        gap: 5px;
    }

    /* ── 4. Transaction Details Table ── */
    .data-table {
        width: 100%;
        border-collapse: collapse;
        border: 1px solid #b8cbdc;
        margin-bottom: 10px;
    }
    .data-table th {
        background: #0b3b70;
        color: #ffffff;
        font-size: 8px;
        font-weight: 800;
        padding: 5px 4px;
        border: 1px solid #0b3b70;
        text-transform: uppercase;
        letter-spacing: 0.2px;
        text-align: left;
    }
    .data-table td {
        border: 1px solid #b8cbdc;
        padding: 4px 4px;
        font-size: 8px;
        color: #1f2d3d;
        vertical-align: middle;
    }
    .data-table td.num {
        text-align: right;
    }
    .data-table td.center {
        text-align: center;
    }
    .data-table tr:nth-child(even) td {
        background: #f4f9fd;
    }

    /* ── 5. Aging Summary Table ── */
    .aging-table {
        width: 100%;
        border-collapse: collapse;
        border: 1px solid #b8cbdc;
        margin-bottom: 10px;
        text-align: center;
    }
    .aging-table th {
        background: #0b3b70;
        color: #ffffff;
        font-size: 8px;
        font-weight: 800;
        padding: 5px 4px;
        border: 1px solid #0b3b70;
        text-transform: uppercase;
    }
    .aging-table td {
        border: 1px solid #b8cbdc;
        padding: 5px 4px;
        font-size: 8.5px;
        font-weight: 700;
        color: #1f2d3d;
        background: #ffffff;
    }
    .aging-table td.highlight {
        background: #dcecf9;
        color: #0b3b70;
        font-weight: 800;
    }

    /* ── 6. Outstanding Invoices Table ── */
    .outstanding-table {
        width: 100%;
        border-collapse: collapse;
        border: 1px solid #b8cbdc;
        margin-bottom: 10px;
    }
    .outstanding-table th {
        background: #0b3b70;
        color: #ffffff;
        font-size: 8px;
        font-weight: 800;
        padding: 5px 4px;
        border: 1px solid #0b3b70;
        text-transform: uppercase;
        text-align: left;
    }
    .outstanding-table td {
        border: 1px solid #b8cbdc;
        padding: 4px 4px;
        font-size: 8px;
        color: #1f2d3d;
    }
    .outstanding-table td.num {
        text-align: right;
    }
    .outstanding-table tr:nth-child(even) td {
        background: #f4f9fd;
    }

    /* ── 7. Remarks & Totals Summary ── */
    .bottom-split-table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 8px;
    }
    .bottom-split-table td {
        vertical-align: top;
    }
    .remarks-box {
        border: 1px solid #b8cbdc;
        padding: 6px 8px;
        background: #ffffff;
        min-height: 52px;
        margin-right: 12px;
    }
    .remarks-title {
        font-size: 8.5px;
        font-weight: 800;
        color: #0b3b70;
        margin-bottom: 3px;
        text-transform: uppercase;
    }
    .remarks-body {
        font-size: 8px;
        color: #1f2d3d;
        line-height: 1.4;
    }
    .summary-box-table {
        width: 100%;
        border-collapse: collapse;
        border: 1px solid #b8cbdc;
        font-size: 8.5px;
    }
    .summary-box-table td {
        border: 1px solid #b8cbdc;
        padding: 4px 8px;
    }
    .summary-box-table td.lbl {
        background: #dcecf9;
        color: #1f2d3d;
        font-weight: 700;
        width: 55%;
    }
    .summary-box-table td.val {
        text-align: right;
        font-weight: 700;
        color: #1f2d3d;
        background: #ffffff;
    }
    .summary-box-table tr.grand-row td.lbl {
        background: #0b3b70;
        color: #ffffff;
        font-weight: 800;
        font-size: 9px;
    }
    .summary-box-table tr.grand-row td.val {
        background: #0b3b70;
        color: #ffffff;
        font-weight: 800;
        font-size: 10px;
    }

    /* ── 8. Dual Signatures ── */
    .signature-table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 10px;
        margin-bottom: 10px;
    }
    .signature-table td {
        width: 50%;
        vertical-align: top;
        padding: 0 10px;
    }
    .sign-header {
        font-size: 9px;
        font-weight: 800;
        color: #0b3b70;
        margin-bottom: 24px;
    }
    .sign-field-line {
        font-size: 8.5px;
        color: #1f2d3d;
        margin-bottom: 3px;
    }

    /* ── 9. Slogan & Document Footer ── */
    .slogan-banner {
        text-align: left;
        font-size: 9px;
        font-weight: 800;
        color: #1769aa;
        letter-spacing: 1.2px;
        text-transform: uppercase;
        margin-top: 6px;
        padding-top: 6px;
        border-top: 1px solid #b8cbdc;
    }
    .doc-footer-meta {
        display: flex;
        justify-content: space-between;
        align-items: center;
        font-size: 8px;
        color: #607d94;
        margin-top: 4px;
    }

    @media print {
        body {
            background: #ffffff !important;
            padding: 0 !important;
        }
        .screen-toolbar {
            display: none !important;
        }
        .document-page {
            box-shadow: none !important;
            margin: 0 !important;
            width: 100% !important;
            padding: 0 !important;
        }
    }
</style>
</head>
<body>

<!-- Screen-only top action bar -->
<div class="screen-toolbar">
    <div class="title">
        <i class="fa fa-file-text-o"></i> Statement of Account — {{ $statementNo }}
    </div>
    <div class="actions">
        <button class="btn-action" onclick="window.print()"><i class="fa fa-print"></i> Print Statement</button>
        <button class="btn-action secondary" onclick="window.close()"><i class="fa fa-times"></i> Close</button>
    </div>
</div>

<div class="document-page">
    <div>
        <!-- 1. Header Block -->
        <table class="header-table">
            <tr>
                <td style="width:25%;">
                    @if(!empty($companyLogo))
                        <img src="{{ $companyLogo }}" alt="{{ $companyName }}" style="max-height: 48px; max-width: 150px; object-fit: contain;">
                    @else
                        <div class="brand-logo-txt"><span style="color:#0b3b70;">Freit</span><span style="color:#0284c7;">X</span></div>
                        <div class="brand-tagline">FREIGHT FORWARDING<br>ERP</div>
                    @endif
                </td>
                <td style="width:50%;">
                    <div class="company-info-block">
                        <div class="comp-name">{{ $companyName }} &nbsp;<span style="font-size:9.5px;color:#2563eb;font-weight:800;">[AR]</span></div>
                        <div>House 12, Road 5, Block A, Mirpur-11</div>
                        <div>Dhaka 1216, Bangladesh</div>
                        <div>Tel: +880 2 9000000 | Email: info@silkcontainer.com</div>
                        <div>www.silkcontainer.com</div>
                    </div>
                </td>
                <td style="width:25%;">
                    <div class="scope-info-block">
                        <div>OCEAN &nbsp; AIR &nbsp; LAND / RORO &nbsp; WAREHOUSE</div>
                        <div>CUSTOMS</div>
                        <div style="margin-top:4px;font-size:7.5px;color:#64748b;letter-spacing:0.2px;">BDT &mdash; LOCAL INV | USD &mdash; OVERSEAS</div>
                    </div>
                </td>
            </tr>
        </table>

        <div class="header-divider-line"></div>

        <!-- 2. Title & Period -->
        <table class="title-meta-table">
            <tr>
                <td>
                    <div class="doc-main-title">STATEMENT OF ACCOUNT</div>
                    <div style="font-size:11px;font-weight:900;color:#0b3b70;margin-top:4px;letter-spacing:0.8px;">
                        PERIOD &mdash; {{ $periodText }}
                    </div>
                </td>
                <td style="text-align:right;">
                    <div style="font-size:9px;color:#64748b;font-weight:600;">
                        Statement Date: <strong style="color:#0b3b70;">{{ $statementDate }}</strong> &nbsp;|&nbsp; Currency: <strong style="color:#0b3b70;">{{ $currency }}</strong>
                    </div>
                </td>
            </tr>
        </table>

        <!-- 3. Customer Information Card -->
        <table class="customer-card-table">
            <thead>
                <tr>
                    <th colspan="2">
                        <div style="display:flex;justify-content:space-between;align-items:center;">
                            <span>CUSTOMER INFORMATION</span>
                            <span style="font-size:8px;font-weight:700;color:#1e40af;background:#dbeafe;padding:1px 6px;border-radius:2px;">USD / BDT</span>
                        </div>
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td style="width:50%;">
                        <div><span class="f-label">Customer Code</span> <strong>{{ $customerInfo['code'] ?? '—' }}</strong></div>
                        <div style="margin-top:3px;"><span class="f-label">Customer Name</span> <strong>{{ $customerInfo['name'] ?? '—' }}</strong></div>
                        <div style="margin-top:3px;"><span class="f-label">Address</span> {{ $customerInfo['address'] ?? '—' }}</div>
                    </td>
                    <td style="width:50%;">
                        <div><span class="f-label">Contact Person</span> {{ $customerInfo['contact'] ?? '—' }}</div>
                        <div style="margin-top:3px;"><span class="f-label">Phone</span> {{ $customerInfo['phone'] ?? '—' }}</div>
                        <div style="margin-top:3px;"><span class="f-label">Email</span> {{ $customerInfo['email'] ?? '—' }}</div>
                    </td>
                </tr>
            </tbody>
        </table>

        <!-- 4. Transaction Details Table -->
        <div class="section-title">TRANSACTION DETAILS — INVOICES, PAYMENTS, DEBIT &amp; CREDIT NOTES</div>
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width:3%;text-align:center;">SL</th>
                    <th style="width:9%;">Date</th>
                    <th style="width:8%;">Type</th>
                    <th style="width:16%;">Invoice / Receipt No.</th>
                    <th style="width:15%;">HBL No.</th>
                    <th style="width:19%;">Description</th>
                    <th style="width:6%;text-align:center;">Days</th>
                    <th style="width:8%;text-align:right;">Debit (USD)</th>
                    <th style="width:8%;text-align:right;">Credit (USD)</th>
                    <th style="width:8%;text-align:right;">Balance (USD)</th>
                </tr>
            </thead>
            <tbody>
                @forelse($transactions as $tx)
                <tr>
                    <td class="center">{{ $tx['sl'] }}</td>
                    <td>{{ $tx['date'] }}</td>
                    <td>{{ $tx['type'] }}</td>
                    <td style="font-weight:600;color:#0b3b70;">{{ $tx['number'] }}</td>
                    <td>{{ $tx['hbl_no'] ?? ($tx['job_no'] ?? '—') }}</td>
                    <td>{{ $tx['description'] }}</td>
                    <td style="text-align:center;">{{ $tx['days'] ?? '—' }}</td>
                    <td class="num">{{ $tx['debit'] }}</td>
                    <td class="num">{{ $tx['credit'] }}</td>
                    <td class="num" style="font-weight:700;">{{ $tx['balance'] }}</td>
                </tr>
                @empty
                <tr>
                    <td colspan="9" style="text-align:center;padding:12px;color:#607d94;">No transaction history found for this period.</td>
                </tr>
                @endforelse
            </tbody>
        </table>

        <!-- 5. Aging Summary Table -->
        <div class="section-title">AGING REPORT — OUTSTANDING INVOICES ONLY</div>
        <table class="aging-table">
            <thead>
                <tr>
                    <th style="width:14%;">Current<br>(0–30 Days)</th>
                    <th style="width:14%;">31–60 Days</th>
                    <th style="width:14%;">61–90 Days</th>
                    <th style="width:14%;">91–120 Days</th>
                    <th style="width:14%;">121–180 Days</th>
                    <th style="width:14%;">181+ Days</th>
                    <th style="width:16%;">Total Outstanding</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>{{ number_format($agingSummary['current'] ?? 0, 2) }}</td>
                    <td>{{ number_format($agingSummary['days_31_60'] ?? 0, 2) }}</td>
                    <td>{{ number_format($agingSummary['days_61_90'] ?? 0, 2) }}</td>
                    <td>{{ number_format($agingSummary['days_91_120'] ?? 0, 2) }}</td>
                    <td>{{ number_format($agingSummary['days_121_180'] ?? 0, 2) }}</td>
                    <td>{{ number_format($agingSummary['days_181_plus'] ?? 0, 2) }}</td>
                    <td class="highlight">{{ number_format($agingSummary['total_outstanding'] ?? 0, 2) }}</td>
                </tr>
            </tbody>
        </table>

        <!-- 6. Outstanding Invoice Details Table -->
        <div class="section-title">OUTSTANDING INVOICE DETAILS</div>
        <table class="outstanding-table">
            <thead>
                <tr>
                    <th style="width:17%;">Invoice No.</th>
                    <th style="width:15%;">Job No.</th>
                    <th style="width:11%;">Invoice Date</th>
                    <th style="width:11%;">Due Date</th>
                    <th style="width:6%;text-align:center;">Days</th>
                    <th style="width:11%;text-align:right;">Invoice</th>
                    <th style="width:9%;text-align:right;">Paid</th>
                    <th style="width:11%;text-align:right;">Outstanding</th>
                    <th style="width:9%;text-align:center;">Aging</th>
                </tr>
            </thead>
            <tbody>
                @forelse($outstandingInvoices as $out)
                <tr>
                    <td style="font-weight:600;color:#0b3b70;">{{ $out['invoice_no'] }}</td>
                    <td>{{ $out['job_no'] }}</td>
                    <td>{{ $out['invoice_date'] }}</td>
                    <td>{{ $out['due_date'] }}</td>
                    <td style="text-align:center;">{{ $out['days'] }}</td>
                    <td class="num">{{ number_format($out['invoice_amount'], 2) }}</td>
                    <td class="num">{{ $out['paid_amount'] > 0 ? number_format($out['paid_amount'], 2) : '—' }}</td>
                    <td class="num" style="font-weight:700;">{{ number_format($out['outstanding'], 2) }}</td>
                    <td style="text-align:center;">{{ $out['aging_bucket'] }}</td>
                </tr>
                @empty
                <tr>
                    <td colspan="9" style="text-align:center;padding:10px;color:#607d94;">No outstanding invoices. Account is fully settled.</td>
                </tr>
                @endforelse
            </tbody>
        </table>

        <!-- 7. Remarks & Totals Summary -->
        <table class="bottom-split-table">
            <tr>
                <td style="width:58%;">
                    <div class="remarks-box">
                        <div class="remarks-title">Remarks</div>
                        <div class="remarks-body">
                            Account statement as of {{ $statementDate }}. For any billing inquiries, kindly contact our accounts division.
                        </div>
                    </div>
                </td>
                <td style="width:42%;">
                    <table class="summary-box-table">
                        <tr>
                            <td class="lbl">Total Debit (USD)</td>
                            <td class="val">{{ number_format($totalDebit, 2) }}</td>
                        </tr>
                        <tr>
                            <td class="lbl">Total Credit (USD)</td>
                            <td class="val">{{ number_format($totalCredit, 2) }}</td>
                        </tr>
                        <tr class="grand-row">
                            <td class="lbl">OUTSTANDING BALANCE (USD)</td>
                            <td class="val">{{ number_format($outstandingBalance, 2) }}</td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>

        <!-- 8. BANK DETAILS (BDT / USD) per client markup -->
        <table style="width:100%;border-collapse:collapse;border:1px solid #b8cbdc;margin-top:10px;background:#ffffff;">
            <tr>
                <td style="width:50%;padding:8px 10px;border-right:1px solid #b8cbdc;vertical-align:top;font-size:8.5px;line-height:1.45;">
                    <div style="font-weight:800;color:#0b3b70;font-size:9px;text-transform:uppercase;margin-bottom:5px;letter-spacing:0.3px;">
                        BANK DETAILS (BDT ACCOUNT)
                    </div>
                    <div><span style="font-weight:700;">Bank Name:</span> {{ $bankBdtName }}</div>
                    <div><span style="font-weight:700;">Account Name:</span> {{ $companyName }}</div>
                    <div><span style="font-weight:700;">Account No.:</span> {{ $bankBdtAccount }}</div>
                    <div><span style="font-weight:700;">Routing No.:</span> {{ $bankBdtRouting }}</div>
                    <div><span style="font-weight:700;">Currency:</span> BDT</div>
                    <div><span style="font-weight:700;">Branch:</span> {{ $bankBdtBranch }}</div>
                </td>
                <td style="width:50%;padding:8px 10px;vertical-align:top;font-size:8.5px;line-height:1.45;">
                    <div style="font-weight:800;color:#0b3b70;font-size:9px;text-transform:uppercase;margin-bottom:5px;letter-spacing:0.3px;">
                        BANK DETAILS (USD ACCOUNT)
                    </div>
                    <div><span style="font-weight:700;">Bank Name:</span> {{ $bankUsdName }}</div>
                    <div><span style="font-weight:700;">Account Name:</span> {{ $companyName }}</div>
                    <div><span style="font-weight:700;">Account No.:</span> {{ $bankUsdAccount }}</div>
                    <div><span style="font-weight:700;">SWIFT Code:</span> {{ $bankUsdSwift }}</div>
                    <div><span style="font-weight:700;">Currency:</span> USD</div>
                    <div><span style="font-weight:700;">Branch:</span> {{ $bankUsdBranch }}</div>
                </td>
            </tr>
        </table>

        <!-- 9. Prepared By & System Generated Notice -->
        <div style="display:flex;justify-content:space-between;align-items:center;margin-top:8px;padding:4px 2px;">
            <div style="font-size:9px;font-weight:800;color:#0b3b70;">
                PREPARED BY &mdash; <span style="font-weight:600;color:#1e293b;text-decoration:underline;">{{ $preparedByName }}</span>
            </div>
            <div style="font-size:8.5px;color:#1e293b;font-weight:700;">
                <span style="display:inline-block;width:11px;height:11px;border:1.2px solid #1e293b;text-align:center;line-height:10px;font-size:8.5px;margin-right:5px;vertical-align:middle;">&#10003;</span>
                THIS IS A SYSTEM-GENERATED STATEMENT OF ACCOUNT.
            </div>
        </div>
    </div>
</div>

</body>
</html>
