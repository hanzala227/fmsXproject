<x-layout>
    @push('styles')
    <x-form-styles />
    @endpush
    <div class="page-content">
        <div class="page-bar">
            <ul class="page-breadcrumb">
                <li><i class="fa fa-home"></i> <a href="/">Home</a> <i class="fa fa-angle-right"></i></li>
                <li><a href="{{ route('warehouse.adjustments.index') }}">Warehouse</a> <i class="fa fa-angle-right"></i></li>
                <li><span style="color:#333;font-weight:700;">Stock Adjustments</span></li>
            </ul>
        </div>
        <h1 class="caption-subject" style="font-size:16px;color:#1e293b;margin:0 0 10px 0;">
            <i class="fa fa-sliders"></i> Stock Adjustments / Holds / Transfers
        </h1>

        @if(session('success'))
            <div style="background:#e8f5e9;border:1px solid #66bb6a;color:#2e7d32;padding:10px 15px;border-radius:4px;margin-bottom:15px;">
                <i class="fa fa-check-circle"></i> {{ session('success') }}
            </div>
        @endif
        @if($errors->any())
            <div style="background:#fef2f2;border:1px solid #fecaca;color:#dc2626;padding:10px 15px;border-radius:4px;margin-bottom:15px;font-size:11px;">
                <strong>Error</strong>
                <ul style="margin:5px 0 0 15px;padding:0;">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <div style="background:#fff;border:1px solid #e2e8f0;border-radius:4px;padding:15px;margin-bottom:15px;">
            <form method="POST" action="{{ route('warehouse.adjustments.store') }}">
                @csrf
                <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:8px 12px;">
                    <div>
                        <label style="font-size:10px;font-weight:700;">Warehouse *</label>
                        <select name="warehouse_id" class="form-control-gf" required>
                            <option value="">Select...</option>
                            @foreach($warehouses as $w)
                                <option value="{{ $w->id }}">{{ $w->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label style="font-size:10px;font-weight:700;">Customer</label>
                        <select name="customer_id" class="form-control-gf">
                            <option value="">None</option>
                            @foreach($customers as $c)
                                <option value="{{ $c->id }}">{{ $c->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label style="font-size:10px;font-weight:700;">SKU *</label>
                        <input type="text" name="sku" class="form-control-gf" required>
                    </div>
                    <div>
                        <label style="font-size:10px;font-weight:700;">Qty *</label>
                        <input type="number" step="0.001" name="qty" class="form-control-gf" required>
                    </div>
                    <div>
                        <label style="font-size:10px;font-weight:700;">Type *</label>
                        <select name="type" class="form-control-gf" required id="adjType">
                            <option value="adjustment_in">Adjustment In</option>
                            <option value="adjustment_out">Adjustment Out</option>
                            <option value="damage">Damage</option>
                            <option value="shortage">Shortage</option>
                            <option value="return">Return</option>
                            <option value="cycle_count">Cycle Count</option>
                            <option value="hold">Hold</option>
                            <option value="release">Release Hold</option>
                            <option value="transfer">Transfer</option>
                        </select>
                    </div>
                    <div>
                        <label style="font-size:10px;font-weight:700;">Direction (cycle count)</label>
                        <select name="direction" class="form-control-gf">
                            <option value="in">In</option>
                            <option value="out">Out</option>
                        </select>
                    </div>
                    <div>
                        <label style="font-size:10px;font-weight:700;">To Warehouse (transfer)</label>
                        <select name="to_warehouse_id" class="form-control-gf">
                            <option value="">None</option>
                            @foreach($warehouses as $w)
                                <option value="{{ $w->id }}">{{ $w->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label style="font-size:10px;font-weight:700;">Remark</label>
                        <input type="text" name="remark" class="form-control-gf">
                    </div>
                </div>
                <div style="margin-top:10px;">
                    <button type="submit" class="btn-freightx"><i class="fa fa-save"></i> APPLY</button>
                </div>
            </form>
        </div>

        <div style="background:#fff;border:1px solid #e2e8f0;border-radius:4px;padding:15px;">
            <h3 style="font-size:12px;margin:0 0 8px 0;">Recent Stock Movements</h3>
            <div style="overflow:auto;">
                <table class="table-custom" style="width:100%;">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Warehouse</th>
                            <th>Customer</th>
                            <th>SKU</th>
                            <th>Type</th>
                            <th>In</th>
                            <th>Out</th>
                            <th>Balance</th>
                            <th>Remark</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($movements as $m)
                            <tr>
                                <td>{{ $m->created_at?->format('Y-m-d H:i') }}</td>
                                <td>{{ $m->warehouse->name ?? '-' }}</td>
                                <td>{{ $m->customer->name ?? '-' }}</td>
                                <td>{{ $m->sku }}</td>
                                <td>{{ $m->movement_type }}</td>
                                <td style="text-align:right;">{{ $m->qty_in }}</td>
                                <td style="text-align:right;">{{ $m->qty_out }}</td>
                                <td style="text-align:right;">{{ $m->balance_after }}</td>
                                <td>{{ $m->remark }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="9" style="text-align:center;padding:20px;color:#94a3b8;">No movements yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div style="margin-top:10px;">{{ $movements->links() }}</div>
        </div>
    </div>
</x-layout>