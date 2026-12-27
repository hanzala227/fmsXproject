<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Arrival Notice - {{ $notice['ref'] }}</title>
    <style>
        @page {
            size: portrait;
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
            font-size: 9px;
            line-height: 1.3;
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

        .notice-page {
            max-width: 820px;
            margin: 0 auto 20px;
            background: #ffffff;
            padding: 28px 34px;
            box-shadow: 0 1px 4px rgba(0, 0, 0, 0.08);
            page-break-after: always;
            display: flex;
            flex-direction: column;
            min-height: 1020px;
        }

        .notice-page:last-child {
            page-break-after: auto;
        }

        /* Letterhead */
        .letterhead {
            display: flex;
            align-items: flex-start;
            gap: 48px;
            padding-bottom: 18px;
            border-bottom: 2px solid #111827;
            margin-bottom: 10px;
        }

        .brand-mark {
            min-width: 170px;
        }

        .brand-name {
            margin: 0;
            font-size: 26px;
            font-weight: 700;
            letter-spacing: 0.02em;
            line-height: 1.05;
            color: #111827;
        }

        .brand-sub {
            margin: 2px 0 0;
            font-size: 7.5px;
            font-weight: 700;
            letter-spacing: 0.06em;
            color: #374151;
        }

        .company-details {
            font-size: 8.5px;
            color: #111827;
            line-height: 1.35;
        }

        .company-details strong {
            display: block;
            font-size: 8.5px;
            font-weight: 700;
        }

        /* Title Row */
        .title-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 8px;
        }

        .doc-title {
            margin: 0;
            font-size: 22px;
            font-weight: 700;
            color: #111827;
            letter-spacing: -0.01em;
        }

        .page-counter {
            font-size: 8.5px;
            font-weight: 700;
            color: #111827;
            margin-top: 2px;
        }

        /* Top Split */
        .top-split {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 20px;
            margin-bottom: 16px;
        }

        .consignee-header-box {
            flex: 1;
            font-size: 8.5px;
            line-height: 1.35;
            padding-top: 2px;
        }

        .ref-box {
            width: 340px;
            border-collapse: collapse;
            border: 1px solid #111827;
        }

        .ref-box td {
            border: 1px solid #111827;
            padding: 4px 7px;
            font-size: 8px;
            vertical-align: middle;
        }

        .ref-box .lbl {
            width: 48%;
            font-weight: 700;
            background: #ffffff;
            color: #111827;
        }

        .ref-box .val {
            width: 52%;
            color: #111827;
            font-variant-numeric: tabular-nums;
        }

        /* Main Grid */
        .main-frame {
            width: 100%;
            border-collapse: collapse;
            border: 1.5px solid #111827;
            table-layout: fixed;
        }

        .main-frame td,
        .main-frame th {
            border: 1px solid #111827;
            padding: 4px 6px;
            vertical-align: top;
            font-size: 8px;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }

        .section-bar {
            background: #f3f4f6;
            font-weight: 700;
            font-size: 8.5px;
            text-transform: uppercase;
            color: #111827;
            padding: 4px 6px;
        }

        .sub-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-weight: 700;
            font-size: 8px;
            color: #111827;
        }

        .cell-label {
            display: block;
            font-size: 7.5px;
            font-weight: 700;
            text-transform: uppercase;
            color: #111827;
            margin-bottom: 2px;
        }

        .party-box {
            min-height: 70px;
            font-size: 8px;
            line-height: 1.35;
        }

        .desc-box {
            min-height: 58px;
            font-size: 8px;
            line-height: 1.35;
            white-space: pre-line;
        }

        .contact-line {
            margin-top: 8px;
            font-size: 7.5px;
            color: #111827;
        }

        /* Inner Sub-Tables */
        .sub-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .sub-table th {
            border: 1px solid #111827;
            padding: 4px 5px;
            font-size: 7.5px;
            font-weight: 700;
            text-align: left;
            background: #ffffff;
        }

        .sub-table td {
            border: 1px solid #111827;
            padding: 4px 5px;
            font-size: 7.5px;
            font-variant-numeric: tabular-nums;
            vertical-align: middle;
        }

        .no-inner-pad {
            padding: 0 !important;
            border: none !important;
        }

        .text-right {
            text-align: right !important;
        }

        .fw-bold {
            font-weight: 700;
        }

        .doc-footer {
            margin-top: auto;
            padding-top: 16px;
            text-align: center;
            font-size: 7.5px;
            color: #374151;
            letter-spacing: 0.03em;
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

            .notice-page {
                max-width: none;
                width: 100%;
                margin: 0;
                padding: 0;
                box-shadow: none;
                min-height: 98vh;
            }
        }
    </style>
