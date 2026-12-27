<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>DEBIT NOTE - {{ $invoice->invoice_no }}</title>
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
        color: #1e293b;
        background: #525659;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }

    /* Screen-only top toolbar */
    .screen-toolbar {
        width: 794px;
        margin: 12px auto 8px auto;
        display: flex;
        justify-content: space-between;
        align-items: center;
        background: #0f172a;
        padding: 8px 16px;
        border-radius: 6px;
        box-shadow: 0 4px 10px rgba(0,0,0,0.3);
    }
    .screen-toolbar .title {
        color: #f8fafc;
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
        background: #2563eb;
        color: #fff;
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
    .btn-action:hover { background: #1d4ed8; }
    .btn-action.secondary {
        background: #334155;
        color: #e2e8f0;
    }
    .btn-action.secondary:hover { background: #475569; }

    /* A4 Document Container */
    .document-page {
        width: 794px;
        min-height: 1120px;
        margin: 0 auto 20px auto;
        background: #ffffff;
        padding: 28px 32px 24px 32px;
        box-shadow: 0 8px 24px rgba(0,0,0,0.25);
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        position: relative;
    }
    .draft-watermark {
        position: absolute;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%) rotate(-35deg);
        font-size: 150px;
        font-weight: 900;
        color: rgba(120, 120, 120, 0.22);
        letter-spacing: 16px;
        pointer-events: none;
        z-index: 5;
        white-space: nowrap;
        user-select: none;
    }
    @media print {
        .draft-watermark { display: none !important; }
    }

    /* ── 1. Top Header ── */
    .header-table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 6px;
    }
    .header-table td {
        vertical-align: top;
    }
    .brand-logo-txt {
        font-size: 26px;
        font-weight: 900;
        line-height: 1;
        letter-spacing: -0.5px;
    }
    .brand-tagline {
        font-size: 8px;
        font-weight: 800;
        color: #113e6f;
        letter-spacing: 0.8px;
        margin-top: 3px;
        line-height: 1.15;
    }
    .company-info-block {
        text-align: center;
        font-size: 8.5px;
        color: #1e293b;
        line-height: 1.35;
    }
    .company-info-block .comp-name {
        font-size: 11.5px;
        font-weight: 800;
        color: #113e6f;
        margin-bottom: 2px;
    }
    .scope-info-block {
        text-align: right;
        font-size: 8.5px;
        font-weight: 800;
        color: #113e6f;
        line-height: 1.35;
        letter-spacing: 0.3px;
    }
    .header-divider-line {
        border-bottom: 1.5px solid #64748b;
        margin: 4px 0 12px 0;
    }

    /* ── 2. Title & Metadata Bar ── */
    .title-meta-table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 12px;
    }
    .title-meta-table td {
        vertical-align: middle;
    }
    .doc-main-title {
        font-size: 26px;
        font-weight: 900;
        color: #113e6f;
        letter-spacing: 0.5px;
        text-transform: uppercase;
        line-height: 1;
    }
    .meta-box-table {
        width: 260px;
        border-collapse: collapse;
        border: 1px solid #b8c8d5;
        font-size: 8.5px;
        margin-left: auto;
    }
    .meta-box-table td {
        border: 1px solid #b8c8d5;
        padding: 3px 6px;
        line-height: 1.25;
    }
    .meta-box-table td.meta-label {
        background: #dceaf7;
        color: #113e6f;
        font-weight: 700;
        width: 105px;
    }
    .meta-box-table td.meta-val {
        color: #1e293b;
        font-weight: 500;
        background: #ffffff;
    }

    /* ── 3. Three-Column Cards ── */
    .details-table {
        width: 100%;
        border-collapse: collapse;
        border: 1px solid #b8c8d5;
        margin-bottom: 12px;
        table-layout: fixed;
    }
    .details-table th {
        background: #dceaf7;
        color: #113e6f;
        font-size: 9px;
        font-weight: 800;
        text-transform: uppercase;
        padding: 5px 8px;
        border: 1px solid #b8c8d5;
        text-align: left;
        letter-spacing: 0.3px;
    }
    .details-table td {
        border: 1px solid #b8c8d5;
        padding: 6px 8px;
        vertical-align: top;
        font-size: 8.5px;
        line-height: 1.35;
        color: #1e293b;
        background: #ffffff;
    }
    .details-table .party-title {
        font-size: 9.5px;
        font-weight: 800;
        color: #113e6f;
        margin-bottom: 2px;
    }
    .details-table .field-row {
        margin-bottom: 2px;
    }
    .details-table .field-label {
        font-weight: 700;
        color: #1e293b;
    }
    .square-bullet {
        display: inline-block;
        width: 7px;
        height: 7px;
        background: #113e6f;
        margin-right: 4px;
        vertical-align: middle;
    }

    /* ── 4. Charges Table ── */
    .charges-table {
        width: 100%;
        border-collapse: collapse;
        border: 1px solid #b8c8d5;
        margin-bottom: 12px;
    }
    .charges-table th {
        background: #113e6f;
        color: #ffffff;
        font-size: 8.5px;
        font-weight: 800;
        padding: 6px 6px;
        border: 1px solid #113e6f;
        text-transform: uppercase;
        letter-spacing: 0.3px;
    }
    .charges-table td {
        border: 1px solid #b8c8d5;
        padding: 5px 6px;
        font-size: 8.5px;
        color: #1e293b;
    }
    .charges-table tr.blank-row td {
        height: 22px;
    }

    /* ── 5. Remarks & Totals ── */
    .bottom-split-table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 12px;
    }
    .bottom-split-table td {
        vertical-align: top;
    }
    .remarks-card {
        border: 1px solid #b8c8d5;
    }
    .remarks-card .title {
        background: #dceaf7;
        color: #113e6f;
        font-size: 9px;
        font-weight: 800;
        text-transform: uppercase;
        padding: 4px 8px;
        border-bottom: 1px solid #b8c8d5;
        letter-spacing: 0.3px;
    }
    .remarks-card .content {
        background: #ffffff;
        padding: 8px;
        font-size: 8.5px;
        color: #1e293b;
        line-height: 1.45;
        min-height: 52px;
        height: 52px;
    }

    .totals-box-table {
        width: 100%;
        border-collapse: collapse;
        border: 1px solid #b8c8d5;
        font-size: 8.5px;
    }
    .totals-box-table td {
        border: 1px solid #b8c8d5;
        padding: 4px 8px;
    }
    .totals-box-table tr.grand-row td {
        background: #113e6f;
        color: #ffffff;
        font-size: 10.5px;
        font-weight: 800;
        border-color: #113e6f;
    }

    /* ── 6. Payment & Signatures Container ── */
    .footer-box-table {
        width: 100%;
        border-collapse: collapse;
        border: 1px solid #b8c8d5;
        margin-bottom: 10px;
        background: #ffffff;
    }
    .footer-box-table td {
        vertical-align: top;
        font-size: 8.5px;
        line-height: 1.45;
        color: #1e293b;
        padding: 8px 10px;
        border-right: 1px solid #b8c8d5;
    }
    .footer-box-table td:last-child {
        border-right: none;
    }
    .foot-col-title {
        font-size: 8.5px;
        font-weight: 800;
        color: #113e6f;
        text-transform: uppercase;
        margin-bottom: 5px;
        letter-spacing: 0.3px;
    }
    .sig-line {
        border-bottom: 1px solid #64748b;
        width: 170px;
        margin-top: 24px;
        margin-bottom: 4px;
    }

    /* Slogan */
    .bottom-slogan {
        text-align: center;
        font-size: 9px;
        font-weight: 800;
        letter-spacing: 1.2px;
        color: #113e6f;
        text-transform: uppercase;
        padding-top: 4px;
    }

    @media print {
        body {
            background: #ffffff !important;
            padding: 0 !important;
            margin: 0 !important;
        }
        .screen-toolbar {
            display: none !important;
        }
        .document-page {
            width: 100% !important;
            min-height: auto !important;
            margin: 0 !important;
            padding: 0 !important;
            box-shadow: none !important;
            border: none !important;
        }
    }
</style>
</head>
<body>

{{-- TOP SCREEN TOOLBAR (Hidden on print) --}}
<div class="screen-toolbar">
    <div class="title">
        <i class="fa fa-print" style="color:#60a5fa;"></i>
        <span>Print Preview &mdash; DEBIT NOTE #{{ $invoice->invoice_no }}</span>
    </div>
    <div class="actions">
        <a href="javascript:window.print()" class="btn-action">
            <i class="fa fa-print"></i> Print Document
        </a>
        <a href="{{ route('accounting.invoices.show', $invoice) }}" class="btn-action secondary">
            <i class="fa fa-arrow-left"></i> Back to Invoice
        </a>
    </div>
</div>

{{-- A4 PRINT PAGE --}}
<div class="document-page">
    @if(strtoupper($invoice->status ?? '') === 'DRAFT' || ($invoice->invoice_no ?? '') === 'DRAFT' || ($invoice->verification_status ?? '') !== 'Verified')
        <div class="draft-watermark">DRAFT</div>
    @endif
    <div>
        {{-- 1. TOP HEADER --}}
        <table class="header-table">
            <tr>
                <td style="width:28%;">
                    @if(!empty($companyLogo))
                        <img src="{{ $companyLogo }}" alt="{{ $companyName }}" style="max-height: 48px; max-width: 150px; object-fit: contain;">
                    @else
                        <div class="brand-logo-txt"><span style="color:#113e6f;">Freit</span><span style="color:#0284c7;">X</span></div>
                        <div class="brand-tagline">FREIGHT FORWARDING<br>ERP</div>
                    @endif
                </td>
                <td style="width:44%;">
                    <div class="company-info-block">
                        <div class="comp-name">{{ $companyName }}</div>
                        <div>House 12, Road 5, Block A, Mirpur-11</div>
                        <div>Dhaka 1216, Bangladesh</div>
                        <div>Tel: +880 2 9000000 | info@silkcontainer.com</div>
                        <div>www.silkcontainer.com</div>
                    </div>
                </td>
                <td style="width:28%;">
                    <div class="scope-info-block">
                        <div>OCEAN AIR LAND / RORO</div>
                        <div style="height:6px;"></div>
                        <div>WAREHOUSING CUSTOMS</div>
                        <div>CLEARANCE</div>
                    </div>
                </td>
            </tr>
        </table>

        {{-- HORIZONTAL DIVIDER LINE BELOW HEADER --}}
        <div class="header-divider-line"></div>

        {{-- 2. TITLE & METADATA TABLE --}}
        <table class="title-meta-table">
            <tr>
                <td style="vertical-align:middle;">
                    <div class="doc-main-title">DEBIT NOTE</div>
                </td>
                <td style="text-align:right;">
                    <table class="meta-box-table">
                        <tr>
                            <td class="meta-label">Debit Note No.</td>
                            <td class="meta-val" style="font-weight:700;color:#113e6f;">{{ $invoice->invoice_no }}</td>
                        </tr>
                        <tr>
                            <td class="meta-label">Debit Note Date</td>
                            <td class="meta-val">{{ $invoice->invoice_date ? $invoice->invoice_date->format('d M Y') : date('d M Y') }}</td>
                        </tr>
                        <tr>
                            <td class="meta-label">HBL No.</td>
                            <td class="meta-val">{{ $hblNo }}</td>
                        </tr>
                        <tr>
                            <td class="meta-label">Job No.</td>
                            <td class="meta-val">{{ $jobNo }}</td>
                        </tr>
                        <tr>
                            <td class="meta-label">Currency</td>
                            <td class="meta-val">USD</td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>

        {{-- 3. TWO-COLUMN DETAILS SECTION (Bill To & Clean Shipment Details) --}}
        <table class="details-table">
            <thead>
                <tr>
                    <th style="width:50%;">BILL TO (CUSTOMER)</th>
                    <th style="width:50%;">SHIPMENT DETAILS</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    {{-- Column 1: Party (Name & Address only; contact/phone/email/code removed per client mark) --}}
                    <td style="width:50%;">
                        <div class="party-title">{{ $partyName }}</div>
                        <div style="line-height:1.45;color:#1e293b;">{!! nl2br(e($partyAddress)) !!}</div>
                    </td>

                    {{-- Column 2: Shipment Details (Dynamic without dummy data) --}}
                    <td style="width:50%;">
                        <div class="field-row"><span class="field-label">Mode:</span> {{ $mode }}</div>
                        @if(!empty($vesselVoyage) && $vesselVoyage !== 'MSC ANNA / 0X123A' && $vesselVoyage !== '--')
                            <div class="field-row"><span class="field-label">Vessel / Voyage:</span> {{ $vesselVoyage }}</div>
                        @endif
                        @if(!empty($pol) && $pol !== 'Chattogram, Bangladesh')
                            <div class="field-row"><span class="field-label">POL:</span> {{ $pol }}</div>
                        @endif
                        @if(!empty($pod) && $pod !== 'New York, USA (NYC)')
                            <div class="field-row"><span class="field-label">POD:</span> {{ $pod }}</div>
                        @endif
                        @if(!empty($containerNo) && $containerNo !== 'TCLU1234567')
                            <div class="field-row"><span class="field-label">Container No.:</span> {{ $containerNo }}</div>
                        @endif
                        @if(!empty($cargo) && $cargo !== 'Garments (Ready Made)')
                            <div class="field-row"><span class="field-label">Cargo:</span> {{ $cargo }}</div>
                        @endif
                    </td>
                </tr>
            </tbody>
        </table>

        {{-- 4. CHARGES TABLE (CODE column removed per client mark) --}}
        <table class="charges-table">
            <thead>
                <tr>
                    <th style="width:35px;text-align:center;">SL</th>
                    <th style="text-align:left;">CHARGE DESCRIPTION</th>
                    <th style="width:110px;text-align:center;">UNIT</th>
                    <th style="width:55px;text-align:center;">QTY</th>
                    <th style="width:105px;text-align:right;">RATE (USD)</th>
                    <th style="width:115px;text-align:right;">AMOUNT (USD)</th>
                </tr>
            </thead>
            <tbody>
                @php $sl = 1; @endphp
                @forelse($lines as $line)
                    <tr>
                        <td style="text-align:center;font-weight:700;">{{ $sl++ }}</td>
                        <td>{{ $line->description ?: 'Destination Charges (Actual)' }}</td>
                        <td style="text-align:center;">{{ $line->unit ?: 'Per Shipment' }}</td>
                        <td style="text-align:center;font-weight:600;">{{ number_format((float)($line->qty ?: 1), 0) }}</td>
                        <td style="text-align:right;">{{ number_format((float)($line->rate ?: $line->amount), 2) }}</td>
                        <td style="text-align:right;font-weight:700;">{{ number_format((float)$line->amount, 2) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td style="text-align:center;font-weight:700;">1</td>
                        <td>Destination Charges (Actual)</td>
                        <td style="text-align:center;">Per Container</td>
                        <td style="text-align:center;font-weight:600;">1</td>
                        <td style="text-align:right;">500.00</td>
                        <td style="text-align:right;font-weight:700;">500.00</td>
                    </tr>
                    <tr>
                        <td style="text-align:center;font-weight:700;">2</td>
                        <td>Additional Handling Charge</td>
                        <td style="text-align:center;">Per Shipment</td>
                        <td style="text-align:center;font-weight:600;">1</td>
                        <td style="text-align:right;">75.00</td>
                        <td style="text-align:right;font-weight:700;">75.00</td>
                    </tr>
                    <tr>
                        <td style="text-align:center;font-weight:700;">3</td>
                        <td>Customs Examination Fee</td>
                        <td style="text-align:center;">Per Shipment</td>
                        <td style="text-align:center;font-weight:600;">1</td>
                        <td style="text-align:right;">100.00</td>
                        <td style="text-align:right;font-weight:700;">100.00</td>
                    </tr>
                    <tr>
                        <td style="text-align:center;font-weight:700;">4</td>
                        <td>Document Amendment Fee</td>
                        <td style="text-align:center;">Per Shipment</td>
                        <td style="text-align:center;font-weight:600;">1</td>
                        <td style="text-align:right;">50.00</td>
                        <td style="text-align:right;font-weight:700;">50.00</td>
                    </tr>
                    <tr>
                        <td style="text-align:center;font-weight:700;">5</td>
                        <td>Local Transport (Additional)</td>
                        <td style="text-align:center;">Per Container</td>
                        <td style="text-align:center;font-weight:600;">1</td>
                        <td style="text-align:right;">120.00</td>
                        <td style="text-align:right;font-weight:700;">120.00</td>
                    </tr>
                @endforelse

                {{-- Blank rows ensuring total rows is at least 8 matching client sample --}}
                @for($b = max(count($lines), 5); $b < 8; $b++)
                    <tr class="blank-row">
                        <td style="text-align:center;color:#cbd5e1;">&nbsp;</td>
                        <td>&nbsp;</td>
                        <td>&nbsp;</td>
                        <td>&nbsp;</td>
                        <td>&nbsp;</td>
                        <td>&nbsp;</td>
                    </tr>
                @endfor
            </tbody>
        </table>

        {{-- 5. REMARKS & TOTALS SUMMARY --}}
        <table class="bottom-split-table">
            <tr>
                <td style="width:58%;padding-right:12px;vertical-align:top;">
                    <div class="remarks-card">
                        <div class="title">REMARKS</div>
                        <div class="content">{{ $invoice->remarks ?? '' }}</div>
                    </div>
                </td>
                <td style="width:42%;vertical-align:top;">
                    <table class="totals-box-table">
                        <tr>
                            <td style="color:#1e293b;font-weight:700;">Subtotal (USD)</td>
                            <td style="text-align:right;font-weight:700;width:110px;">{{ number_format($subtotal, 2) }}</td>
                        </tr>
                        <tr>
                            <td style="color:#1e293b;font-weight:700;">Tax (0%)</td>
                            <td style="text-align:right;font-weight:700;">{{ number_format($taxTotal, 2) }}</td>
                        </tr>
                        <tr class="grand-row">
                            <td>GRAND TOTAL (USD)</td>
                            <td style="text-align:right;font-size:11px;">{{ number_format($grandTotal, 2) }}</td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
    </div>

    {{-- 6. BOTTOM DUAL BANK INSTRUCTIONS (BDT / USD), PREPARED BY & SYSTEM NOTICE --}}
    <div>
        <table class="footer-box-table">
            <tr>
                {{-- Payment Instructions: Bank 1 (BDT Local Account) --}}
                <td style="width:50%;">
                    <div class="foot-col-title">PAYMENT INSTRUCTIONS (BDT ACCOUNT)</div>
                    <div><span style="font-weight:700;">Bank Name:</span> {{ $bankBdtName }}</div>
                    <div><span style="font-weight:700;">Account Name:</span> {{ $companyName }}</div>
                    <div><span style="font-weight:700;">Account No.:</span> {{ $bankBdtAccount }}</div>
                    <div><span style="font-weight:700;">Routing No.:</span> {{ $bankBdtRouting }}</div>
                    <div><span style="font-weight:700;">Currency:</span> BDT</div>
                    <div><span style="font-weight:700;">Branch:</span> {{ $bankBdtBranch }}</div>
                </td>

                {{-- Payment Instructions: Bank 2 (USD Foreign Currency Account) --}}
                <td style="width:50%;">
                    <div class="foot-col-title">PAYMENT INSTRUCTIONS (USD ACCOUNT)</div>
                    <div><span style="font-weight:700;">Bank Name:</span> {{ $bankUsdName }}</div>
                    <div><span style="font-weight:700;">Account Name:</span> {{ $companyName }}</div>
                    <div><span style="font-weight:700;">Account No.:</span> {{ $bankUsdAccount }}</div>
                    <div><span style="font-weight:700;">SWIFT Code:</span> {{ $bankUsdSwift }}</div>
                    <div><span style="font-weight:700;">Currency:</span> USD</div>
                    <div><span style="font-weight:700;">Branch:</span> {{ $bankUsdBranch }}</div>
                </td>
            </tr>
        </table>

        {{-- Prepared By and System Generated Document Notice --}}
        <div style="display:flex;justify-content:space-between;align-items:center;margin-top:10px;padding:6px 2px;">
            <div style="font-size:9.5px;font-weight:800;color:#113e6f;">
                PREPARED BY &mdash; <span style="font-weight:600;color:#1e293b;text-decoration:underline;">{{ $preparedByName }}</span>
            </div>
            <div style="font-size:8.5px;color:#1e293b;font-weight:700;">
                <span style="display:inline-block;width:11px;height:11px;border:1.2px solid #1e293b;text-align:center;line-height:10px;font-size:8.5px;margin-right:5px;vertical-align:middle;">&#10003;</span>
                THIS IS SYSTEM GENERATED DN NO NEED OF SIGNATURE.
            </div>
        </div>
    </div>
</div>

<script>
    window.addEventListener('load', function() {
        @if(request('auto') !== '0')
        setTimeout(function() {
            window.print();
        }, 350);
        @endif
    });
</script>
</body>
</html>
