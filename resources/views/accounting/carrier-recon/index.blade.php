<x-layout>
    @push('styles')
    <style>
        .page-content { padding: 12px 18px; background: #f1f5f9; min-height: calc(100vh - 50px); font-family: 'Inter', sans-serif; }
        .recon-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); margin-bottom: 16px; overflow: hidden; }
        .recon-header { padding: 12px 18px; border-bottom: 1px solid #e2e8f0; background: #fafafa; display: flex; align-items: center; justify-content: space-between; }
        .recon-title { font-size: 14px; font-weight: 700; color: #0f172a; text-transform: uppercase; letter-spacing: 0.03em; }
        .recon-body { padding: 18px; }
        .kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 14px; margin-bottom: 20px; }
        .kpi-box { background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 12px 16px; border-left: 4px solid #3b82f6; }
        .kpi-box.green { border-left-color: #10b981; }
        .kpi-box.red { border-left-color: #ef4444; }
        .kpi-box.amber { border-left-color: #f59e0b; }
        .kpi-box.slate { border-left-color: #64748b; }
        .kpi-label { font-size: 11px; font-weight: 600; color: #64748b; text-transform: uppercase; }
        .kpi-value { font-size: 20px; font-weight: 700; color: #0f172a; margin-top: 4px; }
        .badge-status { padding: 3px 8px; font-size: 10px; font-weight: 700; border-radius: 4px; text-transform: uppercase; display: inline-block; }
        .badge-status.MATCHED { background: #dcfce7; color: #15803d; }
        .badge-status.RATE_DISCREPANCY { background: #fee2e2; color: #b91c1c; }
        .badge-status.UNACCRUED_DEMURRAGE, .badge-status.UNACCRUED_CHARGE { background: #fef3c7; color: #b45309; }
        .badge-status.MISSING_REFERENCE { background: #f1f5f9; color: #475569; }
        .recon-table { width: 100%; border-collapse: collapse; font-size: 12px; }
        .recon-table th { background: #f8fafc; padding: 10px 12px; text-align: left; font-weight: 700; color: #475569; border-bottom: 2px solid #e2e8f0; }
        .recon-table td { padding: 10px 12px; border-bottom: 1px solid #f1f5f9; color: #1e293b; }
        .recon-table tr:hover { background: #f8fafc; }
    </style>
    @endpush

    <div class="page-content">
        <div class="recon-card">
            <div class="recon-header">
                <div class="recon-title">
                    <i class="fa fa-balance-scale text-primary mr-2"></i> Carrier AP 3-Way Reconciliation Engine
                </div>
                <span class="badge badge-info">Audited Subledger Engine</span>
            </div>
            <div class="recon-body">
                <p class="text-muted text-xs mb-3">
                    Upload an ocean line (Maersk, MSC, CMA CGM) or air carrier (IATA CASS) statement to match billed amounts 3-way against shipment Master BL/AWB AP accruals and posted vendor bills.
                </p>

                <form action="{{ route('accounting.carrier-recon.reconcile') }}" method="POST" enctype="multipart/form-data" class="mb-4">
                    @csrf
                    <div class="row align-items-end">
                        <div class="col-md-4 mb-2">
                            <label class="form-label font-weight-bold text-xs text-secondary">Carrier / Shipping Line</label>
                            <select name="carrier_name" class="form-control form-control-sm">
                                <option value="">-- Select Shipping Line / Airline --</option>
                                <option value="Maersk Line">Maersk Line</option>
                                <option value="MSC Mediterranean Shipping">MSC Mediterranean Shipping</option>
                                <option value="CMA CGM">CMA CGM</option>
                                <option value="Hapag-Lloyd">Hapag-Lloyd</option>
                                <option value="Ocean Network Express (ONE)">Ocean Network Express (ONE)</option>
                                <option value="IATA CASS Airline">IATA CASS Airline</option>
                                @foreach($carriers as $c)
                                    <option value="{{ $c->name }}">{{ $c->name }} ({{ $c->code ?? 'N/A' }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-5 mb-2">
                            <label class="form-label font-weight-bold text-xs text-secondary">Carrier Statement File (CSV format: BL_No, Charge_Name, Amount, Currency)</label>
                            <input type="file" name="statement_file" class="form-control-file form-control-sm" accept=".csv,.txt" required>
                        </div>
                        <div class="col-md-3 mb-2">
                            <button type="submit" class="btn btn-primary btn-sm btn-block">
                                <i class="fa fa-play mr-1"></i> Run 3-Way Reconciliation
                            </button>
                        </div>
                    </div>
                </form>

                @if(!empty($summary))
                <div class="kpi-grid">
                    <div class="kpi-box slate">
                        <div class="kpi-label">Total Carrier Billed</div>
                        <div class="kpi-value">${{ number_format($summary['total_billed'], 2) }}</div>
                    </div>
                    <div class="kpi-box slate">
                        <div class="kpi-label">Total Internal Accrued</div>
                        <div class="kpi-value">${{ number_format($summary['total_accrued'], 2) }}</div>
                    </div>
                    <div class="kpi-box green">
                        <div class="kpi-label">Clean Matched</div>
                        <div class="kpi-value text-success">{{ $summary['matched_count'] }} <span class="text-xs text-muted">/ {{ $summary['total_rows'] }}</span></div>
                    </div>
                    <div class="kpi-box red">
                        <div class="kpi-label">Rate Discrepancies</div>
                        <div class="kpi-value text-danger">{{ $summary['discrepancy_count'] }}</div>
                    </div>
                    <div class="kpi-box amber">
                        <div class="kpi-label">Unaccrued Demurrage/Fees</div>
                        <div class="kpi-value text-warning">{{ $summary['unaccrued_count'] }}</div>
                    </div>
                    <div class="kpi-box red">
                        <div class="kpi-label">Missing BL Reference</div>
                        <div class="kpi-value text-muted">{{ $summary['missing_ref_count'] }}</div>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="recon-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Master BL / AWB</th>
                                <th>Charge Description</th>
                                <th>Carrier Billed</th>
                                <th>System Accrued</th>
                                <th>AP Invoice Billed</th>
                                <th>Variance</th>
                                <th>Status</th>
                                <th>Audit Explanation</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($results as $row)
                            <tr>
                                <td>{{ $row['line_no'] }}</td>
                                <td class="font-weight-bold">{{ $row['bl_no'] }}</td>
                                <td>{{ $row['charge_name'] }}</td>
                                <td class="font-weight-bold">${{ number_format($row['billed_amount'], 2) }}</td>
                                <td>${{ number_format($row['accrued_amount'], 2) }}</td>
                                <td>{{ $row['internal_invoice_no'] ? ($row['internal_invoice_no'] . ' ($' . number_format($row['invoiced_amount'], 2) . ')') : '—' }}</td>
                                <td class="font-weight-bold {{ $row['variance'] > 0 ? 'text-danger' : ($row['variance'] < 0 ? 'text-primary' : 'text-success') }}">
                                    {{ $row['variance'] > 0 ? '+' : '' }}${{ number_format($row['variance'], 2) }}
                                </td>
                                <td>
                                    <span class="badge-status {{ $row['status'] }}">
                                        {{ str_replace('_', ' ', $row['status']) }}
                                    </span>
                                </td>
                                <td class="text-xs text-muted">{{ $row['reason'] }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @endif
            </div>
        </div>
    </div>
</x-layout>
