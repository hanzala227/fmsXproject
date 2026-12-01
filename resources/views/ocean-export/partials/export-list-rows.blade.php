@forelse($shipments as $shipment)
<tr id="shipment-row-{{ $shipment->id }}"
    data-id="{{ $shipment->id }}"
    data-file="{{ $shipment->file_no }}"
    data-mbl="{{ $shipment->mbl_no }}"
    data-carrier="{{ $shipment->carrier->name ?? '' }}"
    data-vessel="{{ ($shipment->vessel->name ?? '--') . ' / ' . ($shipment->voyage ?? '--') }}"
    data-pol="{{ $shipment->portOfLoading->name ?? '--' }}"
    data-pod="{{ $shipment->portOfDischarge->name ?? '--' }}"
    data-etd="{{ $shipment->etd ? $shipment->etd->format('m-d-Y') : '--' }}"
    data-eta="{{ $shipment->eta ? $shipment->eta->format('m-d-Y') : '--' }}"
    data-obl="{{ $shipment->obl_type ?? '--' }}"
    data-bl="{{ $shipment->bl_type ?? '--' }}"
    data-containers="{{ $shipment->containers->count() }}"
    data-hbls="{{ $shipment->hbls->count() }}"
    data-customer="{{ $shipment->dmCustomer->name ?? '--' }}"
    onclick="rowClick(event, this)">
    
    <td class="sticky-col" style="left:0;text-align:center;" onclick="event.stopPropagation()">
        <input type="checkbox" name="ids[]" value="{{ $shipment->id }}" class="row-check" onchange="updateToolbar()">
    </td>
    <td class="sticky-col" style="left:25px;text-align:center;" onclick="event.stopPropagation()">
        <i class="fa {{ $shipment->is_hold ? 'fa-lock' : 'fa-unlock' }}" 
           style="color:{{ $shipment->is_hold ? '#94a3b8' : '#22c55e' }};cursor:pointer;font-size:10px;" 
           title="{{ $shipment->is_hold ? 'Lock' : 'Unlock' }}" 
           onclick="toggleLock(this)"></i>
    </td>
    <td class="sticky-col" style="left:50px;" onclick="event.stopPropagation()">
        <a href="{{ route('ocean-export.edit', $shipment->id) }}" class="col-link">
            {{ $shipment->hbls->count() > 0 ? $shipment->hbls->count() . ' HBL' . ($shipment->hbls->count() > 1 ? 's' : '') : '0 HBL' }}
        </a>
    </td>
    <td class="sticky-col" style="left:90px;" onclick="event.stopPropagation()">
        <div style="display:flex;align-items:center;justify-content:space-between;">
            <a href="{{ route('ocean-export.edit', $shipment->id) }}" class="col-link">{{ $shipment->file_no }}</a>
            <i class="fa fa-external-link" style="color:#94a3b8;font-size:10px;cursor:pointer;" title="Open"></i>
        </div>
    </td>
    <td class="sticky-col" style="left:200px;" onclick="event.stopPropagation()">
        <div style="display:flex;justify-content:space-between;align-items:center;">
            <span>{{ $shipment->mbl_no }}</span>
            <i class="fa fa-eye" style="color:#3b82f6;cursor:pointer;font-size:10px;" title="Quick view MBL" onclick="showMbl({
                file_no: '{{ addslashes($shipment->file_no ?? '') }}',
                mbl_no: '{{ addslashes($shipment->mbl_no ?? '') }}',
                carrier: '{{ addslashes($shipment->carrier->name ?? '--') }}',
                vessel: '{{ addslashes(($shipment->vessel->name ?? '--') . ' / ' . ($shipment->voyage ?? '--')) }}',
                pol: '{{ addslashes($shipment->portOfLoading->name ?? '--') }}',
                pod: '{{ addslashes($shipment->portOfDischarge->name ?? '--') }}',
                etd: '{{ $shipment->etd ? $shipment->etd->format('m-d-Y') : '--' }}',
                eta: '{{ $shipment->eta ? $shipment->eta->format('m-d-Y') : '--' }}',
                obl_type: '{{ addslashes($shipment->obl_type ?? '--') }}',
                bl_type: '{{ addslashes($shipment->bl_type ?? '--') }}',
                containers: {{ $shipment->containers->count() }},
                hbls: {{ $shipment->hbls->count() }},
                routes: @json($shipment->routes ?? [])
            })"></i>
        </div>
    </td>

    <td>{{ $shipment->updated_at->format('m-d-Y H:i') }}</td>
    <td><span class="badge-status bg-green">MATCHED</span></td>
    <td>{{ $shipment->office->code ?? '--' }}</td>
    <td>
        @if($shipment->hbls->isNotEmpty())
            @php
                $hblNos = $shipment->hbls->pluck('hbl_no')->filter()->values();
            @endphp
            @if($hblNos->isNotEmpty())
                <a href="{{ route('ocean-export.edit', $shipment->id) }}" class="col-link" style="font-weight:600;">
                    {{ $hblNos->first() }}
                </a>
                @if($hblNos->count() > 1)
                    <span class="badge bg-blue" style="font-size:9px;padding:1px 4px;margin-left:3px;background:#3b82f6;color:#fff;border-radius:3px;" title="{{ $hblNos->implode(', ') }}">+{{ $hblNos->count() - 1 }}</span>
                @endif
            @else
                <span style="color:#94a3b8;">--</span>
            @endif
        @else
            <span style="color:#94a3b8;">--</span>
        @endif
    </td>
    <td style="text-align:right;">{{ $shipment->containers->count() }}</td>
    <td>
        @foreach($shipment->containers->take(2) as $c)
            {{ $c->containerType->code ?? '' }}*1&nbsp;
        @endforeach
    </td>
    <td>{{ $shipment->dmConsignee->name ?? '--' }}</td>
    <td>{{ $shipment->etd ? $shipment->etd->format('m-d-Y') : '--' }}</td>
    <td>{{ $shipment->eta ? $shipment->eta->format('m-d-Y') : '--' }}</td>
    <td>{{ $shipment->obl_type ?? '--' }}</td>
    <td>{{ $shipment->bl_type ?? '--' }}</td>
    <td>{{ $shipment->portOfLoading->name ?? '--' }}</td>
    <td>{{ $shipment->portOfDischarge->name ?? '--' }}</td>
    <td>{{ $shipment->del_id ?? '--' }}</td>
    <td>{{ $shipment->fdest_id ?? '--' }}</td>
    <td>{{ $shipment->overseaAgent->name ?? '--' }}</td>
    <td>{{ $shipment->dmCustomer->name ?? '--' }}</td>
    <td>{{ $shipment->operator->name ?? '--' }}</td>
    <td style="text-align:right;">{{ $shipment->containers->sum('pkg_qty') }}</td>
    <td style="text-align:right;">{{ number_format($shipment->containers->sum('weight_kg'), 2) }}</td>
    <td style="text-align:right;">{{ number_format($shipment->containers->sum('measure_cbm'), 2) }}</td>
    <td>{{ $shipment->freight_term ?? '--' }}</td>
    <td>--</td>
    <td>
        @php
            $maxLfd = $shipment->containers->max('lfd');
            $lfdDate = $maxLfd ? \Carbon\Carbon::parse($maxLfd) : null;
            $daysToLfd = $lfdDate ? (int) now()->startOfDay()->diffInDays($lfdDate->startOfDay(), false) : null;
        @endphp
        @if($lfdDate)
            <div style="display:flex; flex-direction:column; align-items:flex-start; gap:2px;">
                <span>{{ $lfdDate->format('m-d-Y') }}</span>
                @if($daysToLfd !== null)
                    @if($daysToLfd < 0)
                        <span style="font-size:8px; padding:0 3px; border-radius:2px; background:#fee2e2; color:#b91c1c; font-weight:700;">Demurrage ({{ abs($daysToLfd) }}d)</span>
                    @elseif($daysToLfd <= 2)
                        <span style="font-size:8px; padding:0 3px; border-radius:2px; background:#fef3c7; color:#b45309; font-weight:700;">Expiring ({{ $daysToLfd }}d)</span>
                    @else
                        <span style="font-size:8px; padding:0 3px; border-radius:2px; background:#dcfce7; color:#15803d; font-weight:600;">Safe</span>
                    @endif
                @endif
            </div>
        @else
            --
        @endif
    </td>
    <td>{{ ($shipment->vessel->name ?? '--') }} / {{ $shipment->voyage ?? '--' }}</td>
    <td>{{ $shipment->containers->first()?->container_no ?? '--' }}</td>
    <td>{{ $shipment->bl_type ?? '--' }}</td>
    <td>{{ $shipment->sub_bl_no ?? '--' }}</td>
    <td>--</td>
    <td>--</td>
    <td>--</td>
    <td>--</td>
    <td>--</td>
    <td>--</td>
    <td>--</td>
    <td>--</td>
    <td style="text-align:center;">
        @if($shipment->is_hold)
            <i class="fa fa-check" style="color:#22c55e;"></i>
        @else
            <i class="fa fa-times" style="color:#ef4444;"></i>
        @endif
    </td>
    <td>--</td>
    <td>--</td>
    <td>--</td>
    <td>--</td>
    <td>{{ $shipment->post_date ? $shipment->post_date->format('m-d-Y') : '--' }}</td>
</tr>
@empty
<tr id="empty-row">
    <td colspan="50" style="text-align:center;padding:30px 10px;color:#94a3b8;">
        <i class="fa fa-inbox" style="font-size:32px;display:block;margin-bottom:12px;opacity:0.5;"></i>
        <div style="font-size:13px;font-weight:600;">No shipments found</div>
        <div style="font-size:11px;margin-top:4px;">Try adjusting your filters or search criteria</div>
    </td>
</tr>
@endforelse
