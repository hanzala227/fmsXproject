<x-layout>
    @push('styles')
    <x-form-styles />
    <style>
        .nav-tabs-custom { margin-bottom: 8px; border-bottom: 2px solid #e2e8f0; display: flex; gap: 4px; background: #fff; padding: 4px 8px 0 8px; border-radius: 2px 2px 0 0; }
        .nav-tabs-custom .tab-item { padding: 6px 14px; font-size: 11px; font-weight: 600; color: #64748b; border-bottom: 2px solid transparent; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; }
        .nav-tabs-custom .tab-item:hover { color: #2563eb; background: #f8fafc; }
        .nav-tabs-custom .tab-item.active { color: #2563eb; font-weight: 700; border-bottom-color: #2563eb; background: #eff6ff; }
        .table-custom { width: 100%; border-collapse: collapse; font-size: 10px; }
        .table-custom th, .table-custom td { border: 1px solid #e2e8f0; padding: 4px 6px; }
        .table-custom th { background: #f1f3f6; font-weight: 700; }
    </style>
    @endpush

    <div class="page-content">
        <div class="nav-tabs-custom">
            <a href="{{ route('warehouse.receipts.create') }}" class="tab-item"><i class="fa fa-plus-circle"></i> New Receipt</a>
            <a href="{{ route('warehouse.receipts.index') }}" class="tab-item"><i class="fa fa-file-text-o"></i> Receipt List</a>
            <a href="{{ route('receiving.list') }}" class="tab-item"><i class="fa fa-list"></i> Receiving List</a>
            <a href="{{ route('shipping.list') }}" class="tab-item"><i class="fa fa-truck"></i> Shipping List</a>
            <a href="{{ route('warehouse.adjustments.index') }}" class="tab-item"><i class="fa fa-sliders"></i> Stock Adjustments</a>
            <a href="{{ route('warehouse.ledger.index') }}" class="tab-item active"><i class="fa fa-book"></i> Stock Ledger</a>
        </div>

        <div class="page-bar">
            <ul class="page-breadcrumb">
                <li><i class="fa fa-home"></i> <a href="/">Home</a> <i class="fa fa-angle-right"></i></li>
                <li><a href="{{ route('warehouse.ledger.index') }}">Warehouse</a> <i class="fa fa-angle-right"></i></li>
                <li><span style="color:#333;font-weight:700;">Stock Ledger</span></li>
            </ul>
        </div>

        <h1 class="caption-subject" style="font-size:16px;color:#1e293b;margin:10px 0;">
            <i class="fa fa-book"></i> Stock Movement Ledger
        </h1>

        <!-- Filters -->
        <form method="GET" action="{{ route('warehouse.ledger.index') }}" style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:12px;padding:8px;background:#fff;border:1px solid #e2e8f0;border-radius:4px;align-items:center;">
            <select name="warehouse_id" class="form-control-gf" style="height:26px;font-size:11px;">
                <option value="">All Warehouses</option>
                @foreach($warehouses as $w)
                    <option value="{{ $w->id }}" {{ request('warehouse_id') == $w->id ? 'selected' : '' }}>{{ $w->name }}</option>
                @endforeach
            </select>
            <select name="customer_id" class="form-control-gf" style="height:26px;font-size:11px;">
                <option value="">All Customers</option>
                @foreach($customers as $c)
                    <option value="{{ $c->id }}" {{ request('customer_id') == $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                @endforeach
            </select>
            <input type="text" name="sku" value="{{ request('sku') }}" placeholder="SKU" class="form-control-gf" style="height:26px;font-size:11px;width:140px;">
            <select name="movement_type" class="form-control-gf" style="height:26px;font-size:11px;">
                <option value="">All Types</option>
                @foreach(['receiving','receiving_reversal','shipping','shipping_reversal','adjustment_in','adjustment_out','hold','release','transfer_out','transfer_in','damage','shortage','cycle_count'] as $mt)
                    <option value="{{ $mt }}" {{ request('movement_type') == $mt ? 'selected' : '' }}>{{ $mt }}</option>
                @endforeach
            </select>
            <input type="date" name="from_date" value="{{ request('from_date') }}" class="form-control-gf" style="height:26px;font-size:11px;">
            <input type="date" name="to_date" value="{{ request('to_date') }}" class="form-control-gf" style="height:26px;font-size:11px;">
            <button type="submit" class="btn-freightx" style="padding:4px 12px;font-size:11px;">Filter</button>
            <a href="{{ route('warehouse.ledger.index') }}" class="btn-default-gf" style="padding:4px 12px;font-size:11px;">Reset</a>
        </form>

        <div class="table-responsive">
            <table class="table-custom">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Date</th>
                        <th>Warehouse</th>
                        <th>Customer</th>
                        <th>SKU</th>
                        <th>Type</th>
                        <th style="text-align:right;">Qty In</th>
                        <th style="text-align:right;">Qty Out</th>
                        <th style="text-align:right;">Balance After</th>
                        <th>Ref No.</th>
                        <th>Remark</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($movements as $m)
                    <tr>
                        <td>{{ $m->id }}</td>
                        <td>{{ $m->created_at ? $m->created_at->format('Y-m-d H:i') : '-' }}</td>
                        <td>{{ $m->warehouse->name ?? '-' }}</td>
                        <td>{{ $m->customer->name ?? '-' }}</td>
                        <td>{{ $m->sku }}</td>
                        <td>{{ $m->movement_type }}</td>
                        <td style="text-align:right;color:#16a34a;">{{ number_format((float)$m->qty_in, 3) }}</td>
                        <td style="text-align:right;color:#dc2626;">{{ number_format((float)$m->qty_out, 3) }}</td>
                        <td style="text-align:right;font-weight:600;">{{ number_format((float)$m->balance_after, 3) }}</td>
                        <td>{{ $m->reference_no ?? '-' }}</td>
                        <td>{{ $m->remark ?? '-' }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="11" style="text-align:center;padding:20px;color:#94a3b8;">No movements found.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div style="margin-top:10px;">
            {{ $movements->links() }}
        </div>
    </div>
</x-layout>