@php use Illuminate\Support\Str; @endphp
<x-layout>
    @push('styles')
    <x-list-styles />
    <style>
        .invoice-summary-stack {
            display: flex;
            flex-direction: column;
            gap: 6px;
            width: 100%;
        }
        .summary-total-bar {
            background: #ffffff;
            border-radius: 4px;
            padding: 5px 12px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            min-height: 32px;
        }
        .currency-chips-wrap {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
            justify-content: flex-end;
        }
        .badge-void {
            background: #fee2e2 !important;
            color: #dc2626 !important;
            border: 1px solid #fecaca;
            font-weight: 700;
            padding: 2px 6px;
            border-radius: 3px;
        }
    </style>
    @endpush

    {{-- TOAST CONTAINER --}}
    <div class="toast-container" id="toast-container"></div>

    {{-- PAYMENT PORTAL MODAL --}}
    <div class="overlay" id="payment-portal-overlay" onclick="if(event.target===this) closePaymentPortal()">
        <div class="confirm-box" style="max-width:800px;width:95%;">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
                <h4 style="margin:0;font-size:13px;color:#1e293b;"><i class="fa fa-credit-card" style="color:#3b82f6;"></i> Payment Portal — Outstanding Invoices</h4>
                <button class="btn-tool" style="padding:0 10px;height:22px;" onclick="closePaymentPortal()"><i class="fa fa-times"></i></button>
            </div>
            <div style="max-height:400px;overflow-y:auto;">
                <table style="width:100%;border-collapse:collapse;font-size:10px;">
                    <thead>
                        <tr style="background:#f1f5f9;border-bottom:2px solid #e2e8f0;">
                            <th style="padding:6px 8px;text-align:center;width:30px;"><input type="checkbox" onchange="portalSelectAll(this)"></th>
                            <th style="padding:6px 8px;text-align:left;">Invoice No.</th>
                            <th style="padding:6px 8px;text-align:left;">Party</th>
                            <th style="padding:6px 8px;text-align:right;">Amount</th>
                            <th style="padding:6px 8px;text-align:right;">Balance</th>
                            <th style="padding:6px 8px;text-align:center;">Status</th>
                            <th style="padding:6px 8px;text-align:center;">Action</th>
                        </tr>
                    </thead>
                    <tbody id="portal-invoices-body">
                        <tr><td colspan="7" style="text-align:center;padding:20px;color:#94a3b8;"><i class="fa fa-spinner fa-spin"></i> Loading...</td></tr>
                    </tbody>
                </table>
            </div>
            <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:12px;padding-top:10px;border-top:1px solid #e2e8f0;">
                <button class="btn-tool green" onclick="portalBulkPay()" style="padding:0 14px;height:26px;"><i class="fa fa-credit-card"></i> Pay Selected</button>
                <button class="btn-tool" onclick="closePaymentPortal()" style="padding:0 14px;height:26px;">Close</button>
            </div>
        </div>
    </div>

    {{-- BATCH UPDATE MODAL --}}
    <div class="overlay" id="batch-update-overlay" onclick="if(event.target===this) closeBatchUpdate()">
        <div class="confirm-box" style="max-width:420px;">
            <div class="confirm-icon"><i class="fa fa-pencil-square-o"></i></div>
            <h4>Batch Update Invoices</h4>
            <p>Update status for <strong id="batch-update-count">0</strong> selected invoice(s).</p>
            <div style="margin:12px 0;">
                <label style="font-size:10px;color:#64748b;display:block;margin-bottom:4px;">New Status</label>
                <select id="batch-new-status" style="width:100%;padding:6px 10px;border:1px solid #e2e8f0;border-radius:4px;font-size:11px;">
                    <option value="">— Select Status —</option>
                    <option value="DRAFT">Draft</option>
                    <option value="POSTED">Posted</option>
                    <option value="PAID">Paid</option>
                </select>
            </div>
            <div class="confirm-actions">
                <button class="btn-tool" style="padding:0 18px;height:26px;" onclick="closeBatchUpdate()">Cancel</button>
                <button class="btn-tool green" style="padding:0 18px;height:26px;" onclick="executeBatchUpdate()">
                    <i class="fa fa-check"></i> Apply
                </button>
            </div>
        </div>
    </div>

    {{-- DELETE CONFIRM MODAL --}}
    <div class="overlay" id="confirm-overlay" onclick="if(event.target===this) closeConfirm()">
        <div class="confirm-box">
            <div class="confirm-icon"><i class="fa fa-exclamation-triangle"></i></div>
            <h4>Delete Invoice(s)?</h4>
            <p id="confirm-msg">This action cannot be undone.</p>
            <div class="confirm-actions">
                <button class="btn-tool" style="padding:0 18px;height:26px;" onclick="closeConfirm()">Cancel</button>
                <button class="btn-tool danger" style="padding:0 18px;height:26px;" onclick="executeDelete()">
                    <i class="fa fa-trash"></i> Delete
                </button>
            </div>
        </div>
    </div>

    @php
        $isAdminUser = auth()->check() && (auth()->user()->isAdmin() || auth()->user()->isSuperAdmin());
    @endphp

    @if($isAdminUser)
    {{-- CANCELLATION MODAL (Admin Only - Document Control) --}}
    <div class="overlay" id="cancel-doc-overlay" onclick="if(event.target===this) closeCancelModal()">
        <div class="confirm-box" style="max-width:480px;text-align:left;">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;border-bottom:1px solid #e2e8f0;padding-bottom:8px;">
                <h4 style="margin:0;font-size:13px;font-weight:700;color:#0f172a;">
                    <i class="fa fa-ban" style="color:#ef4444;margin-right:6px;"></i> Cancel Document <span id="cancel-doc-title"></span>
                </h4>
                <button type="button" class="btn-tool" style="padding:0 8px;height:22px;" onclick="closeCancelModal()"><i class="fa fa-times"></i></button>
            </div>
            <div style="margin-bottom:12px;background:#fef2f2;border:1px solid #fee2e2;border-radius:6px;padding:8px 10px;font-size:11px;color:#991b1b;line-height:1.4;">
                <i class="fa fa-shield" style="margin-right:4px;"></i> <strong>Document Control Policy:</strong>
                Approved accounting records cannot be deleted. Cancellation voids the invoice and auto-voids linked payment settlements (for refunds/reversals), releases billing charges, and permanently records your audit reason and user ID.
            </div>
            <form id="cancelDocForm" onsubmit="executeCancelDoc(event)">
                <input type="hidden" id="cancel-doc-id" value="">
                <div style="margin-bottom:12px;">
                    <label style="display:block;font-size:11px;font-weight:600;color:#334155;margin-bottom:4px;">
                        Cancellation Reason <span style="color:#ef4444;">*</span>
                    </label>
                    <textarea id="cancel-doc-reason" rows="3" required minlength="5" placeholder="Enter mandatory reason for cancellation (min 5 characters)..." style="width:100%;border:1px solid #cbd5e1;border-radius:4px;padding:6px 8px;font-size:11px;resize:vertical;box-sizing:border-box;"></textarea>
                </div>
                <div class="confirm-actions" style="justify-content:flex-end;gap:8px;">
                    <button type="button" class="btn-tool" style="padding:0 14px;height:26px;" onclick="closeCancelModal()">Dismiss</button>
                    <button type="submit" id="btn-submit-cancel" class="btn-tool danger" style="padding:0 14px;height:26px;background:#ef4444;color:#fff;">
                        <i class="fa fa-ban"></i> Confirm Cancellation
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif

    {{-- COLOR PICKER MODAL --}}
    <div class="overlay color-picker-overlay" id="color-picker-overlay" onclick="if(event.target===this) closeColorPicker()">
        <div class="modal-box">
            <div class="modal-header">
                <div class="modal-header-title"><i class="fa fa-paint-brush" style="color:#3b82f6;"></i> Status Color</div>
                <button class="modal-close" onclick="closeColorPicker()"><i class="fa fa-times"></i></button>
            </div>
            <div class="modal-body" style="text-align:center;">
                <div class="color-picker-grid" id="color-picker-grid"></div>
                <div class="color-clear-btn" onclick="clearColor()">Clear / No Color</div>
            </div>
        </div>
    </div>

    <div class="page-content">
        <div class="page-bar">
            <ul class="page-breadcrumb">
                <li><i class="fa fa-home"></i> <a href="/">Home</a></li>
                <li><i class="fa fa-angle-right"></i>Accounting</li>
                <li><i class="fa fa-angle-right"></i><span style="color: #333; font-weight: 700;">{{ $docType ?? 'INV/DN/CN' }} List</span></li>
            </ul>
        </div>

        {{-- SUB-NAV TABS --}}
        <div style="display:flex;gap:6px;margin-bottom:10px;">
            <a href="{{ route('accounting.invoices.index') }}" class="btn-tool {{ empty($docType) ? 'green' : '' }}" style="padding:4px 14px;font-size:11px;font-weight:600;text-decoration:none;">
                <i class="fa fa-list"></i> All
            </a>
            <a href="{{ route('accounting.invoices.index', ['doc_type' => 'INV']) }}" class="btn-tool {{ ($docType ?? '') === 'INV' ? 'green' : '' }}" style="padding:4px 14px;font-size:11px;font-weight:600;text-decoration:none;">
                <i class="fa fa-file-text-o"></i> INV
            </a>
            <a href="{{ route('accounting.invoices.index', ['doc_type' => 'DN']) }}" class="btn-tool {{ ($docType ?? '') === 'DN' ? 'green' : '' }}" style="padding:4px 14px;font-size:11px;font-weight:600;text-decoration:none;">
                <i class="fa fa-arrow-circle-right"></i> DN
            </a>
            <a href="{{ route('accounting.invoices.index', ['doc_type' => 'CN']) }}" class="btn-tool {{ ($docType ?? '') === 'CN' ? 'green' : '' }}" style="padding:4px 14px;font-size:11px;font-weight:600;text-decoration:none;">
                <i class="fa fa-arrow-circle-left"></i> CN
            </a>
            <a href="{{ route('accounting.invoices.verify-queue') }}" class="btn-tool" style="padding:4px 14px;font-size:11px;font-weight:600;text-decoration:none;background:#f59e0b;color:#fff;border-color:#d97706;">
                <i class="fa fa-check-square-o"></i> Verify
            </a>
        </div>

        <div class="portlet light">
            {{-- PORTLET TITLE --}}
            <div class="portlet-title" style="display:flex;flex-direction:column;align-items:stretch;gap:8px;padding:8px 10px;height:auto;min-height:unset;">
                {{-- ROW 1: TITLE & ACTION BUTTONS --}}
                <div style="display:flex;align-items:center;justify-content:space-between;width:100%;gap:12px;flex-wrap:wrap;">
                    <div class="caption" style="display:flex;align-items:center;gap:8px;margin:0;">
                        <span class="caption-subject" style="font-size:13px;font-weight:700;color:#1e293b;white-space:nowrap;letter-spacing:0.3px;">
                            <i class="fa fa-file-text-o" style="color:#3b82f6;margin-right:4px;"></i>{{ $docType ?? 'INV/DN/CN' }} LIST
                        </span>
                        <span id="sel-badge" style="display:none;font-size:10px;color:#2563eb;font-weight:600;background:#eff6ff;padding:2px 8px;border-radius:12px;border:1px solid #bfdbfe;"></span>
                    </div>

                    <div class="actions" style="display:flex;gap:5px;position:relative;align-items:center;flex-shrink:0;">
                        <button class="btn-action-round" id="btn-filter" onclick="toggleFilter()" title="Toggle filter row">
                            <i class="fa fa-filter"></i> Filter
                        </button>
                        <div style="position:relative;display:inline-flex;align-items:center;">
                            <button class="btn-action-round" id="btn-config" onclick="toggleConfig()" title="Column visibility">
                                <i class="fa fa-cogs"></i> Config
                            </button>
                            <div class="config-panel" id="config-panel" style="display:none;">
                                <div class="config-panel-title">Column Visibility</div>
                                <div id="col-toggles"></div>
                            </div>
                        </div>
                        <a class="btn-action-round white" href="{{ route('accounting.invoices.export-csv') }}" title="Download as CSV/Excel" target="_blank">
                            <i class="fa fa-file-excel-o" style="color:#16a34a;"></i> Excel <i class="fa fa-angle-down"></i>
                        </a>
                        
                        <div style="display:none !important; position:relative; align-items:center;">
                            <button class="btn-action-round white" id="btn-Tools" onclick="toggleTools()" title="Batch Docs">
                                <i class="fa fa-wrench" style="color:#475569;"></i> Docs <i class="fa fa-angle-down"></i>
                            </button>
                            <div class="config-panel" id="Tools-panel" style="display:none;min-width:140px;">
                                <a href="javascript:void(0)" class="dropdown-item-gf" onclick="batchUpdateStatus('POSTED')" style="display:block;padding:6px 12px;color:#1e293b;text-decoration:none;"><i class="fa fa-check" style="color:#10b981;width:16px;"></i> Mark as Posted</a>
                                <a href="javascript:void(0)" class="dropdown-item-gf" onclick="batchUpdateStatus('DRAFT')" style="display:block;padding:6px 12px;color:#1e293b;text-decoration:none;"><i class="fa fa-pencil" style="color:#f59e0b;width:16px;"></i> Mark as Draft</a>
                            </div>
                        </div>

                        <a href="{{ route('accounting.invoices.create') }}" class="btn-action-round green-btn" style="box-shadow: 0 1px 2px rgba(34,197,94,0.3);">
                            <i class="fa fa-plus"></i> New Invoice
                        </a>
                    </div>
                </div>

                {{-- ROW 2: TOTALS SUMMARY BARS (AR & AP FULL WIDTH - ZERO OVERFLOW) --}}
                <div class="invoice-summary-stack">
                    {{-- AR TOTAL BAR --}}
                    <div class="summary-total-bar" style="border:1px solid #bfdbfe;border-left:3px solid #2563eb;box-shadow:0 1px 2px rgba(37,99,235,0.05);">
                        {{-- Left: Badge, Currency Selector, Inv / Paid / Bal --}}
                        <div style="display:flex;align-items:center;gap:10px;flex-shrink:0;flex-wrap:wrap;">
                            <span style="background:#dbeafe;color:#1e40af;font-size:10px;font-weight:700;padding:2px 8px;border-radius:3px;letter-spacing:0.4px;white-space:nowrap;">
                                AR TOTAL
                            </span>
                            <span style="border:1px solid #bfdbfe;background:#eff6ff;font-weight:700;color:#1d4ed8;font-size:10px;height:22px;line-height:20px;padding:0 6px;border-radius:3px;display:inline-flex;align-items:center;box-sizing:border-box;">
                                USD
                            </span>
                            <div style="display:flex;align-items:center;gap:10px;font-size:11px;white-space:nowrap;">
                                <span style="color:#64748b;">Inv: <strong style="color:#0f172a;font-weight:700;">{{ number_format($grandTotalInvoiceAR, 2) }}</strong></span>
                                <span style="color:#64748b;">Paid: <strong style="color:#16a34a;font-weight:700;">{{ number_format($grandTotalPaidAR, 2) }}</strong></span>
                                <span style="color:#64748b;">Bal: <strong style="color:#ef4444;font-weight:700;">{{ number_format($grandTotalBalanceAR, 2) }}</strong></span>
                            </div>
                        </div>

                        {{-- Right: Currency Chips (one per currency present) --}}
                        @if(!empty($totalsByCurrencyAR))
                        <div class="currency-chips-wrap">
                            <span style="font-size:10px;color:#64748b;font-weight:600;margin-right:2px;">By Currency:</span>
                            @foreach($totalsByCurrencyAR as $curCode => $curTotals)
                            <span title="Inv: {{ number_format($curTotals['invoice'], 2) }} | Paid: {{ number_format($curTotals['paid'], 2) }} | Bal: {{ number_format($curTotals['balance'], 2) }}" style="background:#f0f9ff;border:1px solid #bae6fd;padding:2px 7px;border-radius:3px;font-size:10px;display:inline-flex;align-items:center;gap:4px;white-space:nowrap;">
                                <span style="font-weight:700;color:#0284c7;">{{ $curCode }}:</span>
                                <span style="font-weight:600;color:#1e293b;">{{ number_format($curTotals['invoice'], 2) }}</span>
                            </span>
                            @endforeach
                        </div>
                        @endif
                    </div>

                    {{-- AP TOTAL BAR --}}
                    <div class="summary-total-bar" style="border:1px solid #fecaca;border-left:3px solid #dc2626;box-shadow:0 1px 2px rgba(220,38,38,0.05);">
                        {{-- Left: Badge, Currency Indicator, Inv / Paid / Bal --}}
                        <div style="display:flex;align-items:center;gap:10px;flex-shrink:0;flex-wrap:wrap;">
                            <span style="background:#fee2e2;color:#991b1b;font-size:10px;font-weight:700;padding:2px 8px;border-radius:3px;letter-spacing:0.4px;white-space:nowrap;">
                                AP TOTAL
                            </span>
                            <span style="border:1px solid #fecaca;background:#fef2f2;font-weight:700;color:#b91c1c;font-size:10px;height:22px;line-height:20px;padding:0 6px;border-radius:3px;display:inline-flex;align-items:center;box-sizing:border-box;">
                                {{ $baseCurrencyCode }}
                            </span>
                            <div style="display:flex;align-items:center;gap:10px;font-size:11px;white-space:nowrap;">
                                <span style="color:#64748b;">Inv: <strong style="color:#0f172a;font-weight:700;">{{ number_format($grandTotalInvoiceAP, 2) }}</strong></span>
                                <span style="color:#64748b;">Paid: <strong style="color:#16a34a;font-weight:700;">{{ number_format($grandTotalPaidAP, 2) }}</strong></span>
                                <span style="color:#64748b;">Bal: <strong style="color:#ef4444;font-weight:700;">{{ number_format($grandTotalBalanceAP, 2) }}</strong></span>
                            </div>
                        </div>

                        {{-- Right: Currency Chips (one per currency present) --}}
                        @if(!empty($totalsByCurrencyAP))
                        <div class="currency-chips-wrap">
                            <span style="font-size:10px;color:#64748b;font-weight:600;margin-right:2px;">By Currency:</span>
                            @foreach($totalsByCurrencyAP as $curCode => $curTotals)
                            <span title="Inv: {{ number_format($curTotals['invoice'], 2) }} | Paid: {{ number_format($curTotals['paid'], 2) }} | Bal: {{ number_format($curTotals['balance'], 2) }}" style="background:#fff1f2;border:1px solid #fecdd3;padding:2px 7px;border-radius:3px;font-size:10px;display:inline-flex;align-items:center;gap:4px;white-space:nowrap;">
                                <span style="font-weight:700;color:#e11d48;">{{ $curCode }}:</span>
                                <span style="font-weight:600;color:#1e293b;">{{ number_format($curTotals['invoice'], 2) }}</span>
                            </span>
                            @endforeach
                        </div>
                        @endif
                    </div>
                </div>
            </div>

            {{-- TOOLBAR --}}
            <div class="portlet-tool">
                <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
                    <div class="btn-group">
                        <a class="btn-tool green" href="{{ route('accounting.invoices.create') }}" title="New Invoice">
                            <i class="fa fa-plus"></i>
                        </a>
                        <button class="btn-tool" id="btn-copy"   disabled title="Copy Selected (select 1 row)" onclick="copySelected()">
                            <i class="fa fa-files-o"></i>
                        </button>
                        <button class="btn-tool" id="btn-print-payable" disabled title="Select a document to print" onclick="printSelectedDoc()" style="color:#0284c7;">
                            <i class="fa fa-print"></i> Print
                        </button>
                        <button class="btn-tool" id="btn-delete" disabled title="Delete Selected" onclick="confirmDelete()">
                            <i class="fa fa-trash"></i>
                        </button>
                        <button class="btn-tool" id="btn-lock" disabled title="Lock Selected" onclick="toggleLockSelected()">
                            <i class="fa fa-lock" id="btn-lock-icon"></i> <span id="btn-lock-label">Lock</span>
                        </button>
                        @if($isAdminUser)
                        <button class="btn-tool" id="btn-cancel-doc" disabled title="Cancel Document (Admin Only)" onclick="openCancelModal()" style="color:#ef4444;">
                            <i class="fa fa-ban"></i> Cancel
                        </button>
                        @endif
                    </div>
                    <div class="btn-group">
                        <button class="btn-tool green" onclick="makePayment()" title="Make Payment">
                            <i class="fa fa-credit-card"></i> Make Payment
                        </button>
                        <button class="btn-tool green" onclick="receivePayment()" title="Receive Payment">
                            <i class="fa fa-money"></i> Receive Payment
                        </button>
                        <button class="btn-tool green" style="display:none !important;" onclick="openPaymentPortal()" title="Payment Portal">
                            Payment Portal <span style="background:#f3c200;padding:0 3px;border-radius:2px;color:white;font-size:8px;margin-left:2px;">New</span>
                        </button>
                        <button class="btn-tool" style="display:none !important;" onclick="batchUpdateInvoices()" title="Batch update Invoices">
                            Batch update Invoices
                        </button>
                    </div>
                </div>
                <div style="display:flex;align-items:center;gap:6px;">
                    <i class="fa fa-search" style="font-size:10px;color:#94a3b8;"></i>
                    <input type="text" id="quick-search" class="input-inline" style="width:160px;"
                           placeholder="Quick search..." oninput="quickSearch(this.value)" onkeyup="if(event.key === 'Enter') this.blur()">
                    <select class="input-inline" id="status-filter" onchange="applyStatusFilter(this.value)" style="width:95px;">
                        <option value="" {{ request('status') === null || request('status') === '' ? 'selected' : '' }}>All Status</option>
                        <option value="DRAFT" {{ request('status') === 'DRAFT' ? 'selected' : '' }}>Draft</option>
                        <option value="POSTED" {{ request('status') === 'POSTED' ? 'selected' : '' }}>Posted</option>
                        <option value="PAID" {{ request('status') === 'PAID' ? 'selected' : '' }}>Paid</option>
                        <option value="PARTIAL" {{ request('status') === 'PARTIAL' ? 'selected' : '' }}>Partial</option>
                        <option value="VOID" {{ in_array(request('status'), ['VOID', 'CANCELLED']) ? 'selected' : '' }}>Cancelled</option>
                    </select>
                    <select class="input-inline" id="page-size" onchange="applyPageSize(this.value)" style="width:60px;">
                        <option value="15" {{ request('limit', 15) == 15 ? 'selected' : '' }}>15</option>
                        <option value="25" {{ request('limit') == 25 ? 'selected' : '' }}>25</option>
                        <option value="50" {{ request('limit') == 50 ? 'selected' : '' }}>50</option>
                        <option value="100" {{ request('limit') == 100 ? 'selected' : '' }}>100</option>
                    </select>
                </div>
            </div>

            {{-- BULK FORM + TABLE --}}
            <form id="bulk-form" method="POST" action="{{ route('accounting.invoices.bulk-delete') }}" style="margin:0;">
                @csrf
                @method('DELETE')
                <div class="portlet-body">
                    <div class="grid-container">
                        <div class="grid-wrapper">
                            <table class="grid-table" id="main-grid">
                                <thead>
                                    {{-- HEADER ROW --}}
                                    <tr id="header-row">
                                        <th class="sticky-col sticky-col-header" data-col="check" style="width:25px;text-align:center;">
                                            <input type="checkbox" id="select-all" onclick="toggleSelectAll(this)" title="Select All">
                                        </th>
                                        <th class="sticky-col sticky-col-header" data-col="party" style="width:130px;left:25px;">Party</th>
                                        <th class="sticky-col sticky-col-header" data-col="file_no" style="width:90px;left:155px;">Booking No.</th>
                                        <th class="sticky-col sticky-col-header" data-col="inv_no" style="width:100px;left:245px;">Invoice No.</th>
                                        <th data-col="type" style="width:45px;">Type</th>
                                        <th data-col="post_date" style="width:85px;cursor:pointer;" onclick="doSort('invoice_date')">Post Date <i class="fa fa-sort" id="sort-invoice_date"></i></th>
                                        <th data-col="pub_status" style="width:90px;text-align:center;">Publication Status</th>
                                        <th data-col="verified_by" style="width:95px;text-align:left;">Verified By</th>
                                        <th data-col="inv_date" style="width:80px;cursor:pointer;" onclick="doSort('invoice_date')">Invoice Date <i class="fa fa-sort" id="sort-invoice_date2"></i></th>
                                        <th data-col="due_date" style="width:80px;cursor:pointer;" onclick="doSort('due_date')">Due Date <i class="fa fa-sort" id="sort-due_date"></i></th>
                                        <th data-col="currency" style="width:60px;text-align:center;cursor:pointer;" onclick="doSort('invoice_no')">Currency</th>
                                        <th data-col="amount" style="width:110px;cursor:pointer;" onclick="doSort('total_amount')">Amount <i class="fa fa-sort" id="sort-total_amount"></i></th>
                                        <th data-col="amount_ac" style="width:90px;text-align:right;">Amount (USD)</th>
                                        <th data-col="paid" style="width:110px;cursor:pointer;" onclick="doSort('paid_amount')">Paid Amount <i class="fa fa-sort" id="sort-paid_amount"></i></th>
                                        <th data-col="paid_ac" style="width:90px;text-align:right;">Paid (USD)</th>
                                        <th data-col="balance" style="width:110px;cursor:pointer;" onclick="doSort('balance_amount')">Balance <i class="fa fa-sort" id="sort-balance_amount"></i></th>
                                        <th data-col="balance_ac" style="width:90px;text-align:right;">Balance (USD)</th>
                                        <th data-col="last_paid" style="width:85px;">Last Paid Date</th>
                                        <th data-col="overdue" style="width:55px;text-align:center;">Over Due</th>
                                        <th data-col="office" style="width:55px;">Office</th>
                                        <th data-col="issuer" style="width:80px;">Issued by</th>
                                        <th data-col="issue_date" style="width:80px;">Issue Date</th>
                                        <th data-col="modified_by" style="width:90px;">Last Modified</th>
                                        <th data-col="mod_date" style="width:75px;">Mod. Date</th>
                                        <th data-col="mbl_no" style="width:110px;">MBL No.</th>
                                        <th data-col="hbl_no" style="width:110px;">HBL No.</th>
                                        <th data-col="status" style="width:65px;text-align:center;cursor:pointer;" onclick="doSort('status')">Status <i class="fa fa-sort" id="sort-status"></i></th>
                                        <th data-col="op" style="width:50px;">OP</th>
                                        <th data-col="sent_date" style="width:90px;">Sent Date</th>
                                    </tr>

                                    {{-- FILTER ROW (hidden by default) --}}
                                    <tr id="filter-row" style="display:none;">
                                        <td class="sticky-col" style="left:0;"></td>
                                        <td class="sticky-col" style="left:25px;"><input class="filter-input" data-col-idx="2" placeholder="Party..." oninput="filterOnInput()"></td>
                                        <td class="sticky-col" style="left:155px;"><input class="filter-input" data-col-idx="3" placeholder="Booking No..." oninput="filterOnInput()"></td>
                                        <td class="sticky-col" style="left:245px;"><input class="filter-input" data-col-idx="4" placeholder="Invoice No..." oninput="filterOnInput()"></td>
                                        <td><input class="filter-input" data-col-idx="6" placeholder="Type..." oninput="filterOnInput()"></td>
                                        <td colspan="23"></td>
                                        <td style="text-align:center;"><button class="btn-tool green" onclick="filterOnInput()" style="height:18px;">Filter</button></td>
                                    </tr>
                                </thead>
                                <tbody id="grid-body">
                                @forelse($invoices as $invoice)
                                    @php
                                        $hasSettlements = $invoice->hasActiveSettlements();
                                        $isApproved = method_exists($invoice, 'isApproved') 
                                            ? $invoice->isApproved() 
                                            : (in_array(strtoupper($invoice->status ?? ''), ['POSTED', 'PAID', 'PARTIAL', 'VOID']) || in_array($invoice->verification_status ?? '', ['Verified', 'Cancelled']));
                                        $isCancelled = method_exists($invoice, 'isCancelled') 
                                            ? $invoice->isCancelled() 
                                            : (strtoupper($invoice->status ?? '') === 'VOID' || ($invoice->verification_status ?? '') === 'Cancelled' || !empty($invoice->cancelled_at));
                                    @endphp
                                    <tr id="inv-row-{{ $invoice->id }}"
                                        data-id="{{ $invoice->id }}"
                                        data-inv-no="{{ $invoice->invoice_no }}"
                                        data-type="{{ $invoice->type }}"
                                        data-status="{{ $invoice->status }}"
                                        data-approved="{{ $isApproved ? '1' : '0' }}"
                                        data-cancelled="{{ $isCancelled ? '1' : '0' }}"
                                        data-locked="{{ $invoice->is_locked ? '1' : '0' }}"
                                        onclick="rowClick(event, this)"
                                    >
                                        {{-- Checkbox --}}
                                        <td class="sticky-col" style="width:25px;text-align:center;" onclick="event.stopPropagation()">
                                            <input type="checkbox" name="ids[]" value="{{ $invoice->id }}" class="row-check" onchange="updateToolbar()">
                                        </td>
                                        {{-- Party --}}
                                        <td class="sticky-col" style="width:130px;left:25px;">{{ $invoice->billTo ? Str::limit($invoice->billTo->name, 18) : '' }}</td>
                                        {{-- Booking No. --}}
                                        <td class="sticky-col" style="width:90px;left:155px;" onclick="event.stopPropagation()">
                                            @php
                                                $relatedShipment = null;
                                                try {
                                                    $relatedShipment = $invoice->invoiceable;
                                                } catch (\Throwable $e) {
                                                    $relatedShipment = null;
                                                }
                                                $bookingFileNo = $relatedShipment ? (method_exists($relatedShipment, 'getFileNoAttribute') ? $relatedShipment->file_no : ($relatedShipment->file_no ?? ($relatedShipment->bkg_no ?? ($relatedShipment->booking_no ?? null)))) : null;
                                                $shipmentUrl = $invoice->shipment_url;
                                            @endphp
                                            @if($bookingFileNo)
                                                @if($shipmentUrl)
                                                    <a href="{{ $shipmentUrl }}" class="col-link" title="Open Booking View ({{ $bookingFileNo }})" style="color:#2563eb;font-weight:600;">
                                                        {{ Str::limit($bookingFileNo, 14) }}
                                                    </a>
                                                @else
                                                    <span style="font-weight:600;color:#64748b;" title="{{ $bookingFileNo }}">{{ Str::limit($bookingFileNo, 14) }}</span>
                                                @endif
                                            @endif
                                        </td>
                                        {{-- Invoice No. --}}
                                        <td class="sticky-col" style="width:100px;left:245px;">
                                            @if($invoice->is_locked)
                                                <i class="fa fa-lock" style="color:#ef4444;margin-right:3px;" title="Locked"></i>
                                            @endif
                                            <a href="{{ route('accounting.invoices.show', $invoice) }}" class="col-link">{{ $invoice->invoice_no }}</a>
                                        </td>
                                        {{-- Scrollable columns --}}
                                        <td><span style="font-weight:600;color:{{ $invoice->type === 'AP' ? '#e08283' : '#3b82f6' }};">{{ $invoice->type ?? 'AR' }}</span></td>
                                        <td>{{ $invoice->created_at ? $invoice->created_at->format('m-d-Y') : '' }}</td>
                                        <td style="text-align:center;">
                                            @php
                                                $statusBadge = match($invoice->status) {
                                                    'DRAFT' => ($invoice->verification_status === 'Rejected' ? 'badge-void' : 'badge-draft'),
                                                    'POSTED' => 'badge-posted',
                                                    'PAID' => 'badge-paid',
                                                    'PARTIAL' => 'badge-partial',
                                                    'VOID' => 'badge-void',
                                                    default => 'badge-draft',
                                                };
                                                if ($isCancelled) {
                                                    $statusBadge = 'badge-void';
                                                }
                                                $displayStatus = $isCancelled
                                                    ? 'CANCELLED'
                                                    : ($hasSettlements
                                                        ? ($invoice->status === 'PAID' ? 'PAID (LOCKED)' : 'PARTIAL (LOCKED)')
                                                        : ($invoice->status === 'DRAFT' && $invoice->verification_status === 'Rejected'
                                                            ? 'DRAFT (REJECTED)'
                                                            : ($invoice->status === 'DRAFT' && $invoice->verification_status === 'Pending Verification'
                                                                ? 'DRAFT (PENDING)'
                                                                : $invoice->status)));
                                            @endphp
                                            <span class="badge-status {{ $statusBadge }}">{{ $displayStatus }}</span>
                                        </td>
                                        <td>
                                            @if($invoice->verifier)
                                                <span style="font-weight:600;color:#166534;" title="Verified at {{ $invoice->verified_at }}">
                                                    {{ $invoice->verifier->name }}
                                                </span>
                                            @elseif($invoice->verified_by)
                                                <span style="color:#64748b;">User #{{ $invoice->verified_by }}</span>
                                            @else
                                                <span style="color:#94a3b8;font-style:italic;">—</span>
                                            @endif
                                        </td>
                                        <td>{{ $invoice->invoice_date ? $invoice->invoice_date->format('m-d-Y') : '' }}</td>
                                        <td>{{ $invoice->due_date ? $invoice->due_date->format('m-d-Y') : '' }}</td>
                                        @php
                                            $rowCurrency = $invoice->currency ? $invoice->currency->code : 'USD';
                                            $usdTotal = (float) ($invoice->total_amount_usd ?? 0);
                                            $usdFactor = ($usdTotal > 0 && (float) $invoice->total_amount > 0)
                                                ? ($usdTotal / (float) $invoice->total_amount)
                                                : 1.0;
                                        @endphp
                                        <td style="text-align:center;">
                                            <span style="font-weight:700;font-size:10px;padding:1px 6px;border-radius:3px;{{ $rowCurrency === 'BDT' ? 'background:#ecfdf5;color:#047857;border:1px solid #a7f3d0;' : 'background:#eff6ff;color:#1d4ed8;border:1px solid #bfdbfe;' }}">{{ $rowCurrency }}</span>
                                        </td>
                                        <td>
                                            <div class="currency-block">
                                                <span><span class="cur">{{ $rowCurrency }}</span> {{ number_format($invoice->total_amount, 2) }}</span>
                                            </div>
                                        </td>
                                        <td style="text-align:right;vertical-align:top;">{{ number_format($usdTotal > 0 ? $usdTotal : $invoice->total_amount, 2) }}</td>
                                        <td>
                                            <div class="currency-block">
                                                <span><span class="cur">{{ $invoice->currency ? $invoice->currency->code : 'USD' }}</span> {{ number_format($invoice->paid_amount, 2) }}</span>
                                            </div>
                                        </td>
                                        <td style="text-align:right;vertical-align:top;">{{ number_format((float) $invoice->paid_amount * $usdFactor, 2) }}</td>
                                        <td>
                                            <div class="currency-block">
                                                <span><span class="cur">{{ $invoice->currency ? $invoice->currency->code : 'USD' }}</span> {{ number_format($invoice->balance_amount, 2) }}</span>
                                            </div>
                                        </td>
                                        <td style="text-align:right;vertical-align:top;">{{ number_format((float) $invoice->balance_amount * $usdFactor, 2) }}</td>
                                        <td></td>
                                        <td style="text-align:center;">{{ $invoice->due_date && $invoice->due_date->isPast() && $invoice->status !== 'PAID' ? (int) $invoice->due_date->diffInDays(now()) : '0' }}</td>
                                        <td>{{ $invoice->office ? $invoice->office->code : '--' }}</td>
                                        <td>{{ $invoice->issuer ? $invoice->issuer->name : '--' }}</td>
                                        <td>{{ $invoice->created_at ? $invoice->created_at->format('m-d-Y') : '' }}</td>
                                        <td>--</td>
                                        <td>{{ $invoice->updated_at ? $invoice->updated_at->format('m-d-Y') : '' }}</td>
                                        <td>{{ $invoice->mbl_no ?? optional($relatedShipment)->mbl_no ?? optional($relatedShipment)->mawb_no ?? '--' }}</td>
                                        <td>{{ optional($relatedShipment)->hbl_no ?? optional($relatedShipment)->hawb_no ?? '--' }}</td>
                                        <td style="text-align:center;"><span class="badge-status {{ $statusBadge }}">{{ $displayStatus }}</span></td>
                                        <td>--</td>
                                        <td></td>
                                    </tr>
                                @empty
                                    <tr id="empty-row">
                                        <td colspan="32" style="text-align:center;padding:30px 10px;color:#94a3b8;">
                                            <i class="fa fa-inbox" style="font-size:28px;display:block;margin-bottom:8px;"></i>
                                            No invoices found.
                                        </td>
                                    </tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </form>

            {{-- PAGINATION --}}
            <div class="portlet-tool bottom">
                <div style="display:flex;justify-content:space-between;width:100%;align-items:center;">
                    <div id="pagination-container">{{ $invoices->links() }}</div>
                    <div style="font-size:10px;color:#64748b;">
                        Showing <span id="stat-first">{{ $invoices->firstItem() ?? 0 }}</span> – <span id="stat-last">{{ $invoices->lastItem() ?? 0 }}</span> of <span id="stat-total">{{ $invoices->total() }}</span> records
                    </div>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
    /* ================================================================
       TOOLBAR — checkbox management & Document Control
    ================================================================ */
    function updateToolbar() {
        const checked  = [...document.querySelectorAll('.row-check:checked')];
        const all      = [...document.querySelectorAll('.row-check')];
        const n        = checked.length;
        const sa       = document.getElementById('select-all');
        if (sa) {
            sa.checked        = n === all.length && all.length > 0;
            sa.indeterminate  = n > 0 && n < all.length;
        }

        let hasApproved = false;
        let hasLocked = false;
        let allLocked = n > 0;
        let selectedCancelCandidate = null;
        checked.forEach(cb => {
            const row = cb.closest('tr');
            if (row) {
                if (row.dataset.approved === '1') {
                    hasApproved = true;
                }
                if (row.dataset.locked === '1') {
                    hasLocked = true;
                } else {
                    allLocked = false;
                }
                if (n === 1) {
                    selectedCancelCandidate = {
                        id: row.dataset.id,
                        invNo: row.dataset.invNo,
                        isApproved: row.dataset.approved === '1',
                        isCancelled: row.dataset.cancelled === '1',
                        isLocked: row.dataset.locked === '1',
                        status: row.dataset.status
                    };
                }
            }
        });

        const btnLock = document.getElementById('btn-lock');
        if (btnLock) {
            btnLock.disabled = (n === 0);
            btnLock.title = n > 0 ? (allLocked ? 'Unlock Selected' : 'Lock Selected') : 'Select invoice(s) to lock or unlock';
            const lockIcon = document.getElementById('btn-lock-icon');
            const lockLabel = document.getElementById('btn-lock-label');
            if (lockIcon) {
                lockIcon.className = allLocked ? 'fa fa-unlock' : 'fa fa-lock';
            }
            if (lockLabel) {
                lockLabel.textContent = allLocked ? 'Unlock' : 'Lock';
            }
        }

        const btnDelete = document.getElementById('btn-delete');
        if (btnDelete) {
            btnDelete.disabled = (n === 0 || hasApproved || hasLocked);
            if (hasLocked) {
                btnDelete.title = 'This document is locked. Unlock it first.';
            } else if (hasApproved) {
                btnDelete.title = 'Document Control: Approved/Posted invoices cannot be deleted. Use Admin Cancel instead.';
            } else {
                btnDelete.title = n > 0 ? 'Delete Selected' : 'Delete Selected';
            }
        }

        const btnCopy = document.getElementById('btn-copy');
        if (btnCopy) {
            btnCopy.disabled = n !== 1;
        }

        const btnCancel = document.getElementById('btn-cancel-doc');
        if (btnCancel) {
            btnCancel.disabled = !(n === 1 && selectedCancelCandidate && !selectedCancelCandidate.isCancelled);
        }

        const isSingleSelected = (n === 1);
        const btnPrintPayable = document.getElementById('btn-print-payable');
        if (btnPrintPayable) {
            btnPrintPayable.disabled = !(isSingleSelected && !hasLocked);
            const docNo = checked[0]?.closest('tr')?.dataset?.invNo || '';
            btnPrintPayable.title = isSingleSelected
                ? (hasLocked ? 'This document is locked. Unlock it first.' : 'Print Document (' + docNo + ')')
                : 'Select 1 document to print';
        }

        const badge = document.getElementById('sel-badge');
        if (badge) {
            badge.style.display = n > 0 ? 'inline' : 'none';
            badge.textContent   = n + ' selected';
        }

        document.querySelectorAll('#grid-body tr[data-id]').forEach(row => {
            const cb = row.querySelector('.row-check');
            row.classList.toggle('row-selected', cb && cb.checked);
        });
    }

    function toggleSelectAll(el) {
        document.querySelectorAll('.row-check').forEach(cb => cb.checked = el.checked);
        updateToolbar();
    }

    /* ================================================================
       ROW CLICK
    ================================================================ */
    function rowClick(e, row) {
        const skip = ['A', 'INPUT', 'BUTTON', 'I', 'SPAN'];
        if (skip.includes(e.target.tagName)) return;
        const cb = row.querySelector('.row-check');
        if (cb) { cb.checked = !cb.checked; updateToolbar(); }
    }

    /* ================================================================
       PRINT SELECTED DOCUMENT (INV / DN / CN)
    ================================================================ */
    function printSelectedDoc() {
        const checked = [...document.querySelectorAll('.row-check:checked')];
        if (checked.length !== 1) {
            showToast('warning', 'Please select exactly one document to print.');
            return;
        }
        const row = checked[0].closest('tr');
        if (!row || !row.dataset.id) {
            showToast('warning', 'Invalid document selection.');
            return;
        }
        if (row.dataset.locked === '1') {
            showToast('error', 'This document is locked. Unlock it first.');
            return;
        }
        const invId = row.dataset.id;
        window.open('/accounting/invoice/' + invId + '/print', '_blank');
    }

    // Backward-compatible alias
    function printSelectedPayable() {
        printSelectedDoc();
    }

    /* ================================================================
       DELETE — Document Control Guard
    ================================================================ */
    function confirmDelete() {
        const checked = [...document.querySelectorAll('.row-check:checked')];
        if (!checked.length) return;
        const hasLocked = checked.some(cb => cb.closest('tr')?.dataset.locked === '1');
        if (hasLocked) {
            showToast('error', 'This document is locked. Unlock it first.');
            return;
        }
        const hasApproved = checked.some(cb => cb.closest('tr')?.dataset.approved === '1');
        if (hasApproved) {
            showToast('error', 'Document Control: Approved invoices cannot be deleted. Administrators must use the Cancel action.');
            return;
        }
        document.getElementById('confirm-msg').textContent =
            `You are about to permanently delete ${checked.length} invoice(s). This cannot be undone.`;
        document.getElementById('confirm-overlay').classList.add('open');
    }
    function closeConfirm() {
        document.getElementById('confirm-overlay').classList.remove('open');
    }
    function executeDelete() {
        closeConfirm();
        const ids = getSelectedIds();
        if (!ids.length) return;
        showToast('info', 'Deleting...');
        fetch('{{ route("accounting.invoices.bulk-delete") }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                'Accept': 'application/json'
            },
            body: JSON.stringify({ ids }),
        }).then(r => r.json()).then(data => {
            if (data.success) {
                showToast('success', data.message || 'Deleted successfully');
                setTimeout(() => window.location.reload(), 600);
            } else {
                showToast('error', data.message || 'Failed to delete');
            }
        }).catch(() => showToast('error', 'Failed to delete'));
    }

    /* ================================================================
       ADMIN DOCUMENT CANCELLATION (Mandatory Reason Popup)
    ================================================================ */
    function openCancelModal() {
        const checked = [...document.querySelectorAll('.row-check:checked')];
        if (checked.length !== 1) {
            showToast('info', 'Please select exactly one document to cancel.');
            return;
        }
        const row = checked[0].closest('tr');
        if (!row) return;
        if (row.dataset.cancelled === '1') {
            showToast('info', 'This document is already cancelled.');
            return;
        }
        const id = row.dataset.id;
        const invNo = row.dataset.invNo;
        const overlay = document.getElementById('cancel-doc-overlay');
        if (!overlay) return;
        document.getElementById('cancel-doc-id').value = id;
        document.getElementById('cancel-doc-title').textContent = '#' + invNo;
        document.getElementById('cancel-doc-reason').value = '';
        overlay.classList.add('open');
        document.getElementById('cancel-doc-reason').focus();
    }

    function closeCancelModal() {
        const overlay = document.getElementById('cancel-doc-overlay');
        if (overlay) overlay.classList.remove('open');
    }

    async function executeCancelDoc(e) {
        e.preventDefault();
        const id = document.getElementById('cancel-doc-id').value;
        const reason = document.getElementById('cancel-doc-reason').value.trim();
        if (!reason || reason.length < 5) {
            showToast('error', 'Please enter a valid cancellation reason (minimum 5 characters).');
            return;
        }
        const submitBtn = document.getElementById('btn-submit-cancel');
        if (submitBtn) { submitBtn.disabled = true; submitBtn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Cancelling...'; }

        try {
            const resp = await fetch(`/accounting/invoice/${id}/cancel`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ reason: reason })
            });
            const data = await resp.json();
            if (data.success) {
                closeCancelModal();
                showToast('success', data.message || 'Document successfully cancelled.');
                setTimeout(() => window.location.reload(), 600);
            } else {
                showToast('error', data.message || 'Failed to cancel document.');
                if (submitBtn) { submitBtn.disabled = false; submitBtn.innerHTML = '<i class="fa fa-ban"></i> Confirm Cancellation'; }
            }
        } catch (err) {
            showToast('error', 'Failed to cancel document.');
            if (submitBtn) { submitBtn.disabled = false; submitBtn.innerHTML = '<i class="fa fa-ban"></i> Confirm Cancellation'; }
        }
    }

    /* ================================================================
       COPY — navigate to duplicate route
    ================================================================ */
    function copySelected() {
        const checked = [...document.querySelectorAll('.row-check:checked')];
        if (checked.length !== 1) return;
        const id = checked[0].value;
        showToast('info', 'Copying invoice...');
        setTimeout(() => {
            window.location.href = '{{ route("accounting.invoices.duplicate", "ID") }}'.replace('ID', id);
        }, 400);
    }

    function getSelectedIds() {
        return [...document.querySelectorAll('.row-check:checked')].map(cb => cb.value);
    }

    function batchUpdateStatus(status) {
        const panel = document.getElementById('Tools-panel');
        if(panel) panel.style.display = 'none';
        
        const ids = getSelectedIds();
        if (ids.length === 0) {
            showToast('warning', 'Please select at least one invoice.');
            return;
        }

        if (!confirm(`Are you sure you want to change the status of ${ids.length} invoice(s) to ${status}?`)) return;

        showToast('info', 'Updating status...');
        
        fetch('{{ route("accounting.invoices.batch-update-status") }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            body: JSON.stringify({ ids: ids, status: status })
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                showToast('success', data.message);
                updateGrid(window.location.href);
            } else {
                showToast('error', data.message || 'Failed to update status.');
            }
        })
        .catch(err => {
            console.error(err);
            showToast('error', 'An error occurred during update.');
        });
    }

    function getSelectedInvoiceData() {
        return [...document.querySelectorAll('.row-check:checked')].map(cb => {
            const row = cb.closest('tr[data-id]');
            return {
                id: cb.value,
                inv_no: row?.dataset.invNo || '',
            };
        });
    }

    /* ================================================================
       LOCK / UNLOCK SELECTED
    ================================================================ */
    async function toggleLockSelected() {
        const checked = [...document.querySelectorAll('.row-check:checked')];
        if (!checked.length) {
            showToast('info', 'Please select at least one invoice.');
            return;
        }
        const ids = checked.map(cb => cb.value);
        const rows = checked.map(cb => cb.closest('tr'));
        const allLocked = rows.every(r => r && r.dataset.locked === '1');
        const targetLock = !allLocked;
        if (!confirm((targetLock ? 'Lock' : 'Unlock') + ' ' + ids.length + ' selected invoice(s)?')) return;

        try {
            const resp = await fetch('{{ route("accounting.invoices.toggle-lock") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ ids: ids, lock: targetLock })
            });
            const data = await resp.json();
            if (data.success) {
                showToast('success', data.message || 'Updated.');
                setTimeout(() => window.location.reload(), 500);
            } else {
                showToast('error', data.message || 'Failed to update lock.');
            }
        } catch (e) {
            showToast('error', 'Failed to update lock.');
        }
    }

    /* ================================================================
       SEARCH & STATUS — AJAX (no hard refresh)
    ================================================================ */
    var searchDebounce;
    function quickSearch(val) {
        clearTimeout(searchDebounce);
        searchDebounce = setTimeout(() => {
            const q = val.trim();
            const url = new URL(window.location.href);
            if (!q) url.searchParams.delete('search'); else url.searchParams.set('search', q);
            url.searchParams.set('page', '1');
            updateGrid(url.toString());
        }, 300);
    }

    function applyStatusFilter(val) {
        const url = new URL(window.location.href);
        if (!val) url.searchParams.delete('status'); else url.searchParams.set('status', val);
        url.searchParams.set('page', '1');
        updateGrid(url.toString());
    }

    function applyPageSize(val) {
        const url = new URL(window.location.href);
        url.searchParams.set('limit', val);
        url.searchParams.set('page', '1');
        updateGrid(url.toString());
    }

    /* ================================================================
       SORTING — AJAX (no hard refresh)
    ================================================================ */
    var sortField = '{{ request('sort', 'created_at') }}';
    var sortDir = '{{ request('dir', 'desc') }}';

    function doSort(field) {
        if (sortField === field) {
            sortDir = sortDir === 'asc' ? 'desc' : 'asc';
        } else {
            sortField = field;
            sortDir = 'asc';
        }
        const url = new URL(window.location.href);
        url.searchParams.set('sort', sortField);
        url.searchParams.set('dir', sortDir);
        url.searchParams.set('page', '1');
        updateGrid(url.toString());
    }

    /* ================================================================
       FILTER ROW
    ================================================================ */
    function toggleFilter() {
        var filterRow = document.getElementById('filter-row');
        var isVisible = filterRow.style.display === 'table-row';
        filterRow.style.display = isVisible ? 'none' : 'table-row';
        document.getElementById('btn-filter').classList.toggle('active', !isVisible);

        if (!isVisible) {
            const urlParams = new URLSearchParams(window.location.search);
            document.querySelectorAll('.filter-input').forEach(inp => {
                const idx = parseInt(inp.dataset.colIdx);
                if (idx === 2) inp.value = urlParams.get('filter_party') || '';
                else if (idx === 3) inp.value = urlParams.get('filter_file_no') || '';
                else if (idx === 4) inp.value = urlParams.get('filter_inv_no') || '';
                else if (idx === 6) inp.value = urlParams.get('filter_type') || '';
            });
            document.querySelector('.filter-input')?.focus();
        } else {
            document.querySelectorAll('.filter-input').forEach(i => { i.value = ''; });
            filterOnInput();
        }
    }

    /* ================================================================
       AJAX GRID UPDATE — fetch filtered/paginated HTML without page refresh
    ================================================================ */
    async function updateGrid(url, pushState) {
        if (pushState === undefined) pushState = true;
        try {
            const response = await fetch(url);
            if (!response.ok) throw new Error('Network response was not ok');
            const html = await response.text();
            const parser = new DOMParser();
            const doc = parser.parseFromString(html, 'text/html');
            const newBody = doc.getElementById('grid-body');
            const newPagination = doc.getElementById('pagination-container');
            if (newBody) document.getElementById('grid-body').innerHTML = newBody.innerHTML;
            if (newPagination) document.getElementById('pagination-container').innerHTML = newPagination.innerHTML;
            const newStats = doc.querySelector('.portlet-tool.bottom div:last-child');
            if (newStats) {
                const text = newStats.textContent;
                const matches = text.match(/\d+/g);
                if (matches && matches.length >= 3) {
                    document.getElementById('stat-first').textContent = matches[0];
                    document.getElementById('stat-last').textContent = matches[1];
                    document.getElementById('stat-total').textContent = matches[2];
                }
            }
            const newInvTotal = doc.getElementById('stat-inv-total');
            const newPaidTotal = doc.getElementById('stat-paid-total');
            const newBalTotal = doc.getElementById('stat-bal-total');
            if (newInvTotal) document.getElementById('stat-inv-total').textContent = newInvTotal.textContent;
            if (newPaidTotal) document.getElementById('stat-paid-total').textContent = newPaidTotal.textContent;
            if (newBalTotal) document.getElementById('stat-bal-total').textContent = newBalTotal.textContent;
            if (pushState) window.history.pushState({ gridUrl: url }, '', url);
            updateToolbar();
        } catch (e) {
            console.error(e);
            showToast('error', 'Failed to update grid');
        }
    }

    window.addEventListener('popstate', function(e) {
        if (e.state && e.state.gridUrl) {
            updateGrid(e.state.gridUrl, false);
        }
    });

    document.addEventListener('click', function(e) {
        const link = e.target.closest('.pagination a');
        if (link) {
            e.preventDefault();
            updateGrid(link.href);
        }
    });

    /* ================================================================
       FILTER ROW — auto-filter on typing via AJAX
    ================================================================ */
    var filterDebounce;
    function filterOnInput() {
        clearTimeout(filterDebounce);
        filterDebounce = setTimeout(() => {
            const inputs = [...document.querySelectorAll('#filter-row .filter-input')];
            var url = new URL(window.location.href);
            url.search = '';
            const filterMap = { 2: 'filter_party', 3: 'filter_file_no', 4: 'filter_inv_no', 6: 'filter_type' };
            inputs.forEach(inp => {
                const v = inp.value.trim();
                if (!v) return;
                const param = filterMap[inp.dataset.colIdx];
                if (param) url.searchParams.set(param, v);
            });
            url.searchParams.set('page', '1');
            updateGrid(url.toString());
        }, 300);
    }

    /* ================================================================
       MAKE PAYMENT (AP) & RECEIVE PAYMENT (AR)
    ================================================================ */
    function makePayment() {
        const selected = getSelectedInvoiceData();
        if (selected.length === 0) {
            showToast('info', 'Please select one or more invoices to make a payment.');
            return;
        }
        if (selected.length === 1) {
            window.location.href = '{{ route("accounting.payment-make") }}?invoice_id=' + encodeURIComponent(selected[0].id);
            return;
        }
        window.location.href = '{{ route("accounting.payment-make") }}?invoice_ids=' + encodeURIComponent(selected.map(s => s.id).join(','));
    }

    function receivePayment() {
        const selected = getSelectedInvoiceData();
        if (selected.length === 0) {
            showToast('info', 'Please select one or more invoices to receive a payment.');
            return;
        }
        if (selected.length === 1) {
            window.location.href = '{{ route("accounting.payment-receive") }}?invoice_id=' + encodeURIComponent(selected[0].id);
            return;
        }
        window.location.href = '{{ route("accounting.payment-receive") }}?invoice_ids=' + encodeURIComponent(selected.map(s => s.id).join(','));
    }

    /* ================================================================
       PAYMENT PORTAL — modal showing outstanding invoices
    ================================================================ */
    function openPaymentPortal() {
        const overlay = document.getElementById('payment-portal-overlay');
        if (!overlay) return;
        overlay.classList.add('open');
        loadPaymentPortalData();
    }

    function closePaymentPortal() {
        const overlay = document.getElementById('payment-portal-overlay');
        if (overlay) overlay.classList.remove('open');
    }

    async function loadPaymentPortalData() {
        const container = document.getElementById('portal-invoices-body');
        if (!container) return;
        container.innerHTML = '<tr><td colspan="7" style="text-align:center;padding:20px;color:#94a3b8;"><i class="fa fa-spinner fa-spin"></i> Loading...</td></tr>';
        try {
            const url = new URL('{{ route("accounting.invoices.index") }}');
            url.searchParams.set('status', 'POSTED');
            url.searchParams.set('limit', '50');
            const response = await fetch(url.toString());
            const html = await response.text();
            const parser = new DOMParser();
            const doc = parser.parseFromString(html, 'text/html');
            const rows = doc.querySelectorAll('#grid-body tr[data-id]');
            if (rows.length === 0) {
                container.innerHTML = '<tr><td colspan="7" style="text-align:center;padding:20px;color:#94a3b8;">No outstanding invoices found.</td></tr>';
                return;
            }
            let html_rows = '';
            rows.forEach(row => {
                const invNo = row.dataset.invNo || '';
                const cells = row.querySelectorAll('td');
                const party = cells[2] ? cells[2].textContent.trim() : '';
                const amount = cells[11] ? cells[11].textContent.trim() : '';
                const balance = cells[16] ? cells[16].textContent.trim() : '';
                html_rows += '<tr style="border-bottom:1px solid #e2e8f0;">' +
                    '<td style="padding:6px 8px;"><input type="checkbox" class="portal-check" value="' + row.dataset.id + '"></td>' +
                    '<td style="padding:6px 8px;font-weight:600;">' + invNo + '</td>' +
                    '<td style="padding:6px 8px;">' + party + '</td>' +
                    '<td style="padding:6px 8px;text-align:right;">' + amount + '</td>' +
                    '<td style="padding:6px 8px;text-align:right;color:#e08283;">' + balance + '</td>' +
                    '<td style="padding:6px 8px;text-align:center;"><span class="badge-status badge-posted">POSTED</span></td>' +
                    '<td style="padding:6px 8px;text-align:center;"><a href="{{ url("accounting/payment/receive") }}?invoice_id=' + row.dataset.id + '" class="btn-tool green" style="font-size:9px;padding:2px 8px;">Pay</a></td>' +
                    '</tr>';
            });
            container.innerHTML = html_rows;
        } catch (e) {
            container.innerHTML = '<tr><td colspan="7" style="text-align:center;padding:20px;color:#e08283;">Failed to load data.</td></tr>';
        }
    }

    function portalSelectAll(cb) {
        document.querySelectorAll('.portal-check').forEach(c => c.checked = cb.checked);
    }

    function portalBulkPay() {
        const checked = [...document.querySelectorAll('.portal-check:checked')];
        if (checked.length === 0) { showToast('info', 'Select invoices to pay.'); return; }
        if (checked.length === 1) {
            window.location.href = '{{ url("accounting/payment/receive") }}?invoice_id=' + checked[0].value;
        } else {
            window.location.href = '{{ url("accounting/payment/receive") }}?invoice_ids=' + checked.map(c => c.value).join(',');
        }
    }

    /* ================================================================
       BATCH UPDATE INVOICES
    ================================================================ */
    function batchUpdateInvoices() {
        const selected = getSelectedIds();
        if (selected.length === 0) {
            showToast('info', 'Please select one or more invoices to batch update.');
            return;
        }
        const overlay = document.getElementById('batch-update-overlay');
        if (!overlay) return;
        document.getElementById('batch-update-count').textContent = selected.length;
        overlay.classList.add('open');
    }

    function closeBatchUpdate() {
        const overlay = document.getElementById('batch-update-overlay');
        if (overlay) overlay.classList.remove('open');
    }

    async function executeBatchUpdate() {
        const status = document.getElementById('batch-new-status').value;
        const ids = getSelectedIds();
        if (!ids.length) return;
        if (!status) { showToast('info', 'Select a target status.'); return; }
        closeBatchUpdate();
        showToast('info', 'Updating ' + ids.length + ' invoice(s)...');
        try {
            const resp = await fetch('{{ route("accounting.invoices.batch-update-status") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ ids: ids, status: status }),
            });
            const data = await resp.json();
            if (data.success) {
                showToast('success', data.message || ids.length + ' invoice(s) updated to ' + status + '.');
            } else {
                showToast('error', data.message || 'Failed to update invoices.');
            }
        } catch (e) {
            showToast('error', 'Failed to batch update.');
        }
        setTimeout(() => { const url = new URL(window.location.href); updateGrid(url.toString()); }, 500);
    }

    /* ================================================================
       CREATE FROM AR / AP
    ================================================================ */
    function createFromAR() {
        window.location.href = '{{ route("accounting.invoices.create") }}?type=AR';
    }
    function createFromAP() {
        window.location.href = '{{ route("accounting.invoices.create") }}?type=AP';
    }

    /* ================================================================
       BATCH SEND INVOICES
    ================================================================ */
    function batchSendInvoices() {
        const selected = getSelectedInvoiceData();
        if (selected.length === 0) {
            showToast('info', 'Please select invoices to send.');
            return;
        }
        showToast('info', 'Sending ' + selected.length + ' invoice(s) via email...');
        fetch('{{ route("accounting.invoices.index") }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                'Accept': 'application/json'
            },
            body: JSON.stringify({ action: 'batch_send', ids: selected.map(s => s.id) }),
        }).then(r => r.json()).then(data => {
            showToast('success', selected.length + ' invoice(s) queued for sending.');
        }).catch(() => showToast('info', 'Batch send feature is being configured.'));
    }

    /* ================================================================
       CONFIG PANEL — column visibility
    ================================================================ */
    var PINNED_COLS = ['check', 'party', 'file_no', 'inv_no', 'color'];

    function toggleConfig() {
        const panel = document.getElementById('config-panel');
        const open  = panel.style.display === 'none';
        panel.style.display = open ? 'block' : 'none';
        document.getElementById('btn-config').classList.toggle('active', open);
        if (open) buildConfigPanel();
    }
    
    function toggleTools() {
        const panel = document.getElementById('Tools-panel');
        const btn = document.getElementById('btn-Tools');
        if (!panel || !btn) return;
        const open  = panel.style.display === 'none';
        panel.style.display = open ? 'block' : 'none';
        btn.classList.toggle('active', open);
    }

    function buildConfigPanel() {
        const container = document.getElementById('col-toggles');
        container.innerHTML = '';
        document.querySelectorAll('#header-row th[data-col]').forEach(th => {
            if (PINNED_COLS.includes(th.dataset.col)) return;
            const label = document.createElement('label');
            const cb    = document.createElement('input');
            cb.type    = 'checkbox';
            cb.checked = th.style.display !== 'none';
            cb.onchange = () => toggleColumn(th.dataset.col, cb.checked);
            label.appendChild(cb);
            label.append(' ' + th.textContent.trim());
            container.appendChild(label);
        });
    }

    function toggleColumn(colName, show) {
        const th  = document.querySelector(`#header-row th[data-col="${colName}"]`);
        if (!th) return;
        const idx = [...th.parentElement.children].indexOf(th);
        th.style.display = show ? '' : 'none';
        document.querySelectorAll('#grid-body tr, #filter-row').forEach(row => {
            const cell = row.querySelectorAll('td, th')[idx];
            if (cell) cell.style.display = show ? '' : 'none';
        });
    }

    document.addEventListener('click', e => {
        const configPanel = document.getElementById('config-panel');
        const configBtn   = document.getElementById('btn-config');
        if (configPanel && configBtn && configPanel.style && configPanel.style.display !== 'none' && !configPanel.contains(e.target) && !configBtn.contains(e.target)) {
            configPanel.style.display = 'none';
            configBtn.classList.remove('active');
        }
        
        const ToolsPanel = document.getElementById('Tools-panel');
        const ToolsBtn   = document.getElementById('btn-Tools');
        if (ToolsPanel && ToolsBtn && ToolsPanel.style && ToolsPanel.style.display !== 'none' && !ToolsPanel.contains(e.target) && !ToolsBtn.contains(e.target)) {
            ToolsPanel.style.display = 'none';
            ToolsBtn.classList.remove('active');
        }
    });

    /* ================================================================
       COLOR PICKER
    ================================================================ */
    var COLOR_OPTIONS = [
        { label: 'Urgent', value: '#E08283' },
        { label: 'Ready to bill', value: '#F3C200' },
        { label: 'Ready to close', value: '#25A69A' },
        { label: 'Postpone', value: '#4B77BE' },
        { label: 'Freight Finalized', value: '#9B9B9B' },
    ];

    var _colorInvoiceId = null;

    function openColorPicker(id, currentColor) {
        _colorInvoiceId = id;
        const grid = document.getElementById('color-picker-grid');
        grid.innerHTML = COLOR_OPTIONS.map(o => {
            const active = o.value === currentColor;
            return `<div class="color-picker-opt ${active ? 'active' : ''}" onclick="selectColor('${o.value}', this)"><span class="swatch" style="background:${o.value}"></span><span>${o.label}</span><i class="fa fa-check"></i></div>`;
        }).join('');
        document.getElementById('color-picker-overlay').classList.add('open');
    }

    function selectColor(color, el) {
        document.querySelectorAll('.color-picker-opt').forEach(c => c.classList.remove('active'));
        el.classList.add('active');
        const id = _colorInvoiceId;
        fetch('{{ route("accounting.invoices.update-color", "ID") }}'.replace('ID', id), {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                'Accept': 'application/json'
            },
            body: JSON.stringify({ color }),
        }).then(r => r.json()).then(data => {
            if (data.success) {
                const span = document.querySelector(`#inv-row-${id} .color-mark`);
                if (span) span.style.background = color;
                showToast('success', 'Status color updated');
            }
        }).catch(() => showToast('error', 'Failed to update color'));
        closeColorPicker();
    }

    function closeColorPicker() {
        document.getElementById('color-picker-overlay').classList.remove('open');
        _colorInvoiceId = null;
    }

    function clearColor() {
        const id = _colorInvoiceId;
        fetch('{{ route("accounting.invoices.update-color", "ID") }}'.replace('ID', id), {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                'Accept': 'application/json'
            },
            body: JSON.stringify({ color: '' }),
        }).then(r => r.json()).then(data => {
            if (data.success) {
                const span = document.querySelector(`#inv-row-${id} .color-mark`);
                if (span) span.style.background = '#94a3b8';
                showToast('success', 'Status color cleared');
            }
        }).catch(() => showToast('error', 'Failed to clear color'));
        closeColorPicker();
    }

    /* ================================================================
       TOAST NOTIFICATIONS
    ================================================================ */
    function showToast(type, msg) {
        const icons = { success: 'check-circle', error: 'times-circle', info: 'info-circle' };
        const t = document.createElement('div');
        t.className = `toast ${type}`;
        t.innerHTML = `<i class="fa fa-${icons[type] || 'info-circle'}"></i> ${msg}`;
        document.getElementById('toast-container').appendChild(t);
        setTimeout(() => t.remove(), 3000);
    }

    @if(session('success'))
        showToast('success', @json(session('success')));
    @endif
    @if(session('error'))
        showToast('error', @json(session('error')));
    @endif

    document.addEventListener('DOMContentLoaded', function() {
        const urlParams = new URLSearchParams(window.location.search);
        const statusVal = urlParams.get('status');
        if (statusVal) {
            const selectEl = document.getElementById('status-filter');
            if (selectEl) {
                if (statusVal.toUpperCase() === 'CANCELLED' || statusVal.toUpperCase() === 'VOID') {
                    selectEl.value = 'VOID';
                } else {
                    selectEl.value = statusVal;
                }
            }
        }
    });
    </script>
    @endpush
</x-layout>
