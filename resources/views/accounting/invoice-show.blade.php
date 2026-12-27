<x-layout>
    @php
        $statusClasses = [
            'DRAFT' => 'badge-draft', 'POSTED' => 'badge-posted',
            'PAID' => 'badge-paid', 'PARTIAL' => 'badge-partial', 'VOID' => 'badge-void'
        ];
        $statusClass = $statusClasses[$invoice->status] ?? 'badge-draft';
        $lineSubtotal = $invoice->lines->sum('amount');
        $discount = ($lineSubtotal * ($invoice->discount_pct ?? 0)) / 100;
        $afterDiscount = $lineSubtotal - $discount;
        $shipping = $invoice->shipping_amount ?? 0;
        $tax = (($afterDiscount + $shipping) * ($invoice->tax_pct ?? 0)) / 100;
    @endphp
    @push('styles')
    <style>
        .page-content { padding: 10px 16px; background: #f1f5f9; min-height: calc(100vh - 50px); font-family: 'Inter', system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif !important; }
        .portlet.light { background-color: #ffffff; border: 1px solid #e2e8f0; border-radius: 6px; margin-bottom: 12px !important; box-shadow: 0 1px 3px rgba(0,0,0,0.03); overflow: hidden; }
        .portlet-title { padding: 8px 14px; border-bottom: 1px solid #e2e8f0; display: flex; align-items: center; justify-content: space-between; min-height: 34px; background-color: #f8fafc; }
        .portlet-body { padding: 12px 14px; }
        .caption-subject { color: #1e3a8a; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.6px; display: inline-flex; align-items: center; gap: 6px; }

        /* Unified Modern Action Buttons */
        .btn-ui {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            height: 30px;
            padding: 0 12px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            border-radius: 4px;
            border: 1px solid transparent;
            cursor: pointer;
            text-decoration: none !important;
            transition: all 0.15s ease-in-out;
            white-space: nowrap;
            line-height: 1;
            box-sizing: border-box;
        }
        .btn-ui-primary {
            background: #2563eb;
            color: #ffffff !important;
            border-color: #1d4ed8;
            box-shadow: 0 1px 2px rgba(37, 99, 235, 0.2);
        }
        .btn-ui-primary:hover {
            background: #1d4ed8;
            border-color: #1e40af;
        }
        .btn-ui-secondary {
            background: #ffffff;
            color: #334155 !important;
            border-color: #cbd5e1;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
        }
        .btn-ui-secondary:hover {
            background: #f8fafc;
            border-color: #94a3b8;
            color: #0f172a !important;
        }
        .btn-ui-danger {
            background: #ffffff;
            color: #dc2626 !important;
            border-color: #fecaca;
        }
        .btn-ui-danger:hover {
            background: #fef2f2;
            border-color: #ef4444;
            color: #b91c1c !important;
        }
        .btn-ui-locked {
            background: #f8fafc;
            color: #64748b !important;
            border-color: #e2e8f0;
            cursor: not-allowed;
            opacity: 0.85;
        }

        /* Split Dropdown Group */
        .ui-dropdown-wrapper {
            position: relative;
            display: inline-flex;
            vertical-align: middle;
        }
        .btn-split-main {
            border-top-right-radius: 0;
            border-bottom-right-radius: 0;
            border-right: none;
        }
        .btn-split-toggle {
            border-top-left-radius: 0;
            border-bottom-left-radius: 0;
            padding: 0 8px;
        }
        .ui-dropdown-menu {
            display: none;
            position: absolute;
            top: calc(100% + 4px);
            right: 0;
            z-index: 1050;
            min-width: 220px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.12), 0 8px 10px -6px rgba(0, 0, 0, 0.05);
            padding: 4px;
            list-style: none;
            margin: 0;
        }
        .ui-dropdown-menu.show {
            display: block;
        }
        .ui-dropdown-item {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 7px 10px;
            font-size: 11.5px;
            font-weight: 500;
            color: #334155;
            text-decoration: none !important;
            border-radius: 4px;
            transition: background 0.12s ease;
        }
        .ui-dropdown-item:hover {
            background: #f1f5f9;
            color: #0f172a;
        }
        .ui-dropdown-item i {
            width: 14px;
            text-align: center;
            color: #64748b;
            font-size: 12px;
        }
        .ui-dropdown-divider {
            height: 1px;
            background: #f1f5f9;
            margin: 4px 0;
        }

        /* Legacy compatibility classes */
        .btn-freightx { display: none; }
        .btn-default-gf { display: none; }
        .btn-tool { display: none; }

        .table-custom { width: 100%; border-collapse: collapse; font-size: 11px; background: #ffffff; }
        .table-custom thead th { text-align: left; padding: 7px 10px; background: #f8fafc; color: #475569; font-weight: 700; border: 1px solid #e2e8f0; letter-spacing: 0.3px; font-size: 9.5px; white-space: nowrap; text-transform: uppercase; }
        .table-custom tbody td { padding: 7px 10px; border: 1px solid #e2e8f0; vertical-align: middle; color: #334155; font-size: 11px; }
        .table-custom tbody tr:hover { background-color: #f8fafc; }
        .table-custom tbody td:last-child { text-align: right; }

        .page-bar { background-color: #fff; padding: 8px 16px; margin-bottom: 12px; border: 1px solid #e2e8f0; border-radius: 6px; box-shadow: 0 1px 2px rgba(0,0,0,0.02); }
        .page-breadcrumb { list-style: none; padding: 0; margin: 0; display: flex; align-items: center; }
        .page-breadcrumb li { font-size: 11.5px; color: #64748b; display: flex; align-items: center; }
        .page-breadcrumb li a { color: #2563eb; text-decoration: none; font-weight: 500; }
        .page-breadcrumb li a:hover { text-decoration: underline; }
        .page-breadcrumb li i { margin: 0 8px; font-size: 10px; opacity: 0.5; color: #94a3b8; }

        .action-bar { text-align: center; padding: 15px 0; margin-top: 15px; display: flex; gap: 8px; justify-content: center; flex-wrap: wrap; }

        /* Detail grid */
        .detail-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px 16px; }
        @media (max-width: 1200px) { .detail-grid { grid-template-columns: repeat(3, 1fr); } }
        @media (max-width: 900px) { .detail-grid { grid-template-columns: repeat(2, 1fr); } }
        @media (max-width: 600px) { .detail-grid { grid-template-columns: 1fr; } }
        .detail-item { margin-bottom: 2px; }
        .detail-label { display: block; font-size: 9.5px; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 2px; }
        .detail-value { font-size: 12.5px; color: #0f172a; font-weight: 600; }

        /* Totals grid */
        .totals-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px 14px; }
        .total-item { padding: 8px 12px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 5px; }
        .total-item .label { font-size: 9px; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 4px; }
        .total-item .value { font-size: 14px; font-weight: 700; color: #0f172a; text-align: right; }
        .total-item .value.primary { color: #2563eb; }
        .total-item .value.danger { color: #dc2626; }

        /* Status & Type Badges */
        .badge-status { display: inline-flex; align-items: center; padding: 3px 10px; border-radius: 9999px; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; }
        .badge-draft { background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; }
        .badge-posted { background: #dbeafe; color: #1e40af; border: 1px solid #bfdbfe; }
        .badge-paid { background: #dcfce7; color: #15803d; border: 1px solid #bbf7d0; }
        .badge-partial { background: #fef9c3; color: #a16207; border: 1px solid #fef08a; }
        .badge-void { background: #fee2e2; color: #b91c1c; border: 1px solid #fecaca; }

        .type-badge { display: inline-flex; align-items: center; font-size: 10px; font-weight: 700; padding: 3px 10px; border-radius: 9999px; text-transform: uppercase; letter-spacing: 0.5px; }
        .type-ap { background: #fff1f2; color: #be123c; border: 1px solid #ffe4e6; }
        .type-ar { background: #eff6ff; color: #1d4ed8; border: 1px solid #dbeafe; }

        .overdue-text { font-size: 12px; color: #ef4444; font-weight: 700; margin-top: 2px; }

        /* Scrollable table */
        .table-scroll { overflow-x: auto; border: 1px solid #e2e8f0; border-radius: 4px; }

        @media print {
            .page-bar, .action-bar, .actions, .btn-ui, .ui-dropdown-wrapper, .sidebar, .navbar, header, nav, footer, #cancelModal, [class*="sidebar"], [class*="navbar"] { display: none !important; }
            .page-content { padding: 0 !important; background: #fff !important; min-height: auto !important; }
            .portlet.light { border: none !important; box-shadow: none !important; margin: 0 !important; }
            .portlet-title { background: #f8fafc !important; }
            body { background: #fff !important; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
        }
            .portlet.light { border: none !important; box-shadow: none !important; margin: 0 !important; }
            .portlet-title { background: #f8fafc !important; }
            body { background: #fff !important; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
        }
    </style>
    @endpush

    <div class="page-content">
        {{-- Breadcrumb --}}
        <div class="page-bar">
            <ul class="page-breadcrumb">
                <li><i class="fa fa-home"></i> <a href="/">Home</a><i class="fa fa-angle-right"></i></li>
                <li><a href="{{ route('accounting.invoices.index') }}">Accounting</a><i class="fa fa-angle-right"></i></li>
                <li><a href="{{ route('accounting.invoices.index') }}">Invoices</a><i class="fa fa-angle-right"></i></li>
                <li><span style="color:#333;font-weight:700;">{{ $invoice->invoice_no }}</span></li>
            </ul>
        </div>

        {{-- Header with actions --}}
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;flex-wrap:wrap;gap:8px;">
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                <h1 class="caption-subject" style="font-size:16px;color:#1e293b;margin:0;">
                    <i class="fa fa-file-text-o"></i> Invoice <span style="color:#3b82f6;">#{{ $invoice->invoice_no }}</span>
                </h1>
                <span class="badge-status {{ $statusClass }}">{{ $invoice->status }}</span>
                <span class="type-badge {{ $invoice->type === 'AP' ? 'type-ap' : 'type-ar' }}">
                    {{ $invoice->type === 'AP' ? 'AP — Payable' : 'AR — Receivable' }}
                </span>
            </div>
            <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
                @php
                    $hasSettlements = $invoice->hasActiveSettlements();
                    $isApproved = in_array(strtoupper($invoice->status ?? ''), ['POSTED', 'PARTIAL', 'PAID', 'VOID']) || $invoice->verification_status === 'Verified' || $invoice->verification_status === 'Cancelled';
                    $isCancelled = strtoupper($invoice->status ?? '') === 'VOID' || $invoice->verification_status === 'Cancelled';
                    $isLocked = (bool) ($invoice->is_locked ?? false);
                    $isAdmin = auth()->check() && (auth()->user()->isAdmin() || auth()->user()->isSuperAdmin());
                @endphp

                @if($isLocked || $hasSettlements)
                    <button type="button" class="btn-ui btn-ui-locked" disabled title="{{ $isLocked ? 'Locked: Unlock this document to edit, delete, or print it.' : 'Locked: Money Receipt / Settlement active. Editing is disabled.' }}">
                        <i class="fa fa-lock" style="color:#ef4444;"></i> LOCKED
                    </button>
                @else
                    <a href="{{ route('accounting.invoices.edit', $invoice) }}" class="btn-ui btn-ui-primary" target="_blank">
                        <i class="fa fa-pencil"></i> EDIT
                    </a>
                @endif

                @if($isLocked)
                    <button type="button" class="btn-ui btn-ui-secondary" disabled title="Locked: Unlock this document to print it.">
                        <i class="fa fa-print"></i> PRINT (LOCKED)
                    </button>
                @else
                {{-- PRINT SPLIT DROPDOWN --}}
                <div class="ui-dropdown-wrapper" id="printDropdownWrapper">
                    <a href="{{ route('accounting.invoices.print', $invoice) }}" target="_blank" class="btn-ui btn-ui-secondary btn-split-main" title="Print document (Auto layout)">
                        <i class="fa fa-print" style="color:#2563eb;"></i> PRINT
                    </a>
                    <button type="button" class="btn-ui btn-ui-secondary btn-split-toggle" id="printDropdownToggle" title="Print Formats" onclick="togglePrintDropdown(event)">
                        <i class="fa fa-caret-down"></i>
                    </button>
                    <div class="ui-dropdown-menu" id="printDropdownMenu">
                        @if($invoice->document_type === 'DN')
                            <a href="{{ route('accounting.invoices.print', [$invoice, 'format' => 'dn']) }}" target="_blank" class="ui-dropdown-item">
                                <i class="fa fa-file-text-o"></i> Debit Note Format
                            </a>
                        @elseif($invoice->document_type === 'CN')
                            <a href="{{ route('accounting.invoices.print', [$invoice, 'format' => 'cn']) }}" target="_blank" class="ui-dropdown-item">
                                <i class="fa fa-file-text-o"></i> Credit Note Format
                            </a>
                        @else
                            <a href="{{ route('accounting.invoices.print', [$invoice, 'format' => 'freight']) }}" target="_blank" class="ui-dropdown-item">
                                <i class="fa fa-file-text-o"></i> Freight / Commercial Invoice
                            </a>
                            @if($invoice->type === 'AP')
                            <a href="{{ route('accounting.invoices.print', [$invoice, 'format' => 'vendor']) }}" target="_blank" class="ui-dropdown-item">
                                <i class="fa fa-file-text-o"></i> Vendor Payment Voucher
                            </a>
                            @endif
                        @endif
                        <div class="ui-dropdown-divider"></div>
                        <a href="{{ route('accounting.invoices.print', [$invoice, 'auto' => '0']) }}" target="_blank" class="ui-dropdown-item">
                            <i class="fa fa-eye"></i> Preview Only (No Auto-Print)
                        </a>
                    </div>
                </div>
                @endif

                @if(!$isApproved && !$isLocked)
                <form action="{{ route('accounting.invoices.destroy', $invoice) }}" method="POST" onsubmit="return confirmDelete()" style="display:inline;margin:0;">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn-ui btn-ui-danger">
                        <i class="fa fa-trash"></i> DELETE
                    </button>
                </form>
                @elseif($isAdmin && !$isCancelled && !$isLocked)
                <button type="button" onclick="openCancelModal()" class="btn-ui btn-ui-danger">
                    <i class="fa fa-ban"></i> CANCEL
                </button>
                @endif

                <a href="{{ route('accounting.invoices.index') }}" class="btn-ui btn-ui-secondary">
                    <i class="fa fa-arrow-left"></i> BACK
                </a>
            </div>
        </div>

        {{-- ═══════════════════ INVOICE DETAILS ═══════════════════ --}}
        @if($isCancelled)
        <div style="background:#fef2f2; border:1px solid #f87171; border-radius:6px; padding:12px 16px; margin-bottom:14px; display:flex; align-items:center; gap:12px;">
            <div style="font-size:24px; color:#ef4444;"><i class="fa fa-ban"></i></div>
            <div>
                <div style="font-weight:700; color:#991b1b; font-size:13px;">DOCUMENT VOIDED / CANCELLED</div>
                <div style="font-size:12px; color:#7f1d1d; margin-top:2px;">
                    This document was officially cancelled on <strong>{{ $invoice->cancelled_at ? $invoice->cancelled_at->format('M d, Y H:i') : '--' }}</strong>
                    by <strong>{{ $invoice->canceller?->name ?? 'Administrator' }}</strong>.
                    @if($invoice->cancellation_reason)
                        <br><strong>Audit Reason:</strong> <em>{{ $invoice->cancellation_reason }}</em>
                    @endif
                </div>
            </div>
        </div>
        @endif
        @php
            $shipment = $invoice->invoiceable;
            $shipmentMode = $shipment?->ship_mode ?? ($shipment?->shipment_mode ?? (class_basename($invoice->invoiceable_type) ? preg_replace('/(?<!^)[A-Z]/', ' $0', class_basename($invoice->invoiceable_type)) : '--'));
            $mblNo = $invoice->mbl_no ?? $shipment?->mbl_no ?? $shipment?->mawb_no ?? $shipment?->file_no ?? '--';
            $fileNo = $shipment?->file_no ?? $shipment?->bkg_no ?? '--';
            $vessel = $shipment?->vessel?->name ?? $shipment?->vessel_name ?? '--';
            if ($shipment?->voyage && $vessel !== '--') {
                $vessel .= ' / ' . $shipment->voyage;
            }
            $pol = $shipment?->portOfLoading?->name ?? $shipment?->depPort?->name ?? '--';
            $pod = $shipment?->portOfDischarge?->name ?? $shipment?->dstPort?->name ?? '--';
            $etd = $shipment?->etd?->format('M d, Y') ?? '--';
            $eta = $shipment?->eta?->format('M d, Y') ?? '--';
        @endphp
        <div class="portlet light">
            <div class="portlet-title">
                <span class="caption-subject"><i class="fa fa-info-circle"></i> Invoice Details</span>
            </div>
            <div class="portlet-body">
                <div class="detail-grid">
                    <div class="detail-item">
                        <span class="detail-label">Invoice No.</span>
                        <span class="detail-value">{{ $invoice->invoice_no }}</span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">MBL / MAWB No.</span>
                        <span class="detail-value" style="color:#2563eb;">{{ $mblNo }}</span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">File / Job No.</span>
                        <span class="detail-value">
                            @if($invoice->shipment_url && $fileNo !== '--')
                                <a href="{{ $invoice->shipment_url }}" class="col-link" style="color:#2563eb;font-weight:600;">{{ $fileNo }}</a>
                            @else
                                {{ $fileNo }}
                            @endif
                        </span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Shipment Mode</span>
                        <span class="detail-value" style="font-weight:600;color:#2563eb;">{{ $shipmentMode }}</span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Invoice Date</span>
                        <span class="detail-value">{{ $invoice->invoice_date?->format('M d, Y') ?? '--' }}</span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Due Date</span>
                        <span class="detail-value">{{ $invoice->due_date?->format('M d, Y') ?? '--' }}</span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Type</span>
                        <span class="detail-value" style="color:{{ $invoice->type === 'AP' ? '#ef4444' : '#3b82f6' }};">{{ $invoice->type ?? 'AR' }}</span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Bill To</span>
                        <span class="detail-value">{{ $invoice->billTo->name ?? '--' }}</span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Currency</span>
                        <span class="detail-value">{{ $invoice->currency->code ?? 'USD' }}</span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Vessel / Voyage</span>
                        <span class="detail-value">{{ $vessel }}</span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">POL / POD</span>
                        <span class="detail-value">{{ $pol }} &rarr; {{ $pod }}</span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">ETD / ETA</span>
                        <span class="detail-value">{{ $etd }} &rarr; {{ $eta }}</span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Office</span>
                        <span class="detail-value">{{ $invoice->office->code ?? $invoice->office->name ?? '--' }}</span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Issued By</span>
                        <span class="detail-value">{{ $invoice->issuer->name ?? auth()->user()->name ?? '--' }}</span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Billing Address</span>
                        <span class="detail-value">{{ $invoice->billing_address ?? $invoice->billTo->address ?? '--' }}</span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Created</span>
                        <span class="detail-value">{{ $invoice->created_at?->format('M d, Y h:i A') ?? '--' }}</span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Internal Remark</span>
                        <span class="detail-value" style="font-weight:400;font-size:11px;">{{ $invoice->internal_remark ?? '--' }}</span>
                    </div>
                </div>
            </div>
        </div>

        {{-- ═══════════════════ LINE ITEMS ═══════════════════ --}}
        <div class="portlet light">
            <div class="portlet-title">
                <span class="caption-subject"><i class="fa fa-list"></i> Line Items</span>
                <span style="font-size:10px;color:#64748b;font-weight:600;">{{ $invoice->lines->count() }} line(s)</span>
            </div>
            <div class="portlet-body" style="padding:8px;">
                @if($invoice->lines->count() > 0)
                <div class="table-scroll">
                    <table class="table-custom">
                        <thead>
                            <tr>
                                <th style="width:28px;text-align:center;">#</th>
                                <th>Charge Code</th>
                                <th>Description</th>
                                <th style="width:50px;text-align:center;">Type</th>
                                <th style="width:55px;text-align:right;">Qty</th>
                                <th style="width:65px;text-align:right;">Rate</th>
                                <th style="width:70px;text-align:right;">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($invoice->lines as $idx => $line)
                            <tr>
                                <td style="text-align:center;font-weight:600;color:#94a3b8;">{{ $idx + 1 }}</td>
                                <td>{{ $line->charge_code ?? '--' }}</td>
                                <td>{{ $line->description ?? '--' }}</td>
                                <td style="text-align:center;">
                                    <span class="type-badge {{ $line->type === 'AP' ? 'type-ap' : 'type-ar' }}">{{ $line->type }}</span>
                                </td>
                                <td style="text-align:right;">{{ number_format($line->qty, 2) }}</td>
                                <td style="text-align:right;">{{ number_format($line->rate, 2) }}</td>
                                <td style="text-align:right;font-weight:700;color:#3b82f6;">{{ number_format($line->amount, 2) }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr style="background:#f8fafc;font-weight:700;">
                                <td colspan="4" style="text-align:right;color:#475569;padding:5px 6px;">Totals</td>
                                <td style="text-align:right;padding:5px 6px;">{{ number_format($invoice->lines->sum('qty'), 2) }}</td>
                                <td></td>
                                <td style="text-align:right;color:#3b82f6;padding:5px 6px;">{{ number_format($invoice->lines->sum('amount'), 2) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                @else
                <div style="text-align:center;padding:25px;color:#94a3b8;font-size:10px;">
                    <i class="fa fa-inbox" style="font-size:22px;display:block;margin-bottom:4px;"></i>
                    No line items on this invoice.
                </div>
                @endif
            </div>
        </div>

        {{-- ═══════════════════ CHARGES SUMMARY ═══════════════════ --}}
        @if(($invoice->discount_pct ?? 0) > 0 || ($invoice->tax_pct ?? 0) > 0 || ($invoice->shipping_amount ?? 0) > 0)
        <div class="portlet light">
            <div class="portlet-title">
                <span class="caption-subject"><i class="fa fa-calculator"></i> Charges Summary</span>
            </div>
            <div class="portlet-body">
                <div class="detail-grid">
                    @if(($invoice->discount_pct ?? 0) > 0)
                    <div class="detail-item">
                        <span class="detail-label">Discount ({{ $invoice->discount_pct }}%)</span>
                        <span class="detail-value" style="color:#ef4444;">- {{ number_format($discount, 2) }}</span>
                    </div>
                    @endif
                    @if(($invoice->tax_pct ?? 0) > 0)
                    <div class="detail-item">
                        <span class="detail-label">Tax ({{ $invoice->tax_pct }}%)</span>
                        <span class="detail-value" style="color:#ef4444;">{{ number_format($tax, 2) }}</span>
                    </div>
                    @endif
                    @if(($invoice->shipping_amount ?? 0) > 0)
                    <div class="detail-item">
                        <span class="detail-label">Shipping</span>
                        <span class="detail-value">{{ number_format($shipping, 2) }}</span>
                    </div>
                    @endif
                </div>
            </div>
        </div>
        @endif

        {{-- ═══════════════════ TOTALS ═══════════════════ --}}
        <div class="portlet light">
            <div class="portlet-title">
                <span class="caption-subject"><i class="fa fa-calculator"></i> Totals &amp; Balance</span>
            </div>
            <div class="portlet-body">
                <div class="totals-grid">
                    <div class="total-item">
                        <div class="label">Line Subtotal</div>
                        <div class="value">{{ number_format($lineSubtotal, 2) }}</div>
                    </div>
                    @if(($invoice->discount_pct ?? 0) > 0)
                    <div class="total-item">
                        <div class="label">Discount ({{ $invoice->discount_pct }}%)</div>
                        <div class="value danger">- {{ number_format($discount, 2) }}</div>
                    </div>
                    @endif
                    @if(($invoice->tax_pct ?? 0) > 0)
                    <div class="total-item">
                        <div class="label">Tax ({{ $invoice->tax_pct }}%)</div>
                        <div class="value danger">{{ number_format($tax, 2) }}</div>
                    </div>
                    @endif
                    @if(($invoice->shipping_amount ?? 0) > 0)
                    <div class="total-item">
                        <div class="label">Shipping</div>
                        <div class="value">{{ number_format($shipping, 2) }}</div>
                    </div>
                    @endif
                    <div class="total-item" @if(($invoice->discount_pct ?? 0) > 0 && ($invoice->tax_pct ?? 0) > 0) style="grid-column:span 2;" @endif>
                        <div class="label">Total Amount</div>
                        <div class="value primary">{{ number_format($invoice->total_amount, 2) }}</div>
                    </div>
                    <div class="total-item">
                        <div class="label">Paid</div>
                        <div class="value" style="color:#16a34a;">{{ number_format($invoice->paid_amount, 2) }}</div>
                    </div>
                    <div class="total-item">
                        <div class="label">Balance Due</div>
                        <div class="value primary">{{ number_format($invoice->balance_amount, 2) }}</div>
                    </div>
                </div>

                {{-- Overdue notice --}}
                @if($invoice->due_date && $invoice->due_date->isPast() && $invoice->status !== 'PAID' && $invoice->status !== 'VOID')
                <div style="margin-top:8px;padding:6px 10px;background:#fef2f2;border:1px solid #fecaca;border-radius:3px;display:flex;align-items:center;gap:6px;">
                    <i class="fa fa-exclamation-triangle" style="color:#ef4444;font-size:11px;"></i>
                    <span style="font-size:10px;color:#991b1b;font-weight:600;">
                        OVERDUE — Due {{ $invoice->due_date->format('M d, Y') }} ({{ (int) $invoice->due_date->diffInDays(now()) }} days past)
                    </span>
                </div>
                @elseif($invoice->status === 'PAID')
                <div style="margin-top:8px;padding:6px 10px;background:#dcfce7;border:1px solid #86efac;border-radius:3px;display:flex;align-items:center;gap:6px;">
                    <i class="fa fa-check-circle" style="color:#16a34a;font-size:11px;"></i>
                    <span style="font-size:10px;color:#166534;font-weight:600;">Paid in full</span>
                </div>
                @elseif($invoice->due_date)
                <div style="margin-top:8px;padding:6px 10px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:3px;display:flex;align-items:center;gap:6px;">
                    <i class="fa fa-clock-o" style="color:#64748b;font-size:11px;"></i>
                    <span style="font-size:10px;color:#475569;font-weight:600;">Due {{ $invoice->due_date->format('M d, Y') }}</span>
                </div>
                @endif
            </div>
        </div>

        {{-- ═══════════════════ DOCUMENTS ═══════════════════ --}}
        @if($invoice->documents->count() > 0)
        <div class="portlet light">
            <div class="portlet-title">
                <span class="caption-subject"><i class="fa fa-folder-open"></i> Documents ({{ $invoice->documents->count() }})</span>
            </div>
            <div class="portlet-body" style="padding:8px;">
                <div class="table-scroll">
                    <table class="table-custom">
                        <thead>
                            <tr>
                                <th style="width:28px;">#</th>
                                <th>File Name</th>
                                <th style="width:60px;">Size</th>
                                <th style="width:60px;">Type</th>
                                <th style="width:80px;">Uploaded</th>
                                <th style="width:80px;">Uploader</th>
                                <th style="width:60px;text-align:center;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($invoice->documents as $idx => $doc)
                            <tr>
                                <td style="text-align:center;font-weight:600;color:#94a3b8;">{{ $idx + 1 }}</td>
                                <td>
                                    <i class="fa fa-file-text-o" style="color:#64748b;margin-right:4px;"></i>
                                    {{ $doc->file_name }}
                                </td>
                                <td>{{ $doc->file_size ? number_format($doc->file_size / 1024, 1) . ' KB' : '-' }}</td>
                                <td>{{ $doc->file_extension ?? '-' }}</td>
                                <td>{{ $doc->created_at?->format('Y-m-d') ?? '-' }}</td>
                                <td>{{ $doc->uploader->name ?? 'N/A' }}</td>
                                <td style="text-align:center;">
                                    <a href="{{ route('accounting.invoices.documents.download', $doc) }}" class="btn-tool" style="height:18px;padding:0 6px;font-size:9px;text-decoration:none;" target="_blank">
                                        <i class="fa fa-download"></i>
                                    </a>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        @endif

        {{-- ═══════════════════ ACTION BAR ═══════════════════ --}}
        <div class="action-bar">
            @if($isLocked)
                <button type="button" class="btn-ui btn-ui-locked" disabled title="Locked: Unlock this document to edit, delete, or print it.">
                    <i class="fa fa-lock" style="color:#ef4444;"></i> Locked
                </button>
            @elseif($hasSettlements)
                <button type="button" class="btn-ui btn-ui-locked" disabled title="Locked: Money Receipt / Settlement active. Editing is disabled.">
                    <i class="fa fa-lock" style="color:#ef4444;"></i> Locked (Receipt Active)
                </button>
            @else
                <a href="{{ route('accounting.invoices.edit', $invoice) }}" class="btn-ui btn-ui-primary" target="_blank">
                    <i class="fa fa-pencil"></i> Edit Invoice
                </a>
            @endif
            @if($isLocked)
            <button type="button" class="btn-ui btn-ui-secondary" disabled title="Locked: Unlock this document to print it.">
                <i class="fa fa-print"></i> Print Document (Locked)
            </button>
            @else
            <a href="{{ route('accounting.invoices.print', $invoice) }}" target="_blank" class="btn-ui btn-ui-secondary">
                <i class="fa fa-print" style="color:#2563eb;"></i> Print Document
            </a>
            @endif
            @if(!$isApproved && !$isLocked)
            <form action="{{ route('accounting.invoices.destroy', $invoice) }}" method="POST" onsubmit="return confirmDelete()" style="display:inline;margin:0;">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn-ui btn-ui-danger"><i class="fa fa-trash"></i> Delete Invoice</button>
            </form>
            @elseif($isAdmin && !$isCancelled && !$isLocked)
            <button type="button" onclick="openCancelModal()" class="btn-ui btn-ui-danger"><i class="fa fa-ban"></i> Cancel Invoice</button>
            @endif
            <a href="{{ route('accounting.invoices.index') }}" class="btn-ui btn-ui-secondary"><i class="fa fa-arrow-left"></i> Back to List</a>
        </div>
    </div>

    {{-- ═══════════════════ CANCELLATION MODAL (Admin Only) ═══════════════════ --}}
    @if($isAdmin && !$isCancelled && $isApproved)
    <div id="cancelModal" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,0.6); z-index:9999; align-items:center; justify-content:center;">
        <div style="background:#fff; border-radius:8px; width:480px; max-width:90%; padding:20px; box-shadow:0 20px 25px -5px rgba(0,0,0,0.1), 0 10px 10px -5px rgba(0,0,0,0.04);">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px; border-bottom:1px solid #e2e8f0; padding-bottom:8px;">
                <h3 style="font-size:15px; font-weight:700; color:#0f172a; margin:0;">
                    <i class="fa fa-ban" style="color:#ef4444; margin-right:6px;"></i> Cancel Document #{{ $invoice->invoice_no }}
                </h3>
                <button type="button" onclick="closeCancelModal()" style="border:none; background:transparent; font-size:18px; cursor:pointer; color:#64748b;">&times;</button>
            </div>
            <div style="margin-bottom:14px; background:#fef2f2; border:1px solid #fee2e2; border-radius:6px; padding:10px; font-size:12px; color:#991b1b;">
                <i class="fa fa-shield" style="margin-right:4px;"></i> <strong>Document Control & Audit Compliance:</strong>
                Approved accounting records cannot be deleted. Cancellation voids the document balance and permanently records your user ID, timestamp, and audit reason.
            </div>
            <form id="cancelForm" method="POST" action="{{ route('accounting.invoices.cancel', $invoice) }}">
                @csrf
                <div style="margin-bottom:14px;">
                    <label style="display:block; font-size:12px; font-weight:600; color:#334155; margin-bottom:4px;">
                        Mandatory Cancellation Reason <span style="color:#ef4444;">*</span>
                    </label>
                    <textarea name="reason" id="cancelReasonInput" rows="3" required minlength="5" placeholder="Enter valid audit reason for cancelling this document (min 5 characters)..." style="width:100%; border:1px solid #cbd5e1; border-radius:6px; padding:8px 10px; font-size:12px; resize:vertical; box-sizing:border-box;"></textarea>
                </div>
                <div style="display:flex; justify-content:flex-end; gap:8px;">
                    <button type="button" onclick="closeCancelModal()" class="btn-ui btn-ui-secondary">Close</button>
                    <button type="submit" id="btnConfirmCancel" class="btn-ui btn-ui-danger" style="background:#ef4444; color:#fff !important; border-color:#dc2626;">
                        <i class="fa fa-ban"></i> Confirm Cancellation
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif

    @push('scripts')
    <script>
        function confirmDelete() {
            return confirm('Delete invoice #{{ $invoice->invoice_no }}? This action cannot be undone.');
        }
        function openCancelModal() {
            var modal = document.getElementById('cancelModal');
            if (modal) modal.style.display = 'flex';
        }
        function closeCancelModal() {
            var modal = document.getElementById('cancelModal');
            if (modal) modal.style.display = 'none';
        }
        function togglePrintDropdown(event) {
            event.stopPropagation();
            var menu = document.getElementById('printDropdownMenu');
            if (menu) {
                menu.classList.toggle('show');
            }
        }
        document.addEventListener('click', function(event) {
            var wrapper = document.getElementById('printDropdownWrapper');
            var menu = document.getElementById('printDropdownMenu');
            if (menu && wrapper && !wrapper.contains(event.target)) {
                menu.classList.remove('show');
            }
        });
        @if(request('print'))
        window.addEventListener('load', function() {
            setTimeout(function() { window.print(); }, 250);
        });
        @endif
    </script>
    @endpush
</x-layout>
