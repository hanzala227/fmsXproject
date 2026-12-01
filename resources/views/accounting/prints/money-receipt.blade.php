<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>MONEY RECEIPT - {{ $receiptNo }}</title>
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
        margin-bottom: 8px;
    }
    .title-meta-table td {
        vertical-align: middle;
    }
    .doc-main-title {
        font-size: 24px;
        font-weight: 900;
        color: #0b3b70;
        letter-spacing: 0.5px;
        text-transform: uppercase;
        line-height: 1;
    }
    .meta-box-table {
        width: 260px;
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
        font-weight: 600;
        background: #ffffff;
    }

    /* ── 3. Received With Thanks Banner ── */
    .thanks-banner {
        width: 100%;
        background: #dcecf9;
        color: #1769aa;
        border: 1px solid #b8cbdc;
        text-align: center;
        font-size: 11px;
        font-weight: 800;
        letter-spacing: 3px;
        padding: 5px 0;
        margin-bottom: 10px;
        text-transform: uppercase;
    }

    /* ── 4. Two-Column Cards (Pure White Background) ── */
    .two-cards-table {
        width: 100%;
        border-collapse: collapse;
        border: 1px solid #b8cbdc;
        margin-bottom: 10px;
        table-layout: fixed;
        background: #ffffff;
    }
    .two-cards-table th {
        background: #ffffff;
        color: #0b3b70;
        font-size: 9px;
        font-weight: 800;
        text-transform: uppercase;
        padding: 5px 8px;
        border: 1px solid #b8cbdc;
        border-bottom: 1.5px solid #0b3b70;
        text-align: left;
        letter-spacing: 0.3px;
    }
    .two-cards-table td {
        border: 1px solid #b8cbdc;
        padding: 6px 8px;
        vertical-align: top;
        font-size: 8.5px;
        line-height: 1.4;
        color: #1f2d3d;
        background: #ffffff;
    }
    .party-name-highlight {
        font-size: 9.5px;
        font-weight: 800;
        color: #1f2d3d;
        margin-bottom: 2px;
    }
    .field-row {
        margin-bottom: 2px;
    }
    .field-label {
        font-weight: 700;
        color: #1f2d3d;
    }

    /* ── 5. Amount in Words Box ── */
    .amount-words-table {
        width: 100%;
        border-collapse: collapse;
        border: 1px solid #b8cbdc;
        margin-bottom: 10px;
        background: #ffffff;
    }
    .amount-words-table td {
        border: 1px solid #b8cbdc;
        padding: 5px 8px;
        font-size: 8.5px;
    }
    .amount-words-table td.lbl {
        background: #dcecf9;
        color: #1f2d3d;
        font-weight: 700;
        width: 110px;
        white-space: nowrap;
    }
    .amount-words-table td.val {
        color: #1f2d3d;
        font-weight: 700;
        background: #ffffff;
    }

    /* ── 6. Settlement Allocation Table ── */
    .alloc-table {
        width: 100%;
        border-collapse: collapse;
        border: 1px solid #b8cbdc;
        margin-bottom: 6px;
    }
    .alloc-table th {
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
    .alloc-table td {
        border: 1px solid #b8cbdc;
        padding: 4px 4px;
        font-size: 8px;
        color: #1f2d3d;
        vertical-align: middle;
    }
    .alloc-table td.num {
        text-align: right;
    }
    .alloc-table td.center {
        text-align: center;
    }
    .alloc-table tr:nth-child(even) td {
        background: #f4f9fd;
    }
    .alloc-table tr.total-row td {
        background: #ffffff;
        font-weight: 700;
        border-top: 1.5px solid #0b3b70;
        border-bottom: 1.5px solid #0b3b70;
    }
    .alloc-table tr.blank-row td {
        height: 20px;
        background: #ffffff;
    }

    /* Total Received Row */
    .total-callout-table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 10px;
    }
    .total-callout-table td {
        vertical-align: middle;
        padding: 4px 2px;
    }
    .total-callout-left {
        font-size: 9.5px;
        font-weight: 800;
        color: #1f2d3d;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }
    .total-callout-val {
        font-size: 10px;
        font-weight: 800;
        color: #1f2d3d;
        text-align: right;
    }

    /* ── 7. Remarks & Dual Signatures (with SIGN / CHOP / SEAL) ── */
    .remarks-sign-table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 8px;
    }
    .remarks-sign-table td {
        vertical-align: top;
    }
    .remarks-box {
        border: 1px solid #b8cbdc;
        padding: 6px 8px;
        background: #ffffff;
        min-height: 58px;
        margin-right: 12px;
    }
    .remarks-title {
        font-size: 8.5px;
        font-weight: 800;
        color: #1f2d3d;
        margin-bottom: 3px;
        text-transform: uppercase;
    }
    .remarks-body {
        font-size: 8px;
        color: #1f2d3d;
        line-height: 1.4;
    }
    .signature-grid {
        width: 100%;
        border-collapse: collapse;
    }
    .signature-grid td {
        width: 50%;
        vertical-align: top;
        padding: 0 6px;
    }
    .sign-header {
        font-size: 9px;
        font-weight: 800;
        color: #0b3b70;
        margin-bottom: 18px;
    }
    .sign-field-line {
        font-size: 8px;
        color: #1f2d3d;
        margin-bottom: 3px;
    }
    .seal-box-placeholder {
        display: inline-block;
        border: 1px dashed #b8cbdc;
        border-radius: 4px;
        padding: 2px 6px;
        font-size: 7.5px;
        color: #607d94;
        margin-top: 3px;
    }

    /* ── 8. System Disclaimer & Document Footer ── */
    .system-disclaimer-bar {
        font-size: 8.5px;
        font-weight: 700;
        color: #1f2d3d;
        letter-spacing: 0.5px;
        margin-top: 8px;
        padding-top: 6px;
        border-top: 1px solid #b8cbdc;
        display: flex;
        align-items: center;
        gap: 6px;
    }
    .system-check-box {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 12px;
        height: 12px;
        border: 1.5px solid #1f2d3d;
        font-size: 9px;
        font-weight: 900;
        line-height: 1;
        color: #1f2d3d;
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
        <i class="fa fa-money"></i> Money Receipt — {{ $receiptNo }}
    </div>
    <div class="actions">
        <button class="btn-action" onclick="window.print()"><i class="fa fa-print"></i> Print Receipt</button>
        <button class="btn-action secondary" onclick="window.close()"><i class="fa fa-times"></i> Close</button>
    </div>
</div>

<div class="document-page">
    <div>
        <!-- 1. Header Block with Dynamic Logo & Branding -->
        <table class="header-table">
            <tr>
                <td style="width:25%;">
                    @if(!empty($companyLogo))
                        <img src="{{ $companyLogo }}" alt="{{ $companyName ?? 'Company Logo' }}" style="max-height: 48px; max-width: 150px; object-fit: contain;">
                    @else
                        <div class="brand-logo-txt">FreitX</div>
                        <div class="brand-tagline">FREIGHT FORWARDING ERP</div>
                    @endif
                </td>
                <td style="width:50%;">
                    <div class="company-info-block">
                        <div class="comp-name">{{ $companyName ?? ($company->name ?? 'Silk Container Lines Ltd') }}</div>
                        <div>House 12, Road 5, Block A, Mirpur-11</div>
                        <div>Dhaka 1216, Bangladesh</div>
                        <div>Tel: +880 2 9000000 | info@silkcontainer.com</div>
                        <div>www.silkcontainer.com</div>
                    </div>
                </td>
                <td style="width:25%;">
                    <div class="scope-info-block">
                        <div>OCEAN &nbsp; AIR &nbsp; LAND / RORO</div>
                        <div>WAREHOUSING &nbsp; CUSTOMS CLEARANCE</div>
                    </div>
                </td>
            </tr>
        </table>

        <div class="header-divider-line"></div>

        <!-- 2. Title & Metadata Bar (With HBL No.) -->
        <table class="title-meta-table">
            <tr>
                <td>
                    <div class="doc-main-title">MONEY RECEIPT</div>
                </td>
                <td style="text-align:right;">
                    <table class="meta-box-table">
                        <tr>
                            <td class="meta-label">Receipt No.</td>
                            <td class="meta-val">{{ $receiptNo }}</td>
                        </tr>
                        <tr>
                            <td class="meta-label">Receipt Date</td>
                            <td class="meta-val">{{ $receiptDate }}</td>
                        </tr>
                        <tr>
                            <td class="meta-label">Payment Mode</td>
                            <td class="meta-val">{{ $paymentMode }}</td>
                        </tr>
                        <tr>
                            <td class="meta-label">HBL No.</td>
                            <td class="meta-val">{{ $hblNo ?? $referenceNo }}</td>
                        </tr>
                        <tr>
                            <td class="meta-label">Job / Invoice No.</td>
                            <td class="meta-val">{{ $jobInvoiceNo }}</td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>

        <!-- 3. Received With Thanks Banner -->
        <div class="thanks-banner">R E C E I V E D &nbsp; W I T H &nbsp; T H A N K S</div>

        <!-- 4. Two-Column Cards: Received From & Payment Details (Pure White Background) -->
        <table class="two-cards-table">
            <thead>
                <tr>
                    <th style="width:50%;">Received From</th>
                    <th style="width:50%;">Payment Details</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>
                        <div class="party-name-highlight"><strong>{{ $customerInfo['name'] ?? '—' }}</strong></div>
                        <div class="field-row">{{ $customerInfo['address'] ?? '—' }}</div>
                        <div class="field-row">
                            <span class="field-label">Contact:</span> {{ $customerInfo['contact'] ?? '—' }} &nbsp;&nbsp;&nbsp;&nbsp;
                            <span class="field-label">Phone:</span> {{ $customerInfo['phone'] ?? '—' }}
                        </div>
                        <div class="field-row">
                            <span class="field-label">Email:</span> {{ $customerInfo['email'] ?? '—' }}
                        </div>
                        <div class="field-row">
                            <span class="field-label">TIN:</span> {{ $customerInfo['tin'] ?? '—' }}
                        </div>
                    </td>
                    <td>
                        <div class="field-row"><span class="field-label">Bank Name:</span> {{ $bankInfo['bank_name'] ?? 'Dutch-Bangla Bank Limited' }}</div>
                        <div class="field-row"><span class="field-label">Account Name:</span> {{ $bankInfo['account_name'] ?? 'Silk Container Lines Ltd' }}</div>
                        <div class="field-row"><span class="field-label">Account No.:</span> {{ $bankInfo['account_no'] ?? '1234567890123' }}</div>
                        <div class="field-row"><span class="field-label">Branch:</span> {{ $bankInfo['branch'] ?? 'Corporate Branch, Dhaka' }}</div>
                        <div class="field-row"><span class="field-label">SWIFT Code:</span> {{ $bankInfo['swift_code'] ?? 'DBBLBDDH' }}</div>
                        <div class="field-row"><span class="field-label">Currency:</span> {{ $currencyCode ?? 'USD' }}</div>
                    </td>
                </tr>
            </tbody>
        </table>

        <!-- 5. Amount in Words Box -->
        <table class="amount-words-table">
            <tr>
                <td class="lbl">Amount in Words</td>
                <td class="val">{{ $amountInWords }}</td>
            </tr>
        </table>

        <!-- 6. Settlement Allocation Table -->
        <table class="alloc-table">
            <thead>
                <tr>
                    <th style="width:4%;text-align:center;">SL</th>
                    <th style="width:23%;">Description</th>
                    <th style="width:15%;">Invoice No.</th>
                    <th style="width:10%;">Invoice Date</th>
                    <th style="width:13%;">Job No.</th>
                    <th style="width:13%;">HBL / HAWBL No.</th>
                    <th style="width:6%;text-align:right;">Amount<br>({{ $currencyCode ?? 'USD' }})</th>
                    <th style="width:6%;text-align:right;">Discount<br>({{ $currencyCode ?? 'USD' }})</th>
                    <th style="width:4%;text-align:right;">TDS<br>({{ $currencyCode ?? 'USD' }})</th>
                    <th style="width:6%;text-align:right;">Received<br>({{ $currencyCode ?? 'USD' }})</th>
                </tr>
            </thead>
            <tbody>
                @forelse($allocations as $row)
                <tr>
                    <td class="center">{{ $row['sl'] }}</td>
                    <td>{{ $row['description'] }}</td>
                    <td style="color:#0b3b70;">{{ $row['invoice_no'] }}</td>
                    <td>{{ $row['invoice_date'] }}</td>
                    <td>{{ $row['job_no'] }}</td>
                    <td>{{ $row['hbl_no'] }}</td>
                    <td class="num">{{ number_format($row['amount'], 2) }}</td>
                    <td class="num">{{ number_format($row['discount'], 2) }}</td>
                    <td class="num">{{ number_format($row['tds'], 2) }}</td>
                    <td class="num" style="font-weight:700;">{{ number_format($row['received'], 2) }}</td>
                </tr>
                @empty
                <tr>
                    <td colspan="10" style="text-align:center;padding:12px;color:#607d94;">No settlement allocations found.</td>
                </tr>
                @endforelse

                @php
                    $blankRowsNeeded = max(0, 4 - count($allocations));
                @endphp
                @for($b = 0; $b < $blankRowsNeeded; $b++)
                <tr class="blank-row">
                    <td class="center">{{ count($allocations) + $b + 1 }}</td>
                    <td>&nbsp;</td><td></td><td></td><td></td><td></td><td></td><td></td><td></td><td></td>
                </tr>
                @endfor

                <tr class="total-row">
                    <td colspan="6" style="text-align:right;font-weight:800;color:#0b3b70;">TOTAL ({{ $currencyCode ?? 'USD' }})</td>
                    <td class="num" style="color:#0b3b70;font-weight:800;">{{ number_format($totalAmount, 2) }}</td>
                    <td class="num" style="color:#0b3b70;font-weight:800;">{{ number_format($totalDiscount, 2) }}</td>
                    <td class="num" style="color:#0b3b70;font-weight:800;">{{ number_format($totalTds, 2) }}</td>
                    <td class="num" style="color:#0b3b70;font-weight:800;">{{ number_format($totalReceived, 2) }}</td>
                </tr>
            </tbody>
        </table>

        <!-- Total Received Row -->
        <table class="total-callout-table">
            <tr>
                <td class="total-callout-left">TOTAL RECEIVED ({{ $currencyCode ?? 'USD' }})</td>
                <td class="total-callout-val">{{ $currencyCode ?? 'USD' }} {{ number_format($totalReceived, 2) }}</td>
            </tr>
        </table>

        <!-- 7. Remarks & Dual Signatures (With SIGN / CHOP / SEAL) -->
        <table class="remarks-sign-table">
            <tr>
                <td style="width:48%;">
                    <div class="remarks-box">
                        <div class="remarks-title">REMARKS</div>
                        <div class="remarks-body">
                            {{ $remarks }}
                        </div>
                    </div>
                </td>
                <td style="width:52%;">
                    <table class="signature-grid">
                        <tr>
                            <td>
                                <div class="sign-header">Prepared By</div>
                                <div class="sign-field-line">________________________</div>
                                <div class="sign-field-line">Name: __________________</div>
                                <div class="sign-field-line">Date: &nbsp;__________________</div>
                            </td>
                            <td>
                                <div class="sign-header">SIGN / CHOP / SEAL</div>
                                <div class="sign-field-line">________________________</div>
                                <div class="sign-field-line">Name: __________________</div>
                                <div class="sign-field-line">Date: &nbsp;__________________</div>
                                <div class="seal-box-placeholder">[ Company Chop / Seal ]</div>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
    </div>

    <!-- 8. Footer (Slogan removed as requested; System disclaimer added) -->
    <div>
        <div class="system-disclaimer-bar">
            <span class="system-check-box">&#10003;</span> THIS IS A SYSTEM-GENERATED DOCUMENT
        </div>
        <div class="doc-footer-meta">
            <div>FreitX Freight Forwarding ERP</div>
            <div>Page 1</div>
        </div>
    </div>
</div>

</body>
</html>