</head>
<body>
    <div class="screen-toolbar">
        <div class="toolbar-meta">Arrival Notice &mdash; {{ $notice['ref'] }}</div>
        <div class="toolbar-actions">
            <button type="button" class="btn-tool btn-tool-primary" onclick="window.print()">Print / Save PDF</button>
            <button type="button" class="btn-tool" onclick="window.close()">Close</button>
        </div>
    </div>

    @php $totalPages = count($notice['pages']); @endphp
    @foreach($notice['pages'] as $idx => $page)
        <div class="notice-page">
            <!-- Letterhead -->
            <div class="letterhead">
                <div class="brand-mark">
                    <div class="brand-name">{{ strtoupper($notice['company_name']) }}</div>
                    <div class="brand-sub">FREIGHT &amp; LOGISTICS</div>
                </div>
                <div class="company-details">
                    <strong>{{ strtoupper($notice['company_legal']) }}</strong>
                    @foreach($notice['company_address'] as $line)
                        <div>{{ $line }}</div>
                    @endforeach
                    @if(!empty($notice['company_phone']) || !empty($notice['company_email']))
                        <div>
                            @if(!empty($notice['company_phone']))T: {{ $notice['company_phone'] }}@endif
                            @if(!empty($notice['company_phone']) && !empty($notice['company_email'])) &nbsp; @endif
                            @if(!empty($notice['company_email']))E: {{ $notice['company_email'] }}@endif
                        </div>
                    @endif
                </div>
            </div>

            <!-- Title & Page Count -->
            <div class="title-row">
                <h1 class="doc-title">{{ $page['doc_title'] }}</h1>
                <div class="page-counter">Page {{ $idx + 1 }} of {{ $totalPages }}</div>
            </div>

            <!-- Consignee & Reference Split -->
            <div class="top-split">
                <div class="consignee-header-box">
                    @if(!empty($page['consignee_header']['name']))
                        <div class="fw-bold">{{ $page['consignee_header']['name'] }}</div>
                        @foreach($page['consignee_header']['lines'] as $l)
                            <div>{{ $l }}</div>
                        @endforeach
                    @endif
                </div>
                <table class="ref-box">
                    <tr>
                        <td class="lbl">DATE</td>
                        <td class="val">{{ $notice['printed_at'] }}</td>
                    </tr>
                    <tr>
                        <td class="lbl">{{ $page['hbl_label'] }}</td>
                        <td class="val">{{ $page['hbl_no'] }}</td>
                    </tr>
                    <tr>
                        <td class="lbl">{{ $page['mbl_label'] }}</td>
                        <td class="val">{{ $page['mbl_no'] }}</td>
                    </tr>
                </table>
            </div>

            <!-- Main Boxed Frame -->
            <table class="main-frame">
                <tr>
                    <td colspan="10" class="section-bar">SHIPMENT DETAILS</td>
                </tr>
                <tr>
                    <td colspan="10" style="background: #f9fafb; padding: 3px 6px;">
                        <div class="sub-bar">
                            <span>SHIPMENT DETAILS</span>
                            <span>PRINTED BY: {{ $notice['printed_by'] }}</span>
                        </div>
                    </td>
                </tr>
                <tr>
                    <td colspan="5">
                        <div class="party-box">
                            <span class="cell-label">SHIPPER</span>
                            <div class="fw-bold">{{ $page['shipper']['name'] }}</div>
                            @foreach($page['shipper']['lines'] as $l)<div>{{ $l }}</div>@endforeach
                        </div>
                    </td>
                    <td colspan="5">
                        <div class="party-box">
                            <span class="cell-label">CONSIGNEE</span>
                            <div class="fw-bold">{{ $page['consignee']['name'] }}</div>
                            @foreach($page['consignee']['lines'] as $l)<div>{{ $l }}</div>@endforeach
                        </div>
                    </td>
                </tr>
                <tr>
                    <td colspan="5">
                        <div class="party-box">
                            <span class="cell-label">NOTIFY PARTY</span>
                            <div class="fw-bold">{{ $page['notify']['name'] }}</div>
                            @foreach($page['notify']['lines'] as $l)<div>{{ $l }}</div>@endforeach
                            @if(!empty($page['notify']['phone']) || !empty($page['notify']['fax']))
                                <div class="contact-line">
                                    @if(!empty($page['notify']['phone']))Phone: {{ $page['notify']['phone'] }}@endif
                                    @if(!empty($page['notify']['fax'])) &nbsp;&nbsp; Fax: {{ $page['notify']['fax'] }}@endif
                                </div>
                            @endif
                        </div>
                    </td>
                    <td colspan="5">
                        <div class="party-box">
                            <span class="cell-label">GOODS AVAILABLE AT</span>
                            <div class="fw-bold">{{ $page['available_at']['name'] }}</div>
                            @foreach($page['available_at']['lines'] as $l)<div>{{ $l }}</div>@endforeach
                            @if(!empty($page['available_at']['phone']) || !empty($page['available_at']['fax']))
                                <div class="contact-line">
                                    @if(!empty($page['available_at']['phone']))Phone: {{ $page['available_at']['phone'] }}@endif
                                    @if(!empty($page['available_at']['fax'])) &nbsp;&nbsp; Fax: {{ $page['available_at']['fax'] }}@endif
                                </div>
                            @endif
                        </div>
                    </td>
                </tr>
                <tr>
                    <td colspan="5">
                        <span class="cell-label">RELEASE TYPE</span>
                        {{ $page['release_type'] }}
                    </td>
                    <td colspan="5">
                        <span class="cell-label">PAYMENT TERM</span>
                        {{ $page['payment_term'] }}
                    </td>
                </tr>
                <tr>
                    <td colspan="5">
                        <span class="cell-label">CARRIER</span>
                        {{ $page['carrier'] }}
                    </td>
                    <td colspan="5">
                        <span class="cell-label">ORDER NUMBERS / REFERENCE</span>
                        {{ $page['reference_no'] }}
                    </td>
                </tr>
                <tr>
                    <td colspan="5">
                        <div class="desc-box">
                            <span class="cell-label">MARKS AND NUMBERS</span>{{ $page['marks'] }}
                        </div>
                    </td>
                    <td colspan="5">
                        <div class="desc-box">
                            <span class="cell-label">GOODS DESCRIPTION</span>{{ $page['description'] }}
                        </div>
                    </td>
                </tr>
                <tr>
                    <td colspan="2">
                        <span class="cell-label">PACKAGES</span>
                        {{ $page['packages'] }}
                    </td>
                    <td colspan="2">
                        <span class="cell-label">WEIGHT</span>
                        {{ $page['weight'] }}
                    </td>
                    <td colspan="2">
                        <span class="cell-label">VOLUME</span>
                        {{ $page['volume'] }}
                    </td>
                    <td colspan="2">
                        <span class="cell-label">CHARGEABLE</span>
                        {{ $page['chargeable'] }}
                    </td>
                    <td colspan="2">
                        <span class="cell-label">EST. DELIVERY</span>
                        {{ $page['est_delivery'] }}
                    </td>
                </tr>
                <tr>
                    <td colspan="5">
                        <span class="cell-label">GOODS COLLECTED FROM</span>
                        {{ $page['collected_from'] }}
                        @if(!empty($page['collected_etd'])) &nbsp;&nbsp; <strong>ETD</strong> {{ $page['collected_etd'] }}@endif
                    </td>
                    <td colspan="5">
                        <span class="cell-label">GOODS DELIVERED TO</span>
                        {{ $page['delivered_to'] }}
                        @if(!empty($page['delivered_eta'])) &nbsp;&nbsp; <strong>ETA</strong> {{ $page['delivered_eta'] }}@endif
                    </td>
                </tr>
                <tr>
                    <td colspan="10" class="section-bar">ROUTING INFORMATION</td>
                </tr>
                <tr>
                    <td colspan="10" class="no-inner-pad">
                        <table class="sub-table">
                            <thead>
                                <tr>
                                    <th style="width: 7%;">Mode</th>
                                    <th style="width: 24%;">{{ $page['routing']['vessel_col'] }}</th>
                                    <th style="width: 17%;">Load</th>
                                    <th style="width: 16%;">Disch.</th>
                                    <th style="width: 9%;">ETD</th>
                                    <th style="width: 9%;">ETA</th>
                                    <th style="width: 9%;">ATD</th>
                                    <th style="width: 9%;">ATA</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td>{{ $page['routing']['mode'] }}</td>
                                    <td>{{ $page['routing']['vessel_val'] }}</td>
                                    <td>{{ $page['routing']['load'] }}</td>
                                    <td>{{ $page['routing']['disch'] }}</td>
                                    <td>{{ $page['routing']['etd'] }}</td>
                                    <td>{{ $page['routing']['eta'] }}</td>
                                    <td>{{ $page['routing']['atd'] }}</td>
                                    <td>{{ $page['routing']['ata'] }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </td>
                </tr>

                @if(!empty($page['show_containers']))
                    <tr>
                        <td colspan="10" class="no-inner-pad">
                            <table class="sub-table">
                                <thead>
                                    <tr>
                                        <th style="width: 20%;">CONTAINER</th>
                                        <th style="width: 16%;">SEAL</th>
                                        <th style="width: 18%;">TYPE</th>
                                        <th style="width: 16%;">WEIGHT</th>
                                        <th style="width: 16%;">VOLUME</th>
                                        <th style="width: 14%;">PACKS</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($page['containers'] as $cnt)
                                        <tr>
                                            <td>{{ $cnt['container_no'] }}</td>
                                            <td>{{ $cnt['seal_no'] }}</td>
                                            <td>{{ $cnt['type'] }}</td>
                                            <td>{{ $cnt['weight'] }}</td>
                                            <td>{{ $cnt['volume'] }}</td>
                                            <td>{{ $cnt['packs'] }}</td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="6" style="color: #6b7280; text-align: center;">No containers assigned.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </td>
                    </tr>
                @endif

                <tr>
                    <td colspan="10" class="section-bar">
                        THE CHARGES BELOW WILL BE INVOICED TO: {{ strtoupper($page['invoice_to']) }}
                    </td>
                </tr>
                <tr>
                    <td colspan="10" class="no-inner-pad">
                        <table class="sub-table">
                            <thead>
                                <tr>
                                    <th style="width: 72%;">CHARGE DESCRIPTION</th>
                                    <th style="width: 10%;">CUR</th>
                                    <th style="width: 18%;" class="text-right">AMOUNT</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($page['charges'] as $ch)
                                    <tr>
                                        <td>{{ $ch['description'] }}</td>
                                        <td>{{ $ch['currency'] }}</td>
                                        <td class="text-right">{{ number_format($ch['amount'], 2) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="3" style="color: #6b7280; text-align: center;">No receivable charges listed.</td>
                                    </tr>
                                @endforelse
                                <tr>
                                    <td></td>
                                    <td class="fw-bold">TOTAL</td>
                                    <td class="text-right fw-bold">{{ number_format($page['charge_total'], 2) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </td>
                </tr>
            </table>

            <div class="doc-footer">{{ $page['footer_title'] }}</div>
        </div>
    @endforeach
</body>
</html>
