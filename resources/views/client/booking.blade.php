@extends('layouts.userapp')
@section('title', 'Request Booking')

@section('content')
<div class="page-content" style="max-width: 1200px; margin: 0 auto; padding: 12px 16px;">

    <div class="page-bar" style="margin-bottom: 14px;">
        <ul class="page-breadcrumb" style="display:flex;gap:8px;list-style:none;padding:0;margin:0;font-size:12px;color:#64748b;">
            <li><i class="bi bi-house"></i> <a href="{{ route('client.index') }}" style="color:#3b82f6;text-decoration:none;">Home</a></li>
            <li>/</li>
            <li><strong style="color:#0f172a;">Request Booking</strong></li>
        </ul>
    </div>

    @if(session('success'))
        <div style="background:#dcfce7;border:1px solid #86efac;color:#166534;padding:10px 14px;border-radius:6px;margin-bottom:14px;font-size:13px;display:flex;align-items:center;gap:8px;">
            <i class="bi bi-check-circle-fill"></i> {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div style="background:#fee2e2;border:1px solid #fca5a5;color:#991b1b;padding:10px 14px;border-radius:6px;margin-bottom:14px;font-size:13px;">
            <strong>Please fix the following errors:</strong>
            <ul style="margin:6px 0 0 18px;padding:0;">
                @foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach
            </ul>
        </div>
    @endif

    <div style="background:#ffffff;border:1px solid #e2e8f0;border-radius:8px;box-shadow:0 1px 3px rgba(0,0,0,0.04);margin-bottom:20px;">
        <div style="padding:14px 18px;border-bottom:1px solid #e2e8f0;display:flex;justify-content:space-between;align-items:center;">
            <h2 style="margin:0;font-size:15px;font-weight:700;color:#0f172a;">
                <i class="bi bi-box-seam" style="color:#2563eb;margin-right:6px;"></i> Request New Shipment Booking
            </h2>
            <a href="{{ route('client.shipments') }}" style="font-size:12px;color:#3b82f6;text-decoration:none;font-weight:600;">
                View My Shipments &rarr;
            </a>
        </div>

        <form action="{{ route('client.bookings.store') }}" method="POST" style="padding:18px;">
            @csrf
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px;">
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;color:#334155;margin-bottom:5px;">Freight Mode <span style="color:#ef4444;">*</span></label>
                    <select name="mode" required style="width:100%;height:36px;padding:0 10px;border:1px solid #cbd5e1;border-radius:6px;font-size:13px;background:#fff;">
                        <option value="OCEAN" @selected(old('mode') === 'OCEAN')>Ocean Freight</option>
                        <option value="AIR" @selected(old('mode') === 'AIR')>Air Freight</option>
                    </select>
                </div>

                <div>
                    <label style="display:block;font-size:12px;font-weight:600;color:#334155;margin-bottom:5px;">Linked Quotation (Optional)</label>
                    <select name="quotation_no" style="width:100%;height:36px;padding:0 10px;border:1px solid #cbd5e1;border-radius:6px;font-size:13px;background:#fff;">
                        <option value="">None</option>
                        @foreach($quotes as $q)
                            <option value="{{ $q->quote_no }}" @selected(old('quotation_no') === $q->quote_no)>{{ $q->quote_no }} ({{ $q->status }})</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label style="display:block;font-size:12px;font-weight:600;color:#334155;margin-bottom:5px;">Origin Port / Airport <span style="color:#ef4444;">*</span></label>
                    <select name="pol_id" required style="width:100%;height:36px;padding:0 10px;border:1px solid #cbd5e1;border-radius:6px;font-size:13px;background:#fff;">
                        <option value="">Select origin...</option>
                        @foreach($ports as $p)
                            <option value="{{ $p->id }}" @selected((string)old('pol_id') === (string)$p->id)>{{ $p->code ? "{$p->code} - " : '' }}{{ $p->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label style="display:block;font-size:12px;font-weight:600;color:#334155;margin-bottom:5px;">Destination Port / Airport <span style="color:#ef4444;">*</span></label>
                    <select name="pod_id" required style="width:100%;height:36px;padding:0 10px;border:1px solid #cbd5e1;border-radius:6px;font-size:13px;background:#fff;">
                        <option value="">Select destination...</option>
                        @foreach($ports as $p)
                            <option value="{{ $p->id }}" @selected((string)old('pod_id') === (string)$p->id)>{{ $p->code ? "{$p->code} - " : '' }}{{ $p->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label style="display:block;font-size:12px;font-weight:600;color:#334155;margin-bottom:5px;">Target ETD</label>
                    <input type="date" name="etd" value="{{ old('etd') }}" style="width:100%;height:36px;padding:0 10px;border:1px solid #cbd5e1;border-radius:6px;font-size:13px;box-sizing:border-box;">
                </div>

                <div>
                    <label style="display:block;font-size:12px;font-weight:600;color:#334155;margin-bottom:5px;">Target ETA</label>
                    <input type="date" name="eta" value="{{ old('eta') }}" style="width:100%;height:36px;padding:0 10px;border:1px solid #cbd5e1;border-radius:6px;font-size:13px;box-sizing:border-box;">
                </div>

                <div>
                    <label style="display:block;font-size:12px;font-weight:600;color:#334155;margin-bottom:5px;">Packages (Qty)</label>
                    <input type="number" step="1" min="0" name="pkg_qty" value="{{ old('pkg_qty', 0) }}" style="width:100%;height:36px;padding:0 10px;border:1px solid #cbd5e1;border-radius:6px;font-size:13px;box-sizing:border-box;">
                </div>

                <div>
                    <label style="display:block;font-size:12px;font-weight:600;color:#334155;margin-bottom:5px;">Gross Weight (KG)</label>
                    <input type="number" step="0.01" min="0" name="weight_kg" value="{{ old('weight_kg', 0) }}" style="width:100%;height:36px;padding:0 10px;border:1px solid #cbd5e1;border-radius:6px;font-size:13px;box-sizing:border-box;">
                </div>

                <div>
                    <label style="display:block;font-size:12px;font-weight:600;color:#334155;margin-bottom:5px;">Volume (CBM)</label>
                    <input type="number" step="0.01" min="0" name="volume_cbm" value="{{ old('volume_cbm', 0) }}" style="width:100%;height:36px;padding:0 10px;border:1px solid #cbd5e1;border-radius:6px;font-size:13px;box-sizing:border-box;">
                </div>
            </div>

            <div style="margin-top:14px;">
                <label style="display:block;font-size:12px;font-weight:600;color:#334155;margin-bottom:5px;">Cargo Description & Booking Notes</label>
                <textarea name="description" rows="3" placeholder="Commodity details, container type (e.g. 1x40HC), pickup/delivery notes..." style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:6px;font-size:13px;box-sizing:border-box;">{{ old('description') }}</textarea>
            </div>

            <div style="margin-top:16px;display:flex;justify-content:flex-end;">
                <button type="submit" style="background:#2563eb;color:#fff;border:none;padding:9px 20px;border-radius:6px;font-size:13px;font-weight:600;cursor:pointer;">
                    <i class="bi bi-check2-circle" style="margin-right:5px;"></i> Submit Booking Request
                </button>
            </div>
        </form>
    </div>

    <div style="background:#ffffff;border:1px solid #e2e8f0;border-radius:8px;box-shadow:0 1px 3px rgba(0,0,0,0.04);">
        <div style="padding:14px 18px;border-bottom:1px solid #e2e8f0;">
            <h3 style="margin:0;font-size:14px;font-weight:700;color:#0f172a;">My Recent Booking Requests</h3>
        </div>
        <div style="overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;font-size:12.5px;">
                <thead>
                    <tr style="background:#f8fafc;color:#475569;text-align:left;border-bottom:1px solid #e2e8f0;">
                        <th style="padding:10px 14px;">Booking #</th>
                        <th style="padding:10px 14px;">Mode</th>
                        <th style="padding:10px 14px;">Date</th>
                        <th style="padding:10px 14px;">Route</th>
                        <th style="padding:10px 14px;">ETD</th>
                        <th style="padding:10px 14px;">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @php $hasAny = false; @endphp
                    @foreach($oceanBookings as $b)
                        @php $hasAny = true; @endphp
                        <tr style="border-bottom:1px solid #f1f5f9;">
                            <td style="padding:10px 14px;font-weight:600;color:#0f172a;">{{ $b->booking_no }}</td>
                            <td style="padding:10px 14px;">Ocean</td>
                            <td style="padding:10px 14px;">{{ $b->booking_date ? \Carbon\Carbon::parse($b->booking_date)->format('d M Y') : '-' }}</td>
                            <td style="padding:10px 14px;">{{ $b->pol?->code ?? $b->pol?->name ?? '-' }} &rarr; {{ $b->pod?->code ?? $b->pod?->name ?? '-' }}</td>
                            <td style="padding:10px 14px;">{{ $b->etd ? \Carbon\Carbon::parse($b->etd)->format('d M Y') : '-' }}</td>
                            <td style="padding:10px 14px;"><span style="background:#dcfce7;color:#166534;padding:3px 9px;border-radius:12px;font-size:11px;font-weight:600;">{{ $b->status }}</span></td>
                        </tr>
                    @endforeach
                    @foreach($airBookings as $b)
                        @php $hasAny = true; @endphp
                        <tr style="border-bottom:1px solid #f1f5f9;">
                            <td style="padding:10px 14px;font-weight:600;color:#0f172a;">{{ $b->booking_no }}</td>
                            <td style="padding:10px 14px;">Air</td>
                            <td style="padding:10px 14px;">{{ $b->booking_date ? \Carbon\Carbon::parse($b->booking_date)->format('d M Y') : '-' }}</td>
                            <td style="padding:10px 14px;">{{ $b->depPort?->code ?? $b->depPort?->name ?? '-' }} &rarr; {{ $b->dstPort?->code ?? $b->dstPort?->name ?? '-' }}</td>
                            <td style="padding:10px 14px;">{{ $b->etd ? \Carbon\Carbon::parse($b->etd)->format('d M Y') : '-' }}</td>
                            <td style="padding:10px 14px;"><span style="background:#dcfce7;color:#166534;padding:3px 9px;border-radius:12px;font-size:11px;font-weight:600;">{{ $b->status }}</span></td>
                        </tr>
                    @endforeach
                    @if(!$hasAny)
                        <tr>
                            <td colspan="6" style="padding:24px;text-align:center;color:#64748b;">
                                No booking requests submitted yet.
                            </td>
                        </tr>
                    @endif
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection