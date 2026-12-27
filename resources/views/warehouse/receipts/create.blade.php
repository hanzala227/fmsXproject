<x-layout>
    @push('styles')
    <x-form-styles />
    <style>
        .nav-tabs-custom { margin-bottom: 8px; border-bottom: 2px solid #e2e8f0; display: flex; gap: 4px; background: #fff; padding: 4px 8px 0 8px; border-radius: 2px 2px 0 0; }
        .nav-tabs-custom .tab-item { padding: 6px 14px; font-size: 11px; font-weight: 600; color: #64748b; border-bottom: 2px solid transparent; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; transition: all 0.15s; }
        .nav-tabs-custom .tab-item:hover { color: #2563eb; background: #f8fafc; }
        .nav-tabs-custom .tab-item.active { color: #2563eb; font-weight: 700; border-bottom-color: #2563eb; background: #eff6ff; }
        [x-cloak] { display: none !important; }
        .form-grid-4 { display: grid; grid-template-columns: repeat(4, 1fr); gap: 4px 12px; }
        .form-grid-3 { display: grid; grid-template-columns: repeat(3, 1fr); gap: 4px 12px; }
        @media (max-width: 1400px) { .form-grid-4 { grid-template-columns: repeat(3, 1fr); } }
        @media (max-width: 1100px) { .form-grid-4 { grid-template-columns: repeat(2, 1fr); } }
        @media (max-width: 768px) { .form-grid-4, .form-grid-3 { grid-template-columns: 1fr; } }
        .table-custom tbody input, .table-custom tbody select { height: 20px; font-size: 9px; padding: 0 3px; border: 1px solid #cbd5e1; border-radius: 2px; background: #fff; box-sizing: border-box; }
        .charges-table-container input[type="checkbox"] { width: 16px !important; height: 16px !important; padding: 0 !important; margin: 0 auto !important; accent-color: #3b82f6; background: #fff !important; border: 1px solid #cbd5e1 !important; border-radius: 2px !important; -webkit-appearance: checkbox !important; appearance: auto !important; }
        .table-custom tbody input:focus, .table-custom tbody select:focus { border-color: #3b82f6; outline: none; }
        .btn-tool-icon { background: #fff; border: 1px solid #cbd5e1; width: 22px; height: 22px; display: inline-flex; align-items: center; justify-content: center; font-size: 10px; cursor: pointer; color: #475569; border-radius: 2px; transition: all 0.2s; }
        .btn-tool-icon:hover { background: #f1f5f9; border-color: #94a3b8; }
        .btn-tool-icon.green { background: #22c55e; color: #fff; border-color: #16a34a; }
        .action-bar { text-align: center; padding: 15px 0; margin-top: 15px; display: flex; gap: 6px; justify-content: center; flex-wrap: wrap; }
        .input-number { text-align: right; }
    </style>
    @endpush

    <div class="page-content" x-data="warehouseReceiptCreateApp()">
        {{-- TOP TABS --}}
        <div class="nav-tabs-custom">
            <a href="{{ route('warehouse.receipts.create') }}" class="tab-item {{ request()->routeIs('warehouse.receipts.create') ? 'active' : '' }}">
                <i class="fa fa-plus-circle"></i> New Receipt
            </a>
            <a href="{{ route('warehouse.receipts.index') }}" class="tab-item {{ request()->routeIs('warehouse.receipts.index') ? 'active' : '' }}">
                <i class="fa fa-file-text-o"></i> Receipt List
            </a>
            <a href="{{ route('receiving.create') }}" class="tab-item {{ request()->routeIs('receiving.create') ? 'active' : '' }}">
                <i class="fa fa-plus-circle"></i> New Receiving
            </a>
            <a href="{{ route('receiving.list') }}" class="tab-item {{ request()->routeIs('receiving.list') || request()->routeIs('receiving.index') ? 'active' : '' }}">
                <i class="fa fa-list"></i> Receiving List
            </a>
            <a href="{{ route('shipping.create') }}" class="tab-item {{ request()->routeIs('shipping.create') ? 'active' : '' }}">
                <i class="fa fa-plus-circle"></i> New Shipping
            </a>
            <a href="{{ route('shipping.list') }}" class="tab-item {{ request()->routeIs('shipping.list') || request()->routeIs('shipping.index') ? 'active' : '' }}">
                <i class="fa fa-truck"></i> Shipping List
            </a>
        </div>
        <form id="receiptForm" action="{{ isset($receipt) ? route('warehouse.receipts.update', $receipt->id) : route('warehouse.receipts.store') }}" method="POST">
            @csrf
            @if(isset($receipt)) @method('PUT') @endif
            <input type="hidden" name="save_action" x-model="saveAction">
            <input type="hidden" name="auto_gen" :value="autoGen ? '1' : '0'">
            <input type="hidden" name="items_json" :value="JSON.stringify(items)">
            <input type="hidden" name="charges_json" :value="JSON.stringify(charges)">
            <input type="hidden" name="memos_json" :value="JSON.stringify(memos)">

            @if(session('success'))
                <div style="background:#e8f5e9;border:1px solid #66bb6a;color:#2e7d32;padding:10px 15px;border-radius:4px;margin-bottom:15px;display:flex;align-items:center;gap:8px;">
                    <i class="fa fa-check-circle"></i> {{ session('success') }}
                </div>
            @endif
            @if($errors->any())
                <div style="background:#fef2f2;border:1px solid #fecaca;color:#dc2626;padding:10px 15px;border-radius:4px;margin-bottom:15px;font-size:11px;">
                    <strong>Validation Error</strong>
                    <ul style="margin:5px 0 0 15px;padding:0;">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif

            <!-- Breadcrumb -->
            <div class="page-bar">
                <ul class="page-breadcrumb">
                    <li><i class="fa fa-home"></i> <a href="/">Home</a> <i class="fa fa-angle-right"></i></li>
                    <li><a href="{{ route('warehouse.receipts.index') }}">Warehouse</a> <i class="fa fa-angle-right"></i></li>
                    <li><a href="{{ route('warehouse.receipts.index') }}">Receipts</a> <i class="fa fa-angle-right"></i></li>
                    <li><span style="color:#333;font-weight:700;">{{ isset($receipt) ? 'Edit: ' . $receipt->receipt_no : 'New Receipt' }}</span></li>
                </ul>
            </div>

            <!-- Header -->
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;flex-wrap:wrap;gap:8px;">
                <h1 class="caption-subject" style="font-size:16px;color:#1e293b;margin:0;">
                    <i class="fa fa-file-text-o"></i> Warehouse Receipt — {{ isset($receipt) ? 'Edit' : 'New Entry' }}
                </h1>
                <div style="display:flex;gap:4px;">
                    <button type="submit" class="btn-freightx" @click="saveAction='save_close'; if(!validateForm()) $event.preventDefault();"><i class="fa fa-save"></i> @if(isset($receipt)) UPDATE @else SAVE @endif</button>
                    <a href="{{ route('warehouse.receipts.index') }}" class="btn-default-gf">BACK TO LIST</a>
                </div>
            </div>

            <!-- Tabs -->
            <ul class="gf-tabs">
                <li :class="activeTab === 'basic' ? 'active' : ''"><a @click="activeTab = 'basic'">Basic</a></li>
                <li :class="activeTab === 'charges' ? 'active' : ''"><a @click="activeTab = 'charges'">Charges</a></li>
                <li style="display: none !important;" :class="activeTab === 'doc' ? 'active' : ''" class="@if(!isset($receipt)) disabled-tab @endif">
                    <a @if(isset($receipt)) @click="activeTab = 'doc'" @endif>
                        Doc Center
                        @if(!isset($receipt)) <span style="font-size:8px;color:#94a3b8;margin-left:3px;">(Save first)</span> @endif
                    </a>
                </li>
            </ul>

            <!-- ═══════════════════════ BASIC TAB ═══════════════════════ -->
            <div x-show="activeTab === 'basic'" class="main-grid">
                <div class="portlet light">
                    <div class="portlet-title">
                        <span class="caption-subject"><i class="fa fa-file-text-o"></i> Receipt Information</span>
                    </div>
                    <div class="portlet-body">
                        <div class="form-grid-4">
                            <!-- Column 1 -->
                            <div>
                                <div class="form-group-gf">
                                    <label class="form-label-gf"><span style="color:red;">*</span> Receipt No.</label>
                                    <div class="form-input-container">
                                        <div style="display:flex;gap:2px;width:100%;">
                                            <div style="padding:2px 4px;border:1px solid #cbd5e1;border-right:none;border-radius:2px 0 0 2px;display:flex;align-items:center;background:#f8fafc;">
                                                <input type="checkbox" x-model="autoGen" style="margin:0;">
                                            </div>
                                            <input type="text" name="receipt_no" class="form-control-gf" x-model="form.receipt_no" :readonly="autoGen" style="border-radius:0 2px 2px 0;">
                                        </div>
                                    </div>
                                </div>
                                <div class="form-group-gf">
                                    <label class="form-label-gf"><span style="color:red;">*</span> Received Date</label>
                                    <div class="form-input-container">
                                        <input type="datetime-local" name="receipt_date" class="form-control-gf" x-model="form.receipt_date" required>
                                    </div>
                                </div>
                                <div class="form-group-gf">
                                    <label class="form-label-gf">Received By</label>
                                    <div class="form-input-container">
                                        <select name="operator_id" class="form-control-gf" x-model="form.operator_id">
                                            <option value="">Select...</option>
                                            @foreach($users as $user)
                                                <option value="{{ $user->id }}" {{ (isset($receipt) && $receipt->operator_id == $user->id) ? 'selected' : '' }}>{{ $user->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="form-group-gf">
                                    <label class="form-label-gf">B/L No.</label>
                                    <div class="form-input-container">
                                        <input type="text" name="tracking_no" class="form-control-gf" x-model="form.tracking_no" placeholder="Truck B/L">
                                    </div>
                                </div>
                            </div>
                            <!-- Column 2 -->
                            <div>
                                <div class="form-group-gf">
                                    <label class="form-label-gf">Location Code</label>
                                    <div class="form-input-container">
                                        <input type="text" name="location_code" class="form-control-gf" x-model="form.location_code" placeholder="e.g. MEO-W1">
                                    </div>
                                </div>
                                <div class="form-group-gf">
                                    <label class="form-label-gf">Loaded Date</label>
                                    <div class="form-input-container">
                                        <input type="text" class="form-control-gf" disabled x-model="loadedDateTime">
                                    </div>
                                </div>
                                <div class="form-group-gf">
                                    <label class="form-label-gf">Maker</label>
                                    <div class="form-input-container">
                                        <input type="text" class="form-control-gf" disabled x-model="makerName">
                                    </div>
                                </div>
                                <div class="form-group-gf">
                                    <label class="form-label-gf">Shipper</label>
                                    <div class="form-input-container">
                                        <x-inline-select name="shipper_id" :options="$shippers" module="trade-partner" x-model="form.shipper_id" class="form-control-gf" />
                                    </div>
                                </div>
                            </div>
                            <!-- Column 3 -->
                            <div>
                                <div class="form-group-gf">
                                    <label class="form-label-gf">Consignee</label>
                                    <div class="form-input-container">
                                        <x-inline-select name="consignee_id" :options="$consignees" module="trade-partner" x-model="form.consignee_id" class="form-control-gf" />
                                    </div>
                                </div>
                                <div class="form-group-gf">
                                    <label class="form-label-gf">Delivered Carrier</label>
                                    <div class="form-input-container">
                                        <input type="text" name="carrier_name" class="form-control-gf" x-model="form.carrier_name">
                                    </div>
                                </div>
                                <div class="form-group-gf">
                                    <label class="form-label-gf">Delivered By</label>
                                    <div class="form-input-container">
                                        <input type="text" name="delivered_by" class="form-control-gf" x-model="form.delivered_by" placeholder="Driver name">
                                    </div>
                                </div>
                                <div class="form-group-gf">
                                    <label class="form-label-gf">Freight Charges</label>
                                    <div class="form-input-container">
                                        <select name="freight_charge_type" class="form-control-gf" x-model="form.freight_charge_type">
                                            <option value="Prepaid">Prepaid</option>
                                            <option value="Collect">Collect</option>
                                            <option value="Third Party">Third Party</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            <!-- Column 4 -->
                            <div>
                                <div class="form-group-gf">
                                    <label class="form-label-gf">Freight Amount</label>
                                    <div class="form-input-container">
                                        <input type="number" step="0.01" name="freight_amount" class="form-control-gf input-number" x-model="form.freight_amount">
                                    </div>
                                </div>
                                <div class="form-group-gf">
                                    <label class="form-label-gf">Check No.</label>
                                    <div class="form-input-container">
                                        <input type="text" name="check_no" class="form-control-gf" x-model="form.check_no">
                                    </div>
                                </div>
                                <div class="form-group-gf">
                                    <label class="form-label-gf">Cargo Type</label>
                                    <div class="form-input-container">
                                        <div style="display:flex;gap:8px;">
                                            <label style="font-size:10px;font-weight:600;display:flex;align-items:center;gap:3px;"><input type="radio" value="OTH" x-model="form.cargo_type"> Others</label>
                                            <label style="font-size:10px;font-weight:600;display:flex;align-items:center;gap:3px;"><input type="radio" value="MOB" x-model="form.cargo_type"> Auto</label>
                                        </div>
                                    </div>
                                </div>
                                <div class="form-group-gf">
                                    <label class="form-label-gf"><span style="color:red;">*</span> Office</label>
                                    <div class="form-input-container">
                                        <select name="office_id" class="form-control-gf" x-model="form.office_id">
                                            <option value="">Select...</option>
                                            @foreach($offices as $office)
                                                <option value="{{ $office->id }}" {{ (isset($receipt) && $receipt->office_id == $office->id) ? 'selected' : '' }}>{{ $office->code }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="form-grid-4" style="margin-top:4px;">
                            <div class="form-group-gf">
                                <label class="form-label-gf">Customer</label>
                                <div class="form-input-container">
                                    <x-inline-select name="customer_id" :options="$customers" module="trade-partner" x-model="form.customer_id" class="form-control-gf" />
                                </div>
                            </div>
                            <div class="form-group-gf">
                                <label class="form-label-gf">Warehouse</label>
                                <div class="form-input-container">
                                    <x-inline-select name="warehouse_id" :options="$warehouses" module="trade-partner" x-model="form.warehouse_id" class="form-control-gf" />
                                </div>
                            </div>
                            <div class="form-group-gf" style="display:flex;align-items:center;gap:10px;">
                                <label style="font-size:10px;font-weight:700;display:flex;align-items:center;gap:3px;cursor:pointer;">
                                    <input type="hidden" name="is_hazardous" value="0">
                                    <input type="checkbox" name="is_hazardous" value="1" x-model="form.is_hazardous"> HAZMAT
                                </label>
                                <label style="font-size:10px;font-weight:700;display:flex;align-items:center;gap:3px;cursor:pointer;">
                                    <input type="hidden" name="is_heat_treated" value="0">
                                    <input type="checkbox" name="is_heat_treated" value="1" x-model="form.is_heat_treated"> HEAT TREATED
                                </label>
                            </div>
                        </div>

                        <div class="form-grid-3" style="margin-top:4px;">
                            <div class="form-group-gf" style="align-items:flex-start;">
                                <label class="form-label-gf" style="margin-top:3px;">Commodity</label>
                                <div class="form-input-container">
                                    <textarea name="commodity" class="form-control-gf" style="height:40px;resize:vertical;padding:3px 4px;" x-model="form.commodity" placeholder="Describe the commodity..."></textarea>
                                </div>
                            </div>
                            <div class="form-group-gf" style="align-items:flex-start;">
                                <label class="form-label-gf" style="margin-top:3px;">P.O. No.</label>
                                <div class="form-input-container">
                                    <textarea name="po_no" class="form-control-gf" style="height:40px;resize:vertical;padding:3px 4px;" x-model="form.po_no" placeholder="Purchase order numbers..."></textarea>
                                </div>
                            </div>
                            <div class="form-group-gf" style="align-items:flex-start;">
                                <label class="form-label-gf" style="margin-top:3px;">Internal Remark</label>
                                <div class="form-input-container">
                                    <textarea name="internal_remark" class="form-control-gf" style="height:40px;resize:vertical;padding:3px 4px;" x-model="form.internal_remark"></textarea>
                                </div>
                            </div>
                        </div>

                        <!-- Items Table -->
                        <hr style="border:0;border-top:1px solid #e2e8f0;margin:8px 0;">
                        <div style="display:flex;gap:4px;margin-bottom:6px;align-items:center;flex-wrap:wrap;">
                            <button type="button" class="btn-tool-icon green" @click="addItem()" title="Add item"><i class="fa fa-plus"></i></button>
                            <button type="button" class="btn-tool-icon" @click="copySelectedItems()" :disabled="selectedItems.length === 0" title="Copy selected"><i class="fa fa-copy"></i></button>
                            <button type="button" class="btn-tool-icon" @click="deleteSelectedItems()" :disabled="selectedItems.length === 0" title="Delete selected" style="color:#ef4444;"><i class="fa fa-trash"></i></button>
                            <span style="font-size:9px;color:#64748b;margin-left:auto;">Items: <strong x-text="items.length"></strong></span>
                        </div>
                        <div class="table-responsive">
                            <table class="table-custom">
                                <thead>
                                    <tr>
                                        <th style="width:24px;text-align:center;"><input type="checkbox" @change="toggleAllItems($event.target.checked)"></th>
                                        <th style="width:18px;text-align:center;">#</th>
                                        <th style="width:65px;">Date</th>
                                        <th style="width:40px;">Length</th>
                                        <th style="width:40px;">Width</th>
                                        <th style="width:40px;">Height</th>
                                        <th style="width:50px;">Dimension</th>
                                        <th style="width:65px;">PKG</th>
                                        <th style="width:45px;">Unit</th>
                                        <th>SKU/P.O.</th>
                                        <th style="width:35px;">Pallet</th>
                                        <th style="width:40px;text-align:right;">PCS</th>
                                        <th style="width:45px;text-align:right;">KG</th>
                                        <th style="width:45px;text-align:right;">LBS</th>
                                        <th style="width:50px;text-align:right;">CBM</th>
                                        <th style="width:45px;text-align:right;">CFT</th>
                                        <th style="width:45px;text-align:right;">Act KG</th>
                                        <th style="width:45px;text-align:right;">Act LBS</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <template x-for="(item, idx) in items" :key="idx">
                                    <tr>
                                        <td style="text-align:center;"><input type="checkbox" :value="idx" x-model="selectedItems"></td>
                                        <td style="text-align:center;font-weight:600;color:#94a3b8;" x-text="idx + 1"></td>
                                        <td><input type="date" class="form-control-gf" style="height:18px;width:80px;" x-model="item.item_date"></td>
                                        <td><input type="number" step="0.01" class="form-control-gf" style="height:18px;" x-model="item.length" @input="calcVolume(item)"></td>
                                        <td><input type="number" step="0.01" class="form-control-gf" style="height:18px;" x-model="item.width" @input="calcVolume(item)"></td>
                                        <td><input type="number" step="0.01" class="form-control-gf" style="height:18px;" x-model="item.height" @input="calcVolume(item)"></td>
                                        <td style="text-align:center;font-size:9px;" x-text="item.dimension || '-'"></td>
                                        <td><input type="number" step="1" class="form-control-gf input-number" style="height:18px;width:60px;" x-model="item.pkg_qty"></td>
                                        <td>
                                            <select class="form-control-gf" style="height:18px;font-size:9px;" x-model="item.unit">
                                                <option value="">Sel</option>
                                                @foreach($packageUnits as $unit)
                                                    <option value="{{ $unit->name }}">{{ $unit->name }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td><input type="text" class="form-control-gf" style="height:18px;" x-model="item.sku_po" placeholder="SKU"></td>
                                        <td><input type="number" step="1" class="form-control-gf input-number" style="height:18px;" x-model="item.pallet_qty"></td>
                                        <td style="text-align:right;font-weight:600;" x-text="item.pkg_qty || 0"></td>
                                        <td style="text-align:right;" x-text="(item.weight_kg || 0).toFixed(2)"></td>
                                        <td style="text-align:right;" x-text="(item.weight_lbs || 0).toFixed(2)"></td>
                                        <td style="text-align:right;" x-text="(item.volume_cbm || 0).toFixed(3)"></td>
                                        <td style="text-align:right;" x-text="(item.volume_cft || 0).toFixed(3)"></td>
                                        <td style="text-align:right;" x-text="(item.act_weight_kg || 0).toFixed(2)"></td>
                                        <td style="text-align:right;" x-text="(item.act_weight_lbs || 0).toFixed(2)"></td>
                                    </tr>
                                    </template>
                                    <tr class="total-row" style="background:#f8fafc;font-weight:700;" x-show="items.length > 0">
                                        <td colspan="7" style="text-align:right;color:#3b82f6;padding-right:10px;">Total</td>
                                        <td style="text-align:center;" x-text="totals.pkg"></td>
                                        <td></td>
                                        <td></td>
                                        <td style="text-align:center;" x-text="totals.pallet"></td>
                                        <td style="text-align:center;" x-text="totals.pcs"></td>
                                        <td style="text-align:right;" x-text="totals.weight_kg.toFixed(2)"></td>
                                        <td style="text-align:right;" x-text="totals.weight_lbs.toFixed(2)"></td>
                                        <td style="text-align:right;" x-text="totals.volume_cbm.toFixed(3)"></td>
                                        <td style="text-align:right;" x-text="totals.volume_cft.toFixed(3)"></td>
                                        <td style="text-align:right;" x-text="totals.act_weight_kg.toFixed(2)"></td>
                                        <td style="text-align:right;" x-text="totals.act_weight_lbs.toFixed(2)"></td>
                                    </tr>
                                    <template x-if="items.length === 0">
                                    <tr>
                                        <td colspan="18" style="text-align:center;padding:20px;color:#94a3b8;">
                                            <i class="fa fa-cube" style="font-size:18px;display:block;margin-bottom:4px;"></i>
                                            No items added. Click <strong style="color:#3b82f6;cursor:pointer;" @click="addItem()">+</strong> to add.
                                        </td>
                                    </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>

                        <!-- Memo Section -->
                        <hr style="border:0;border-top:1px solid #e2e8f0;margin:8px 0;">
                        <div style="display:flex;gap:4px;margin-bottom:6px;align-items:center;">
                            <button type="button" class="btn-tool-icon green" @click="openMemoModal()" title="Add memo"><i class="fa fa-plus"></i></button>
                            <span style="font-size:9px;color:#64748b;">Memos: <strong x-text="memos.length"></strong></span>
                        </div>
                        <div class="table-responsive">
                            <table class="table-custom">
                                <thead>
                                    <tr>
                                        <th style="width:24px;"></th>
                                        <th style="text-align:left;">Subject</th>
                                        <th style="width:90px;">Last Modified</th>
                                        <th style="width:80px;text-align:center;">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <template x-if="memos.length === 0">
                                    <tr><td colspan="4" style="text-align:center;padding:15px;color:#94a3b8;">No memos yet.</td></tr>
                                    </template>
                                    <template x-for="(memo, idx) in memos" :key="idx">
                                    <tr @click="selectedMemo = idx" :style="selectedMemo === idx ? 'background:#eff6ff;' : ''" style="cursor:pointer;">
                                        <td style="text-align:center;"><i class="fa fa-bell" style="color:#22c55e;font-size:9px;"></i></td>
                                        <td x-text="memo.subject"></td>
                                        <td x-text="memo.updated_at || memo.created_at || '-'"></td>
                                        <td style="text-align:center;">
                                            <button type="button" @click.stop="editMemo(idx)" class="btn-tool-icon" style="width:16px;height:16px;font-size:8px;"><i class="fa fa-pencil"></i></button>
                                            <button type="button" @click.stop="deleteMemo(idx)" class="btn-tool-icon" style="width:16px;height:16px;font-size:8px;color:#ef4444;"><i class="fa fa-trash"></i></button>
                                        </td>
                                    </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ═══════════════════════ CHARGES TAB ═══════════════════════ -->
            <div x-show="activeTab === 'charges'" class="main-grid" x-cloak>
                <div class="portlet light">
                    <div class="portlet-body">
                        @include('partials.charges-invoice-modal')
                        @include('partials.charges-keyboard')

                        <script>
                            if (!window.tradePartnersList) {
                                window.tradePartnersList = {!! json_encode(collect($shippers ?? [])->map(function($tp) { return ['id' => $tp->id, 'name' => $tp->name, 'label' => $tp->name . ' (' . ($tp->type ?? 'Partner') . ')']; })->toArray()) !!};
                            }
                        </script>

                        <div style="display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 15px; padding: 6px 8px; background: #fff; border: 1px solid #e7ecf1; border-radius: 4px; align-items: center;">
                            <template x-for="(filter, idx) in getChargeFilters()">
                                <span style="background: #f1f3f6; padding: 2px 10px; border-radius: 3px; font-size: 11px; font-weight: 500; cursor: pointer;" :class="activeChargeFilter === filter.value ? 'bg-green' : ''" @click="activeChargeFilter = filter.value" x-text="filter.name"></span>
                            </template>
                            <div style="margin-left: auto; display: flex; align-items: center; gap: 8px;">
                                <span style="font-size: 11px; color: #666;">A/R :</span>
                                <span style="font-size: 11px; font-weight: 600; color: #16a34a;" x-text="calculateArCharges().toFixed(2)">0.00</span>
                                <span style="font-size: 11px; color: #666;">A/P :</span>
                                <span style="font-size: 11px; font-weight: 600; color: #dc2626;" x-text="calculateApCharges().toFixed(2)">0.00</span>
                                <span style="font-size: 11px; color: #666;">Total :</span>
                                <span style="font-size: 11px; font-weight: 700;" x-text="calculateTotalCharges().toFixed(2)">0.00</span>
                            </div>
                        </div>

                        <div class="table-responsive charges-table-container" data-cg-grid style="margin-bottom: 15px; min-height: 250px; overflow-x: auto;">
                            <table class="table-custom" style="font-size: 10px; width: 100%; border-collapse: collapse;">
                                <thead>
                                    <tr style="background: #f1f3f6;">
                                        <th style="padding: 4px 3px; width: 42px; text-align: center;">
                                            <div style="display: flex; align-items: center; justify-content: center; gap: 4px;">
                                                <button type="button" @click="addNewCharge()" class="btn-tool-icon-blue" style="border:none; padding: 2px 4px; border-radius: 2px; cursor: pointer; display: inline-block;" title="Add Row">
                                                    <i class="fa fa-plus"></i>
                                                </button>
                                                <input type="checkbox" @change="toggleAllCharges($event)" style="width: 16px !important; height: 16px !important; cursor: pointer; accent-color: #3b82f6; padding: 0 !important; margin: 0;" title="Select All">
                                            </div>
                                        </th>
                                        <th style="padding: 4px 3px;">Party Type</th>
                                        <th style="padding: 4px 3px;">Party Name</th>
                                        <th style="padding: 4px 3px;">SAL</th>
                                        <th style="padding: 4px 3px;">P/R</th>
                                        <th style="padding: 4px 3px;">PP/C</th>
                                        <th style="padding: 4px 3px;">Chrg</th>
                                        <th style="padding: 4px 3px;">Curr.</th>
                                        <th style="padding: 4px 3px;">Rate</th>
                                        <th style="padding: 4px 3px;">Qty</th>
                                        <th style="padding: 4px 3px;">Q.Type</th>
                                        <th style="padding: 4px 3px;">F.Amnt</th>
                                        <th style="padding: 4px 3px;">ROE</th>
                                        <th style="padding: 4px 3px;">VAT</th>
                                        <th style="padding: 4px 3px;">L.Amnt</th>
                                        <th style="padding: 4px 3px;">Inv/Dr/Cr/No</th>
                                        <th style="padding: 4px 3px;">Remark</th>
                                        <th style="padding: 4px 3px; width: 22px; text-align: center;"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <template x-for="(charge, idx) in charges" :key="idx">
                                        <tr x-show="shouldShowChargeRow(charge)" :data-cg-row="idx" :class="{ 'bg-blue-50': !!selectedCharges[idx] }">
                                            <td style="padding: 3px 2px; text-align: center;">
                                                <label style="display: inline-flex; align-items: center; justify-content: center; width: 18px; height: 18px; border: 2px solid #94a3b8; border-radius: 3px; background: #fff; cursor: pointer; margin: 0 auto; position: relative;">
                                                    <input type="checkbox" x-model="selectedCharges[idx]" style="position: absolute; opacity: 0; width: 0; height: 0; margin: 0; padding: 0;">
                                                    <span x-show="selectedCharges[idx]" style="color: #2563eb; font-size: 14px; font-weight: 900; line-height: 1; pointer-events: none;">&#10003;</span>
                                                </label>
                                                <input type="hidden" :name="'charges[' + idx + '][id]'" :value="charge.id">
                                            </td>
                                            <td style="padding: 3px 2px;">
                                                <select class="form-control-gf" style="width: 62px; font-size: 10px; padding: 2px 2px; height: 24px;" data-cg-col="0" x-model="charge.party" :name="'charges[' + idx + '][party]'">
                                                    <option value="Freight">Freight</option>
                                                    <option value="THC">THC</option>
                                                    <option value="Handling">Handling</option>
                                                    <option value="Documentation">Documentation</option>
                                                    <option value="Customs">Customs</option>
                                                </select>
                                            </td>
                                            <td style="padding: 3px 2px;">
                                                <div x-data="{ open: false, activeIndex: -1, search: charge.party_name || '', get filteredAgents() { let list = window.tradePartnersList || []; let q = (this.search || '').toLowerCase(); if (q === '') return list; return list.filter(tp => (tp.label || '').toLowerCase().includes(q)); } }" @click.away="open = false" style="position: relative;">
                                                    <div style="position: relative;">
                                                        <input type="text" class="form-control-gf" style="width: 90px; font-size: 10px; padding: 2px 14px 2px 3px; height: 24px;" x-model="search" data-cg-col="1" data-cg-combo="1" @input="charge.party_name = search; open = true; activeIndex = -1" @keydown.down.prevent="open = true; activeIndex = Math.min(activeIndex + 1, filteredAgents.length - 1)" @keydown.up.prevent="activeIndex = Math.max(activeIndex - 1, 0)" @keydown.enter="if (open && activeIndex >= 0 && filteredAgents[activeIndex]) { charge.party_name = filteredAgents[activeIndex].name; charge.party_name_id = filteredAgents[activeIndex].id; search = filteredAgents[activeIndex].name; activeIndex = -1; } open = false;" @keydown.escape="open = false; activeIndex = -1" @focus="open = true" @click="open = true" :name="'charges[' + idx + '][party_name]'" placeholder="Search Party..." autocomplete="off">
                                                        <input type="hidden" :name="'charges[' + idx + '][party_name_id]'" x-model="charge.party_name_id">
                                                        <i class="fa fa-caret-down" style="position: absolute; right: 3px; top: 50%; transform: translateY(-50%); color: #888; cursor: pointer; font-size: 9px;" @click="open = !open"></i>
                                                    </div>
                                                    <div x-show="open" style="display: none; position: absolute; z-index: 9999; background: white; border: 1px solid #ccc; max-height: 150px; overflow-y: auto; width: 180px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); border-radius: 2px;">
                                                        <template x-for="(tp, tpIdx) in filteredAgents" :key="tp.name">
                                                            <div style="padding: 6px 10px; font-size: 10px; cursor: pointer; border-bottom: 1px solid #eee;" :class="activeIndex === tpIdx ? 'bg-blue-50' : ''" @click="charge.party_name = tp.name; charge.party_name_id = tp.id; search = tp.name; open = false; activeIndex = -1" @mouseover="activeIndex = tpIdx" @mouseout="activeIndex = -1" x-text="tp.label"></div>
                                                        </template>
                                                        <div x-show="filteredAgents.length === 0" style="padding: 6px 10px; font-size: 10px; color: #999;">No match found</div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td style="padding: 3px 2px;"><select class="form-control-gf" style="width: 42px; font-size: 10px; padding: 2px 1px; height: 24px;" data-cg-col="2" x-model="charge.sal" :name="'charges[' + idx + '][sal]'"><option value="Sea">Sea</option><option value="Air">Air</option><option value="Land">Land</option></select></td>
                                            <td style="padding: 3px 2px;"><select class="form-control-gf" style="width: 44px; font-size: 10px; padding: 2px 1px; height: 24px;" data-cg-col="3" x-model="charge.pr" :name="'charges[' + idx + '][pr]'"><option value="Rec">Rec</option><option value="Pay">Pay</option></select></td>
                                            <td style="padding: 3px 2px;"><select class="form-control-gf" style="width: 46px; font-size: 10px; padding: 2px 1px; height: 24px;" data-cg-col="4" x-model="charge.ppc" :name="'charges[' + idx + '][ppc]'"><option value="Colle">Colle</option><option value="Proj">Proj</option><option value="Prepaid">Prepaid</option></select></td>
                                            <td style="padding: 3px 2px;"><input type="text" class="form-control-gf" style="width: 40px; font-size: 10px; padding: 2px 2px; height: 24px;" data-cg-col="5" x-model="charge.chrg_code" :name="'charges[' + idx + '][chrg_code]'" placeholder="Code"></td>
                                            <td style="padding: 3px 2px;"><select class="form-control-gf" style="width: 46px; font-size: 10px; padding: 2px 1px; height: 24px;" data-cg-col="6" x-model="charge.currency" :name="'charges[' + idx + '][currency]'"><option value="">Select...</option>@foreach($currencies as $currency)<option value="{{ $currency->code }}">{{ $currency->code }}</option>@endforeach</select></td>
                                            <td style="padding: 3px 2px;"><input type="number" class="form-control-gf" style="width: 44px; text-align: right; font-size: 10px; padding: 2px 2px; height: 24px;" data-cg-col="7" x-model="charge.rate" :name="'charges[' + idx + '][rate]'" @input="updateChargeAmount(idx)"></td>
                                            <td style="padding: 3px 2px;"><input type="number" class="form-control-gf" style="width: 34px; text-align: right; font-size: 10px; padding: 2px 2px; height: 24px;" data-cg-col="8" x-model="charge.qty" :name="'charges[' + idx + '][qty]'" @input="updateChargeAmount(idx)"></td>
                                            <td style="padding: 3px 2px;"><select class="form-control-gf" style="width: 48px; font-size: 10px; padding: 2px 1px; height: 24px;" data-cg-col="9" x-model="charge.qty_type" :name="'charges[' + idx + '][qty_type]'"><option value="">Select...</option>@foreach($packageUnits as $unit)<option value="{{ $unit->code }}">{{ $unit->code }}</option>@endforeach</select></td>
                                            <td style="padding: 3px 2px;"><span x-text="((parseFloat(charge.rate) || 0) * (parseFloat(charge.qty) || 0)).toFixed(2)" style="display: inline-block; min-width: 42px; text-align: right; font-size: 10px;">0.00</span></td>
                                            <td style="padding: 3px 2px;"><input type="number" step="any" class="form-control-gf" style="width: 62px; min-width: 62px; text-align: right; font-size: 10px; padding: 2px 3px; height: 24px;" data-cg-col="10" x-model="charge.roe" :name="'charges[' + idx + '][roe]'" @input="updateLocalAmount(idx)"></td>
                                            <td style="padding: 3px 2px;"><input type="number" class="form-control-gf" style="width: 32px; text-align: right; font-size: 10px; padding: 2px 2px; height: 24px;" data-cg-col="11" x-model="charge.vat" :name="'charges[' + idx + '][vat]'" @input="updateLocalAmount(idx)"></td>
                                            <td style="padding: 3px 2px;"><span x-text="calculateLocalAmount(charge).toFixed(2)" style="display: inline-block; min-width: 42px; text-align: right; font-size: 10px;">0.00</span></td>
                                            <td style="padding: 3px 2px;">
                                                <template x-if="charge.inv_no && charge.inv_no.trim() !== '' && charge.inv_no !== '-'"><a :href="'/accounting/invoice?search=' + encodeURIComponent(charge.inv_no)" target="_blank" style="display: inline-block; min-width: 58px; color: #2563eb; font-weight: bold; font-size: 10px; text-decoration: underline; cursor: pointer;" x-text="charge.inv_no"></a></template>
                                                <template x-if="!charge.inv_no || charge.inv_no.trim() === '' || charge.inv_no === '-'"><span style="display: inline-block; min-width: 58px; color: #94a3b8; font-size: 10px;">-</span></template>
                                                <input type="hidden" :name="'charges[' + idx + '][inv_no]'" :value="charge.inv_no">
                                                <input type="hidden" :name="'charges[' + idx + '][financial_date]'" :value="charge.financial_date || ''">
                                                <input type="hidden" :name="'charges[' + idx + '][mbl_no]'" :value="charge.mbl_no">
                                            </td>
                                            <td style="padding: 3px 2px;"><input type="text" class="form-control-gf" style="width: 75px; font-size: 10px; padding: 2px 3px; height: 24px;" data-cg-col="12" x-model="charge.remark" :name="'charges[' + idx + '][remark]'" placeholder="Remark"></td>
                                            <td style="padding: 3px 2px; text-align: center;"><button type="button" @click="removeCharge(idx)" class="btn-tool-icon" style="color: #ef4444; border:none; padding: 2px; background: transparent; cursor: pointer; display: inline-block;" title="Delete Row"><i class="fa fa-trash"></i></button></td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>

                        <div style="display: flex; flex-wrap: wrap; gap: 10px; justify-content: flex-start; align-items: center; padding: 10px 0; border-top: 1px solid #e7ecf1;">
                            <button type="button" class="btn-freightx" style="background: #16a34a; color: white; border: none; padding: 6px 14px; font-weight: 600; border-radius: 3px; font-size: 11px; cursor: pointer;" @click="createInvoice()">Generate Invoice</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ═══════════════════════ DOC CENTER TAB ═══════════════════════ -->
            <div x-show="activeTab === 'doc'" x-cloak>
                <div class="portlet light">
                    <div class="portlet-title">
                        <span class="caption-subject"><i class="fa fa-folder-open"></i> Document Center</span>
                        <div style="display:flex;gap:4px;">
                            <label class="btn-freightx" style="padding:2px 8px;font-size:9px;cursor:pointer;">
                                <i class="fa fa-upload"></i> Upload
                                <input type="file" x-ref="docInput" style="display:none;" @change="uploadDocument($event)">
                            </label>
                        </div>
                    </div>
                    <div class="portlet-body">
                        <div style="display:flex;gap:4px;margin-bottom:8px;align-items:center;flex-wrap:wrap;background:#f8fafc;padding:4px 8px;border:1px solid #e2e8f0;border-radius:3px;">
                            <button type="button" class="btn-tool-icon" @click="deleteSelectedTools()" :disabled="selectedDocIds.length === 0" title="Delete selected"><i class="fa fa-trash" style="color:#ef4444;"></i></button>
                            <span style="font-size:10px;color:#64748b;">Documents: <strong x-text="documents.length"></strong></span>
                        </div>
                        <div class="table-responsive">
                            <table class="table-custom">
                                <thead>
                                    <tr>
                                        <th style="width:24px;text-align:center;"><input type="checkbox" @change="toggleAllTools($event.target.checked)"></th>
                                        <th>File Name</th>
                                        <th style="width:70px;">Size</th>
                                        <th style="width:60px;">Type</th>
                                        <th style="width:80px;">Uploaded</th>
                                        <th style="width:70px;">Uploader</th>
                                        <th style="width:70px;text-align:center;">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <template x-for="(doc, idx) in documents" :key="doc.id || idx">
                                    <tr>
                                        <td style="text-align:center;"><input type="checkbox" :value="idx" x-model="selectedDocIds"></td>
                                        <td><i class="fa fa-file-text-o" style="color:#64748b;margin-right:4px;"></i><span x-text="doc.file_name"></span></td>
                                        <td x-text="doc.file_size ? (doc.file_size / 1024).toFixed(1) + ' KB' : '-'"></td>
                                        <td x-text="doc.file_extension || '-'"></td>
                                        <td x-text="doc.created_at || '-'"></td>
                                        <td x-text="doc.uploader_name || 'N/A'"></td>
                                        <td style="text-align:center;">
                                            <a :href="'/warehouse/receipt/documents/' + doc.id + '/download'" class="btn-tool-icon" style="width:18px;height:18px;font-size:9px;text-decoration:none;" title="Download"><i class="fa fa-download"></i></a>
                                            <button type="button" class="btn-tool-icon" style="width:18px;height:18px;font-size:9px;color:#ef4444;" @click="deleteDocument(doc.id, idx)" title="Delete"><i class="fa fa-trash"></i></button>
                                        </td>
                                    </tr>
                                    </template>
                                    <template x-if="documents.length === 0">
                                    <tr>
                                        <td colspan="7" style="text-align:center;padding:30px;color:#94a3b8;">
                                            <i class="fa fa-folder-open-o" style="font-size:24px;display:block;margin-bottom:6px;"></i>
                                            No documents uploaded. Click <strong style="color:#3b82f6;cursor:pointer;" @click="$refs.docInput.click()">Upload</strong> to add files.
                                        </td>
                                    </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                        <div style="margin-top:10px;padding:15px;border:1px dashed #cbd5e1;border-radius:4px;text-align:center;background:#f8fafc;">
                            <i class="fa fa-cloud-upload" style="font-size:18px;color:#3b82f6;display:block;margin-bottom:4px;"></i>
                            <span style="font-size:10px;color:#64748b;">Drag &amp; drop files here or <strong style="color:#3b82f6;cursor:pointer;" @click="$refs.docInput.click()">browse</strong></span>
                        </div>
                    </div>
                </div>
            </div>

        </form>

        <!-- Memo Modal -->
        <div x-show="memoModalOpen" x-cloak class="modal-overlay" @click.away="memoModalOpen = false">
            <div class="modal-container" @click.stop style="max-width:500px;">
                <div class="modal-header">
                    <span><i class="fa fa-sticky-note-o" style="color:#3b82f6;margin-right:6px;"></i> <span x-text="memoEditIndex === -1 ? 'Add Memo' : 'Edit Memo'"></span></span>
                    <button type="button" @click="memoModalOpen = false" style="background:none;border:none;font-size:20px;cursor:pointer;color:#94a3b8;line-height:1;">&times;</button>
                </div>
                <div class="modal-body">
                    <div style="margin-bottom:12px;">
                        <label style="display:block;font-size:11px;font-weight:700;color:#334155;margin-bottom:4px;">Subject <span style="color:#ef4444;">*</span></label>
                        <input type="text" x-model="memoForm.subject" placeholder="Memo subject..." class="form-control-gf" style="height:32px;font-size:11px;">
                    </div>
                    <div style="margin-bottom:6px;">
                        <label style="display:block;font-size:11px;font-weight:700;color:#334155;margin-bottom:4px;">Content</label>
                        <textarea x-model="memoForm.content" placeholder="Memo details..." class="form-control-gf" style="height:80px;font-size:11px;resize:vertical;padding:4px;"></textarea>
                    </div>
                </div>
                <div class="modal-footer" style="padding:10px 15px;background:#f8fafc;border-top:1px solid #e2e8f0;text-align:right;">
                    <button type="button" class="btn-default-gf" @click="memoModalOpen = false" style="margin-right:6px;">Cancel</button>
                    <button type="button" class="btn-tool green" @click="saveMemo()"><i class="fa fa-save"></i> Save</button>
                </div>
            </div>
        </div>

        <!-- Item Preview Modal -->
        <div x-show="itemPreviewOpen" x-cloak class="modal-overlay" @click.away="itemPreviewOpen = false">
            <div class="modal-container" @click.stop style="max-width:600px;">
                <div class="modal-header">
                    <span><i class="fa fa-cube" style="color:#3b82f6;margin-right:6px;"></i> Cargo Item Summary</span>
                    <button type="button" @click="itemPreviewOpen = false" style="background:none;border:none;font-size:20px;cursor:pointer;color:#94a3b8;line-height:1;">&times;</button>
                </div>
                <div class="modal-body">
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                        <div><strong style="font-size:10px;color:#475569;">Total PKG:</strong> <span style="font-size:12px;font-weight:600;" x-text="totals.pkg"></span></div>
                        <div><strong style="font-size:10px;color:#475569;">Total Pallets:</strong> <span style="font-size:12px;font-weight:600;" x-text="totals.pallet"></span></div>
                        <div><strong style="font-size:10px;color:#475569;">Total PCS:</strong> <span style="font-size:12px;font-weight:600;" x-text="totals.pcs"></span></div>
                        <div><strong style="font-size:10px;color:#475569;">Weight (KG):</strong> <span style="font-size:12px;font-weight:600;" x-text="totals.weight_kg.toFixed(2)"></span></div>
                        <div><strong style="font-size:10px;color:#475569;">Weight (LBS):</strong> <span style="font-size:12px;font-weight:600;" x-text="totals.weight_lbs.toFixed(2)"></span></div>
                        <div><strong style="font-size:10px;color:#475569;">Volume (CBM):</strong> <span style="font-size:12px;font-weight:600;" x-text="totals.volume_cbm.toFixed(3)"></span></div>
                        <div><strong style="font-size:10px;color:#475569;">Volume (CFT):</strong> <span style="font-size:12px;font-weight:600;" x-text="totals.volume_cft.toFixed(3)"></span></div>
                        <div><strong style="font-size:10px;color:#475569;">Act. Weight (KG):</strong> <span style="font-size:12px;font-weight:600;" x-text="totals.act_weight_kg.toFixed(2)"></span></div>
                        <div><strong style="font-size:10px;color:#475569;">Act. Weight (LBS):</strong> <span style="font-size:12px;font-weight:600;" x-text="totals.act_weight_lbs.toFixed(2)"></span></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-default-gf" @click="itemPreviewOpen = false">Close</button>
                </div>
            </div>
        </div>

        <style>
            .modal-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(15, 23, 42, 0.6); display: flex; align-items: center; justify-content: center; z-index: 10000; backdrop-filter: blur(2px); animation: fadeIn 0.15s ease; }
            .modal-container { background: #ffffff; border-radius: 6px; box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1); overflow: hidden; border-top: 3px solid #3b82f6; animation: slideUp 0.15s ease; }
            .modal-header { padding: 10px 15px; background: #ffffff; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; font-size: 13px; font-weight: 700; color: #0f172a; }
            .modal-body { padding: 15px; max-height: 75vh; overflow-y: auto; }
            .modal-footer { padding: 10px 15px; background: #f8fafc; border-top: 1px solid #e2e8f0; text-align: right; }
            @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
            @keyframes slideUp { from { transform: translateY(10px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }

        </style>
    </div>

    @push('scripts')
    <script>
        function warehouseReceiptCreateApp() {
            return {
                activeTab: 'basic',

                form: {
                    receipt_no: '{{ $nextNo ?? old("receipt_no", $receipt->receipt_no ?? "") }}',
                    receipt_date: '{{ old("receipt_date", isset($receipt) && $receipt->receipt_date ? \Carbon\Carbon::parse($receipt->receipt_date)->format("Y-m-d\TH:i") : date("Y-m-d\TH:i")) }}',
                    operator_id: '{{ old("operator_id", $receipt->operator_id ?? "") }}',
                    warehouse_id: '{{ old("warehouse_id", $receipt->warehouse_id ?? "") }}',
                    customer_id: '{{ old("customer_id", $receipt->customer_id ?? "") }}',
                    shipper_id: '{{ old("shipper_id", $receipt->shipper_id ?? "") }}',
                    consignee_id: '{{ old("consignee_id", $receipt->consignee_id ?? "") }}',
                    office_id: '{{ old("office_id", $receipt->office_id ?? "") }}',
                    tracking_no: '{{ old("tracking_no", $receipt->tracking_no ?? "") }}',
                    carrier_name: '{{ old("carrier_name", $receipt->carrier_name ?? "") }}',
                    cargo_type: '{{ old("cargo_type", $receipt->cargo_type ?? "OTH") }}',
                    is_hazardous: {{ old('is_hazardous', $receipt->is_hazardous ?? false) ? 'true' : 'false' }},
                    is_heat_treated: {{ old('is_heat_treated', $receipt->is_heat_treated ?? false) ? 'true' : 'false' }},
                    commodity: '{{ old("commodity", $receipt->commodity ?? "") }}',
                    po_no: '{{ old("po_no", $receipt->po_no ?? "") }}',
                    location_code: '{{ old("location_code", $receipt->location_code ?? "") }}',
                    delivered_by: '{{ old("delivered_by", $receipt->delivered_by ?? "") }}',
                    freight_charge_type: '{{ old("freight_charge_type", $receipt->freight_charge_type ?? "Prepaid") }}',
                    freight_amount: '{{ old("freight_amount", $receipt->freight_amount ?? "0") }}',
                    check_no: '{{ old("check_no", $receipt->check_no ?? "") }}',
                    internal_remark: '{{ old("internal_remark", $receipt->internal_remark ?? "") }}',
                },

                autoGen: true,
                saveAction: 'save_close',
                loadedDateTime: '{{ date("Y-m-d H:i") }}',
                makerName: '{{ auth()->user()->name ?? "System" }}',

                // Items
                items: [],
                selectedItems: [],

                // Documents
                documents: @json($docData ?? []),
                selectedDocIds: [],

                // Charges (kept for JSON serialization)
                charges: [],
                selectedCharges: {},
                activeChargeFilter: 'All',

                // Invoice modal state (kept for charges-invoice-modal partial compatibility)
                showInvoiceModal: false,
                invoiceModalData: {
                    type: 'INV', is_locked: false, fin_date: '', due_date: '', currency: 'USD',
                    internal_ref: '', remarks: '', selected_ids: [], charges_count: 0,
                    party_info: '', manif_amt: 0, loc_amt: 0
                },

                // Memos
                memos: @json($memoData ?? []),
                selectedMemo: null,
                memoModalOpen: false,
                memoEditIndex: -1,
                memoForm: { subject: '', content: '' },

                // Preview
                itemPreviewOpen: false,

                getChargeFilters() {
                    let list = [{ name: 'All', value: 'All' }];
                    if (this.form.receipt_no) {
                        list.push({ name: 'Receipt: ' + this.form.receipt_no, value: this.form.receipt_no });
                    }
                    return list;
                },
                shouldShowChargeRow(charge) {
                    if (this.activeChargeFilter === 'All') return true;
                    let filterVal = (this.activeChargeFilter || '').trim().toLowerCase();
                    let mbl = (charge.mbl_no || '').trim().toLowerCase();
                    return mbl === filterVal;
                },
                calculateLocalAmount(charge) {
                    let rate = parseFloat(charge.rate) || 0;
                    let qty = parseFloat(charge.qty) || 0;
                    let roe = parseFloat(charge.roe) || 1;
                    let vat = parseFloat(charge.vat) || 0;
                    let famt = rate * qty;
                    let lamt = famt * roe;
                    lamt = lamt + (lamt * vat / 100);
                    return lamt;
                },
                calculateArCharges() {
                    let sum = 0;
                    this.charges.forEach(c => { if (c.pr === 'Rec') sum += this.calculateLocalAmount(c); });
                    return sum;
                },
                calculateApCharges() {
                    let sum = 0;
                    this.charges.forEach(c => { if (c.pr === 'Pay') sum += this.calculateLocalAmount(c); });
                    return sum;
                },
                calculateTotalCharges() {
                    let sum = 0;
                    this.charges.forEach(c => { sum += this.calculateLocalAmount(c); });
                    return sum;
                },
                updateChargeAmount(idx) {},
                updateLocalAmount(idx) {},
                addNewCharge() {
                    this.charges.push({
                        id: null, _selected: false, selected: false,
                        party: 'Freight', party_name: '', party_name_id: '',
                        sal: 'Sea', pr: 'Rec', ppc: 'Colle', chrg_code: '',
                        currency: 'USD', rate: 0, qty: 1, qty_type: '', roe: 1.0, vat: 0,
                        inv_no: '', financial_date: new Date().toISOString().split('T')[0],
                        eq_bl_no: '', remark: '', mbl_no: this.form.receipt_no || ''
                    });
                },
                removeCharge(idx) {
                    this.charges.splice(idx, 1);
                    const newSelected = {};
                    Object.keys(this.selectedCharges).forEach(k => {
                        const i = parseInt(k);
                        if (i === idx) return;
                        newSelected[i > idx ? i - 1 : i] = this.selectedCharges[i];
                    });
                    this.selectedCharges = newSelected;
                },
                toggleAllCharges(e) {
                    let checked = e.target.checked;
                    if (checked) {
                        this.charges.forEach((_, i) => { this.selectedCharges[i] = true; });
                    } else {
                        this.selectedCharges = {};
                    }
                    this.charges.forEach((c, i) => { c._selected = checked; });
                },
                openInvoiceModal() {
                    const firstIdx = Object.keys(this.selectedCharges).find(k => this.selectedCharges[k]);
                    const firstCharge = firstIdx !== undefined ? (this.charges[parseInt(firstIdx)] || {}) : {};
                    this.invoiceModalData.currency = (firstCharge.currency || 'USD').toUpperCase();
                    this.showInvoiceModal = true;
                },
                processInvoiceModal() { this.createInvoice(); },
                previewInvoiceModal() { /* no-op for warehouse */ },
                async createInvoice() {
                    const receiptId = '{{ isset($receipt) ? $receipt->id : '' }}';
                    if (!receiptId) {
                        alert('Please save the receipt first.');
                        return;
                    }
                    let selectedIndices = Object.keys(this.selectedCharges).filter(k => this.selectedCharges[k]).map(k => parseInt(k));
                    if (selectedIndices.length === 0) {
                        alert('Please select at least one charge.');
                        return;
                    }
                    // Default document type by local vs overseas billing rule (matches ocean/air auto-type)
                    let firstCharge = this.charges[selectedIndices[0]] || {};
                    let pr = (firstCharge.pr === 'Pay') ? 'Pay' : 'Rec';
                    let curr = (firstCharge.currency || 'USD').toUpperCase();
                    let autoType = 'INV';
                    if (pr === 'Pay') {
                        autoType = 'CN';
                    } else if (curr === 'USD') {
                        autoType = 'DN';
                    } else {
                        autoType = 'INV';
                    }
                    try {
                        const res = await fetch('/warehouse/receipt/' + receiptId + '/charges/create-invoice', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                            body: JSON.stringify({ ids: selectedIndices, type: autoType, currency: (this.invoiceModalData.currency || curr) })
                        });
                        const data = await res.json();
                                                    if (data.success) {
                                alert(data.message || 'Invoice created.');
                                if (data.invoice_no) {
                                    selectedIndices.forEach(i => { this.charges[i].inv_no = data.invoice_no; this.charges[i].doc_type = data.doc_type || autoType; });
                                }
                            } else {
                            alert(data.message || 'Failed to create invoice.');
                        }
                    } catch (e) {
                        alert('Error creating invoice.');
                    }
                },

                get totals() {
                    let t = { pkg: 0, pallet: 0, pcs: 0, weight_kg: 0, weight_lbs: 0, volume_cbm: 0, volume_cft: 0, act_weight_kg: 0, act_weight_lbs: 0 };
                    this.items.forEach(item => {
                        t.pkg += parseFloat(item.pkg_qty) || 0;
                        t.pallet += parseFloat(item.pallet_qty) || 0;
                        t.pcs += parseFloat(item.pkg_qty) || 0;
                        t.weight_kg += parseFloat(item.weight_kg) || 0;
                        t.weight_lbs += parseFloat(item.weight_lbs) || 0;
                        t.volume_cbm += parseFloat(item.volume_cbm) || 0;
                        t.volume_cft += parseFloat(item.volume_cft) || 0;
                        t.act_weight_kg += parseFloat(item.act_weight_kg) || 0;
                        t.act_weight_lbs += parseFloat(item.act_weight_lbs) || 0;
                    });
                    return t;
                },

                init() {
                    @if(isset($receipt) && $receipt->items && $receipt->items->count() > 0)
                        const rawItems = @json($receipt->items);
                        this.items = rawItems.map(i => ({
                            length: i.length_cm || '',
                            width: i.width_cm || '',
                            height: i.height_cm || '',
                            dimension: i.dimension || '',
                            pkg_qty: i.pkg_qty || '',
                            unit: i.unit || '',
                            sku_po: i.sku_po || '',
                            pallet_qty: i.pallet_qty || '',
                            weight_kg: parseFloat(i.weight_kg) || 0,
                            weight_lbs: parseFloat(i.weight_lbs) || 0,
                            volume_cbm: parseFloat(i.volume_cbm) || 0,
                            volume_cft: parseFloat(i.volume_cft) || 0,
                            act_weight_kg: parseFloat(i.act_weight_kg) || 0,
                            act_weight_lbs: parseFloat(i.act_weight_lbs) || 0,
                            item_date: i.item_date || '',
                        }));
                    @endif
                    @if(isset($receipt) && $receipt->charges_data)
                        this.charges = (@json($receipt->charges_data) || []).map(c => Object.assign({}, c, { _selected: false, selected: false }));
                        this.selectedCharges = {};
                        this.charges.forEach((c, i) => { if (c._selected || c.selected) this.selectedCharges[i] = true; });
                    @endif
                    @if(isset($receipt) && $receipt->memos_data)
                        this.memos = @json($receipt->memos_data);
                    @endif
                },

                async generateReceiptNo() {
                    try {
                        const res = await fetch('{{ route("warehouse.receipts.generate-no") }}');
                        const data = await res.json();
                        this.form.receipt_no = data.receipt_no;
                    } catch(e) {
                        this.form.receipt_no = 'WR-' + Date.now().toString().slice(-6);
                    }
                },

                // Items
                addItem() {
                    this.items.push({ length: '', width: '', height: '', dimension: '', pkg_qty: '', unit: '', sku_po: '', pallet_qty: '', weight_kg: 0, weight_lbs: 0, volume_cbm: 0, volume_cft: 0, act_weight_kg: 0, act_weight_lbs: 0, item_date: '' });
                },

                calcVolume(item) {
                    const l = parseFloat(item.length) || 0;
                    const w = parseFloat(item.width) || 0;
                    const h = parseFloat(item.height) || 0;
                    item.dimension = l && w && h ? `${l}x${w}x${h}` : (l && w ? `${l}x${w}` : (l ? `${l}` : ''));
                    if (l && w && h) {
                        item.volume_cbm = (l * w * h) / 1000000;
                        item.volume_cft = item.volume_cbm * 35.315;
                    } else {
                        item.volume_cbm = 0;
                        item.volume_cft = 0;
                    }
                    item.weight_kg = item.volume_cbm * 250;
                    item.weight_lbs = item.weight_kg * 2.20462;
                },

                toggleAllItems(checked) {
                    this.selectedItems = checked ? this.items.map((_, i) => i) : [];
                },

                copySelectedItems() {
                    const toCopy = this.selectedItems.map(i => ({...this.items[i]}));
                    toCopy.forEach(item => this.items.push({...item}));
                    this.selectedItems = [];
                },

                deleteSelectedItems() {
                    if (!this.selectedItems.length) return;
                    if (!confirm('Delete ' + this.selectedItems.length + ' selected item(s)?')) return;
                    this.selectedItems.sort((a,b) => b - a).forEach(i => this.items.splice(i, 1));
                    this.selectedItems = [];
                },

                // Documents
                toggleAllTools(checked) {
                    this.selectedDocIds = checked ? this.documents.map((_, i) => i) : [];
                },

                uploadDocument(e) {
                    const file = e.target.files[0];
                    if (!file) return;
                    @if(isset($receipt))
                    const formData = new FormData();
                    formData.append('file', file);
                    fetch('{{ route("warehouse.receipts.documents.store", $receipt->id) }}', {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                        body: formData
                    })
                    .then(r => r.json())
                    .then(data => {
                        if (data.success) {
                            this.documents.push(data.document);
                            if (window.showToast) showToast('success', 'Document uploaded.');
                        }
                    })
                    .catch(() => {
                        if (window.showToast) showToast('error', 'Upload failed.');
                    });
                    @else
                    if (window.showToast) showToast('info', 'Please save first, then upload documents.');
                    @endif
                    e.target.value = '';
                },

                deleteDocument(id, idx) {
                    if (!id) { this.documents.splice(idx, 1); return; }
                    if (!confirm('Delete this document?')) return;
                    fetch('/warehouse/receipt/documents/' + id, {
                        method: 'DELETE',
                        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' }
                    })
                    .then(r => r.json())
                    .then(data => {
                        if (data.success) { this.documents.splice(idx, 1); if (window.showToast) showToast('success', 'Document deleted.'); }
                    })
                    .catch(() => { if (window.showToast) showToast('error', 'Delete failed.'); });
                },

                deleteSelectedTools() {
                    if (!this.selectedDocIds.length) return;
                    if (!confirm('Delete ' + this.selectedDocIds.length + ' selected document(s)?')) return;
                    const ids = [...this.selectedDocIds].sort((a, b) => b - a);
                    ids.forEach(i => {
                        const doc = this.documents[i];
                        if (doc && doc.id) { fetch('/warehouse/receipt/documents/' + doc.id, { method: 'DELETE', headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } }); }
                        this.documents.splice(i, 1);
                    });
                    this.selectedDocIds = [];
                    if (window.showToast) showToast('success', 'Documents deleted.');
                },

                // Memos
                openMemoModal() {
                    this.memoEditIndex = -1;
                    this.memoForm = { subject: '', content: '' };
                    this.memoModalOpen = true;
                },

                editMemo(idx) {
                    this.memoEditIndex = idx;
                    this.memoForm = { ...this.memos[idx] };
                    this.memoModalOpen = true;
                },

                saveMemo() {
                    if (!this.memoForm.subject.trim()) return;
                    const now = new Date().toISOString().slice(0, 19).replace('T', ' ');
                    if (this.memoEditIndex === -1) {
                        this.memoForm.created_at = now;
                        this.memoForm.updated_at = now;
                        this.memos.push({ ...this.memoForm });
                    } else {
                        this.memoForm.updated_at = now;
                        this.memos[this.memoEditIndex] = { ...this.memoForm };
                    }
                    this.memoModalOpen = false;
                    this.selectedMemo = null;
                },

                deleteMemo(idx) {
                    if (!confirm('Delete this memo?')) return;
                    this.memos.splice(idx, 1);
                },

                // Validation
                validateForm() {
                    let errors = [];
                    if (!this.form.receipt_date) errors.push('Received Date/Time is required');
                    if (errors.length > 0) {
                        alert('Please fix the following errors:\n\n' + errors.join('\n'));
                        return false;
                    }
                    return true;
                },
            }
        }
    </script>
    @endpush
</x-layout>
