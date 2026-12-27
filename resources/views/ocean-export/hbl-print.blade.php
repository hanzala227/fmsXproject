<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Bill of Lading Print - {{ $data['hbl_number'] ?: 'Draft' }}</title>
<meta name="csrf-token" content="{{ csrf_token() }}">
<script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
<style>
* { margin:0; padding:0; box-sizing:border-box; }
body { background:#e2e8f0; font-family:-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; font-size:11px; color:#0f172a; }

/* Top Navigation Toolbar (Unslopped: Quiet Chrome, Graphite Ramp, 4px Grid) */
.toolbar {
    position:fixed; top:0; left:0; right:0; z-index:1000;
    background:#0f172a; color:#f8fafc; padding:8px 16px;
    display:flex; align-items:center; gap:12px;
    border-bottom:1px solid #1e293b;
    box-shadow:0 1px 3px rgba(0,0,0,0.1);
}
.toolbar select, .toolbar button, .toolbar .btn-nav {
    font-size:12px; height:32px; padding:0 12px; border-radius:6px;
    display:inline-flex; align-items:center; gap:6px; font-weight:500;
    transition:background-color 0.15s ease, border-color 0.15s ease;
}
.toolbar select {
    background:#1e293b; color:#f8fafc; border:1px solid #334155;
    outline:none; cursor:pointer; min-width:200px;
}
.toolbar select:focus { border-color:#64748b; }

.toolbar .btn-secondary {
    background:#1e293b; color:#f8fafc; border:1px solid #334155;
    cursor:pointer; text-decoration:none;
}
.toolbar .btn-secondary:hover { background:#334155; }

.toolbar .btn-primary {
    background:#2563eb; color:#ffffff; border:1px solid #1d4ed8;
    cursor:pointer;
}
.toolbar .btn-primary:hover { background:#1d4ed8; }

.toolbar .title {
    font-size:13px; font-weight:700; color:#f8fafc; letter-spacing:0.3px;
    display:inline-flex; align-items:center; gap:6px; margin-right:4px;
}

.toolbar .print-hint {
    font-size:10px; color:#94a3b8; background:rgba(255,255,255,0.06);
    padding:4px 8px; border-radius:4px; display:inline-flex; align-items:center; gap:5px;
}

.page-wrapper { margin:{{ request()->boolean('embed') ? '16px auto' : '124px auto 32px' }}; position:relative; }
@if(request()->boolean('embed'))
.hbl-case-layer { display: none !important; }
@endif

/* Per-input dedicated case-conversion controls */
.hbl-case-layer {
    display: none !important;
    position: absolute;
    inset: 0;
    pointer-events: none;
    z-index: 40;
}
.hbl-case-layer.hidden { display: none !important; }
.hbl-case-ctrl {
    position: absolute;
    transform: translate(-100%, -2px);
    display: inline-flex;
    align-items: center;
    gap: 1px;
    background: rgba(15, 23, 42, 0.88);
    border: 1px solid rgba(148, 163, 184, 0.45);
    border-radius: 4px;
    padding: 1px 2px;
    pointer-events: auto;
    opacity: 0.35;
    transition: opacity 0.12s ease, transform 0.12s ease, box-shadow 0.12s ease;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.25);
}
.hbl-case-ctrl.active,
.hbl-case-ctrl:hover {
    opacity: 1 !important;
    z-index: 60;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.35);
}
.hbl-case-ctrl button {
    border: none;
    background: transparent;
    color: #e2e8f0;
    font-family: 'Inter', system-ui, sans-serif;
    font-size: 8.5px;
    font-weight: 700;
    line-height: 1;
    padding: 2px 3px;
    border-radius: 2px;
    cursor: pointer;
    height: auto;
}
.hbl-case-ctrl button:hover {
    background: #3b82f6;
    color: #ffffff;
}
.hbl-case-ctrl button.is-reset:hover {
    background: #64748b;
}
.toolbar .case-bulk-group {
    display: inline-flex;
    align-items: center;
    gap: 2px;
    background: #1e293b;
    border: 1px solid #334155;
    border-radius: 6px;
    padding: 2px 4px;
    height: 32px;
}
.toolbar .case-bulk-group button {
    height: 24px;
    padding: 0 7px;
    font-size: 11px;
    font-weight: 700;
    background: transparent;
    color: #e2e8f0;
    border: none;
    border-radius: 4px;
    cursor: pointer;
}
.toolbar .case-bulk-group button:hover {
    background: #334155;
    color: #fff;
}

/* Global Input / Textarea overlay style */
.hbl-field {
    position: absolute;
    border: none;
    background: transparent;
    font-family: inherit;
    font-size: 9px;
    color: #000;
    padding: 1px 2px;
    outline: none;
    overflow: hidden;
    resize: none;
    line-height: 1.25;
}
.hbl-field:empty, .hbl-field:placeholder-shown { background: transparent; }
.hbl-field:focus, .hbl-field:hover { background: rgba(59, 130, 246, 0.06); border: none; box-shadow: inset 0 0 0 1px rgba(59, 130, 246, 0.35); }
textarea.hbl-field { overflow-y: auto; }

/* Hide non-selected templates */
.template-container { display: none; }
.template-container.active { display: block; }

/* Pre-Printed Stationery Print Mode (Text Only) */
body.stationery-text-mode {
    background: transparent !important;
}
body.stationery-text-mode .template-container img {
    visibility: hidden !important;
}
body.stationery-text-mode #silk-container-template,
body.stationery-text-mode #ntg-air-template,
body.stationery-text-mode #united-american-template,
body.stationery-text-mode #ocean-blue-template,
body.stationery-text-mode #transamerica-template,
body.stationery-text-mode .template-container > div {
    background: transparent !important;
    border: none !important;
    box-shadow: none !important;
}

.draft-watermark {
    display: flex;
    align-items: center;
    justify-content: center;
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%) rotate(-38deg);
    font-family: 'Inter', Arial, sans-serif;
    font-size: 190px;
    font-weight: 900;
    letter-spacing: 24px;
    color: rgba(100, 116, 139, 0.22);
    border: 14px solid transparent; /* borderless look; width kept so layout/print scale don't change */
    padding: 18px 56px;
    border-radius: 20px;
    z-index: 900;
    pointer-events: none;
    user-select: none;
}

@media print {
    html, body {
        background: #fff !important;
        margin: 0 !important;
        padding: 0 !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
    .toolbar, .hbl-case-layer, .hbl-case-ctrl, .hbl-align-panel { display:none !important; }
    /* overflow: keep the rotated DRAFT box inside the page so Chrome never shrinks the print to fit */
    .page-wrapper { margin:0 !important; padding:0 !important; overflow:hidden !important; }
    .template-container { display: none !important; }
    .template-container.active { display: block !important; }
    .hbl-field { border:none !important; outline:none !important; background:transparent !important; box-shadow:none !important; color:#000 !important; }

    .draft-watermark {
        display: flex !important;
        align-items: center;
        justify-content: center;
        position: absolute;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%) rotate(-38deg);
        font-family: 'Inter', Arial, sans-serif;
        font-size: 190px;
        font-weight: 900;
        letter-spacing: 24px;
        color: rgba(100, 116, 139, 0.22);
        border: 14px solid transparent;
        padding: 18px 56px;
        border-radius: 20px;
        z-index: 99999 !important;
        pointer-events: none;
        user-select: none;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    /* When printing Corporate Standard Document */
    body.corporate-print-mode .template-container {
        display: none !important;
    }
    body.corporate-print-mode #tpl-corporate_standard {
        display: block !important;
    }

    /* When printing on Pre-Printed Stationery (Text Only) */
    body.stationery-text-mode {
        background: transparent !important;
    }
    body.stationery-text-mode .template-container img {
        visibility: hidden !important;
    }
    body.stationery-text-mode #silk-container-template,
    body.stationery-text-mode #ntg-air-template,
    body.stationery-text-mode #united-american-template,
    body.stationery-text-mode #ocean-blue-template,
    body.stationery-text-mode #transamerica-template,
    body.stationery-text-mode .template-container > div {
        background: transparent !important;
        border: none !important;
        box-shadow: none !important;
    }
    body.stationery-text-mode .hbl-field {
        border: none !important;
        outline: none !important;
        background: transparent !important;
        box-shadow: none !important;
        color: #000 !important;
    }
    /* Never stamp DRAFT onto original pre-printed stationery */
    body.stationery-text-mode .draft-watermark {
        display: none !important;
    }
}
@page {
    size: A4 portrait;
    margin: 0;
}
</style>
</head>
<body>

@if(!request('pdf') && !request('embed'))
<div class="toolbar" id="toolbar">
  <a href="/ocean-export/{{ $shipment->id }}/edit" class="btn-nav btn-secondary" title="Return to Ocean Export Shipment">
    <i class="fa fa-arrow-left"></i> Back
  </a>
  <span class="title"><i class="fa fa-file-text-o"></i> HBL Print Suite</span>
  
  <label style="color:#94a3b8;font-size:11px;margin-left:4px;">Template:</label>
  <select id="templateSelect" onchange="switchTemplate(this.value)">
    @foreach($templates as $t)
    <option value="{{ $t['key'] }}" data-size="{{ $t['size'] }}">{{ $t['name'] }}</option>
    @endforeach
  </select>

  @if($shipment->hbls && $shipment->hbls->count() > 1)
  <label style="color:#94a3b8;font-size:11px;margin-left:4px;">HBL:</label>
  <select onchange="window.location.href='/ocean-export/{{ $shipment->id }}/hbl-print/' + this.value">
    @foreach($shipment->hbls as $idx => $h)
    <option value="{{ $idx }}" {{ (string)$hblIndex === (string)$idx || (isset($hbl->id) && $hbl->id === $h->id) ? 'selected' : '' }}>
      #{{ $idx + 1 }}: {{ $h->hbl_no ?: 'Draft' }}
    </option>
    @endforeach
  </select>
  @endif

  <button type="button" class="btn-secondary" onclick="window.print()" title="Print current template with graphic background">
    <i class="fa fa-print"></i> Print View
  </button>
  <button type="button" class="btn-secondary" onclick="printStationeryTextOnly()" title="Print text overlay aligned for pre-printed physical paper">
    <i class="fa fa-align-left"></i> Stationery Overlay
  </button>

  <x-email-document-modal 
        documentType="ocean-export-hbl" 
        documentId="{{ $shipment->id }}" 
        documentUrl="{{ url()->full() }}" 
        documentName="HBL_{{ $shipment->file_no ?? 'Document' }}" 
    />

  @if(auth()->user()?->isSuperAdmin())
  <button type="button" id="toggleAlignPanelBtn" class="btn-secondary" onclick="toggleAlignPanel()" style="border-color:#f59e0b;color:#fde68a;" title="Super Admin Only: Calibrate stationery printer alignment">
    <i class="fa fa-crosshairs"></i> Align
  </button>
  @endif

  <div class="print-hint">
    <i class="fa fa-info-circle"></i>
    <span>Stationery print: Paper A4 · Scale 100% (not "Fit") · Margins "None" · Headers/Footers off</span>
  </div>

  <span style="color:#64748b;font-size:11px;margin-left:auto;font-family:monospace;">
    {{ $data['hbl_number'] ?: 'DRAFT' }} | {{ $shipment->file_no ?? '' }}
  </span>
</div>

@if(auth()->user()?->isSuperAdmin())
<div id="hblAlignPanel" class="hbl-align-panel" style="display:none;position:fixed;top:56px;right:16px;z-index:1100;width:300px;background:#0f172a;color:#f8fafc;border:1px solid #334155;border-radius:8px;padding:12px;box-shadow:0 10px 25px rgba(0,0,0,0.4);font-size:11px;">
    <div style="display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid #1e293b;padding-bottom:8px;margin-bottom:10px;">
        <strong style="color:#fde68a;font-size:12px;"><i class="fa fa-crosshairs"></i> HBL Alignment (Super Admin)</strong>
        <button type="button" onclick="toggleAlignPanel()" style="background:none;border:none;color:#94a3b8;cursor:pointer;font-size:14px;">&times;</button>
    </div>

    <div style="margin-bottom:8px;">
        <label style="display:block;color:#94a3b8;margin-bottom:3px;">Desk / Printer Preset Name</label>
        <input type="text" id="alignPresetName" placeholder="e.g. Main Laser / Dot-Matrix Desk 2" style="width:100%;height:28px;padding:0 8px;background:#1e293b;color:#fff;border:1px solid #334155;border-radius:4px;box-sizing:border-box;">
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:6px;margin-bottom:8px;">
        <div>
            <label style="display:block;color:#94a3b8;margin-bottom:2px;">Page X (mm)</label>
            <input type="number" step="0.5" id="alignOffsetX" value="0" oninput="onAlignInput()" style="width:100%;height:26px;padding:0 6px;background:#1e293b;color:#fff;border:1px solid #334155;border-radius:4px;box-sizing:border-box;">
        </div>
        <div>
            <label style="display:block;color:#94a3b8;margin-bottom:2px;">Page Y (mm)</label>
            <input type="number" step="0.5" id="alignOffsetY" value="0" oninput="onAlignInput()" style="width:100%;height:26px;padding:0 6px;background:#1e293b;color:#fff;border:1px solid #334155;border-radius:4px;box-sizing:border-box;">
        </div>
        <div>
            <label style="display:block;color:#94a3b8;margin-bottom:2px;">Scale (%)</label>
            <input type="number" step="0.5" id="alignScale" value="100" oninput="onAlignInput()" style="width:100%;height:26px;padding:0 6px;background:#1e293b;color:#fff;border:1px solid #334155;border-radius:4px;box-sizing:border-box;">
        </div>
    </div>

    <div style="border-top:1px solid #1e293b;padding-top:8px;margin-bottom:8px;">
        <div style="color:#94a3b8;margin-bottom:4px;">Selected Field: <strong id="alignSelectedFieldLabel" style="color:#38bdf8;">Click any field on B/L</strong></div>
        <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:6px;">
            <div>
                <label style="display:block;color:#94a3b8;margin-bottom:2px;">Field dX (px)</label>
                <input type="number" step="1" id="alignFieldDx" value="0" oninput="onFieldAlignInput()" style="width:100%;height:26px;padding:0 6px;background:#1e293b;color:#fff;border:1px solid #334155;border-radius:4px;box-sizing:border-box;">
            </div>
            <div>
                <label style="display:block;color:#94a3b8;margin-bottom:2px;">Field dY (px)</label>
                <input type="number" step="1" id="alignFieldDy" value="0" oninput="onFieldAlignInput()" style="width:100%;height:26px;padding:0 6px;background:#1e293b;color:#fff;border:1px solid #334155;border-radius:4px;box-sizing:border-box;">
            </div>
            <div>
                <label style="display:block;color:#94a3b8;margin-bottom:2px;">Font (px)</label>
                <input type="number" step="0.5" id="alignFieldFont" placeholder="auto" oninput="onFieldAlignInput()" style="width:100%;height:26px;padding:0 6px;background:#1e293b;color:#fff;border:1px solid #334155;border-radius:4px;box-sizing:border-box;">
            </div>
        </div>
    </div>

    <label style="display:flex;align-items:center;gap:6px;margin-bottom:10px;cursor:pointer;color:#cbd5e1;">
        <input type="checkbox" id="alignIsDefault"> Set as default preset for this template
    </label>

    <div style="display:flex;gap:6px;justify-content:space-between;">
        <button type="button" onclick="deleteAlignPreset()" id="deletePresetBtn" style="display:none;background:#7f1d1d;color:#fecaca;border:1px solid #991b1b;padding:5px 10px;border-radius:4px;cursor:pointer;">Delete</button>
        <button type="button" onclick="resetAlignDraft()" style="background:#1e293b;color:#cbd5e1;border:1px solid #334155;padding:5px 10px;border-radius:4px;cursor:pointer;">Reset</button>
        <button type="button" onclick="saveAlignPreset()" style="margin-left:auto;background:#2563eb;color:#fff;border:none;padding:5px 12px;border-radius:4px;font-weight:600;cursor:pointer;">Save Preset</button>
    </div>
</div>
@endif
@endif

<div class="page-wrapper" id="pageWrapper">
    <div id="hblCaseLayer" class="hbl-case-layer"></div>
    <div id="draftWatermark" class="draft-watermark" aria-hidden="true">DRAFT</div>
    @php
        $selectedTpl = request('template', $templates[0]['key'] ?? '');
    @endphp

    <!-- Template 1: Silk Container Lines -->
    <div id="tpl-silk_container" class="template-container {{ $selectedTpl === 'silk_container' || (request('pdf') && $selectedTpl === '') ? 'active' : '' }}">
        @include('ocean-export.hbl-templates.silk-container')
    </div>

    <!-- Template 2: NTG AIR -->
    <div id="tpl-ntg_air" class="template-container {{ $selectedTpl === 'ntg_air' ? 'active' : '' }}">
        @include('ocean-export.hbl-templates.ntg-air')
    </div>

    <!-- Template 3: United American Line -->
    <div id="tpl-united_american" class="template-container {{ $selectedTpl === 'united_american' ? 'active' : '' }}">
        @include('ocean-export.hbl-templates.united-american')
    </div>

    <!-- Template 4: Ocean Blue Express -->
    <div id="tpl-ocean_blue" class="template-container {{ $selectedTpl === 'ocean_blue' ? 'active' : '' }}">
        @include('ocean-export.hbl-templates.ocean-blue')
    </div>

    <!-- Template 5: Transamerica Logistics -->
    <div id="tpl-transamerica" class="template-container {{ $selectedTpl === 'transamerica' ? 'active' : '' }}">
        @include('ocean-export.hbl-templates.transamerica')
    </div>
</div>

<script>
function switchTemplate(key) {
    document.querySelectorAll('.template-container').forEach(el => el.classList.remove('active'));
    const activeEl = document.getElementById('tpl-' + key);
    if (activeEl) {
        activeEl.classList.add('active');
    }
    populatePresetDropdown(key);
    requestAnimationFrame(renderCaseControls);
}

function printCorporateStandard() {
    document.body.classList.remove('stationery-text-mode', 'draft-watermark-mode');
    document.body.classList.add('corporate-print-mode');
    setTimeout(() => {
        window.print();
    }, 60);
}

function printStationeryTextOnly() {
    document.body.classList.remove('corporate-print-mode', 'draft-watermark-mode');
    document.body.classList.add('stationery-text-mode');
    setTimeout(() => {
        window.print();
    }, 60);
}

// Shrink only the values that don't fit their box, so a long name or port is never cut off on paper.
// Runs right before printing (fonts then match the print), and is undone after printing.
function fitFieldsToBoxes() {
    getEditableFields(document.querySelector('.template-container.active')).forEach(el => {
        if (!(el.value || '').trim() || !el.offsetParent) return;
        const fits = () => el.tagName === 'INPUT'
            ? el.scrollWidth <= el.clientWidth + 1
            : el.scrollWidth <= el.clientWidth + 1 && el.scrollHeight <= el.clientHeight + 1;
        if (fits()) return;
        el.dataset.fitOrigFont = el.style.fontSize;
        let size = parseFloat(getComputedStyle(el).fontSize);
        while (!fits() && size > 6.5) {
            size -= 0.25;
            el.style.setProperty('font-size', size + 'px', 'important');
        }
    });
}

function restoreFittedFields() {
    document.querySelectorAll('[data-fit-orig-font]').forEach(el => {
        el.style.removeProperty('font-size');
        el.style.fontSize = el.dataset.fitOrigFont;
        delete el.dataset.fitOrigFont;
    });
}

window.addEventListener('beforeprint', fitFieldsToBoxes);

window.addEventListener('afterprint', () => {
    document.body.classList.remove('stationery-text-mode');
    document.body.classList.remove('corporate-print-mode');
    document.body.classList.remove('draft-watermark-mode');
    restoreFittedFields();
});

function downloadPlainTextDoc() {
    const data = @json($data);
    const fileNo = @json($shipment->file_no ?? '');
    const hblNo = data.hbl_number || 'BL-DRAFT';
    
    let txt = "========================================================================================\n";
    txt += "                      INTERNATIONAL OCEAN BILL OF LADING\n";
    txt += "                 MULTIMODAL TRANSPORT DOCUMENT / FIATA STANDARD\n";
    txt += "========================================================================================\n\n";
    txt += `B/L NUMBER:         ${(data.hbl_number || '').padEnd(25)} BOOKING NUMBER:    ${data.booking_number || ''}\n`;
    txt += `MBL NUMBER:         ${(data.mbl_number || '').padEnd(25)} FILE NUMBER:       ${fileNo}\n`;
    txt += `EXPORT REFERENCES:  ${(data.export_references || '').padEnd(25)} DATE OF ISSUE:     ${data.date_of_issue || ''}\n`;
    txt += `QUOTATION NO:       ${(data.quotation_no || '').padEnd(25)} S/CONTRACT NO:     ${data.sc_no || ''}\n`;
    txt += `L/C NUMBER:         ${(data.lc_no || '').padEnd(25)} P.O. NUMBER:       ${data.po_no || ''}\n`;
    txt += `----------------------------------------------------------------------------------------\n`;
    txt += `SHIPPER / EXPORTER:\n${data.shipper || 'N/A'}\n\n`;
    txt += `CONSIGNEE:\n${data.consignee || 'TO ORDER'}\n\n`;
    txt += `NOTIFY PARTY:\n${data.notify_party || 'SAME AS CONSIGNEE'}\n\n`;
    txt += `DELIVERY / DESTINATION AGENT:\n${data.delivery_agent || 'N/A'}\n\n`;
    txt += `FORWARDING / ISSUING AGENT:\n${data.forwarding_agent || 'N/A'}\n`;
    txt += `----------------------------------------------------------------------------------------\n`;
    txt += `TRANSPORT & ROUTING PARTICULARS:\n`;
    txt += `PRE-CARRIAGE BY:       ${data.pre_carriage_by || 'DIRECT'}\n`;
    txt += `PLACE OF RECEIPT:      ${data.place_of_receipt || ''}\n`;
    txt += `OCEAN VESSEL & VOYAGE: ${(data.vessel || '') + (data.voyage ? ' / ' + data.voyage : '')}\n`;
    txt += `PORT OF LOADING (POL): ${data.port_of_loading || ''}\n`;
    txt += `PORT OF DISCHARGE(POD):${data.port_of_discharge || ''}\n`;
    txt += `PLACE OF DELIVERY:     ${data.place_of_delivery || ''}\n`;
    txt += `FINAL DESTINATION:     ${data.final_destination || ''}\n`;
    txt += `SERVICE TERM:          ${data.service_term || 'FCL/FCL (CY/CY)'}\n`;
    txt += `MOVEMENT / CARGO TYPE: ${data.ship_mode || 'FCL'} / ${data.cargo_type || 'GENERAL CARGO'}\n`;
    txt += `INCOTERMS:             ${data.incoterms || 'CIF'}\n`;
    txt += `----------------------------------------------------------------------------------------\n`;
    txt += `CARGO PARTICULARS:\n\n`;
    txt += `CONTAINER(S) & SEALS:\n${data.container_numbers || (data.marks_numbers ? data.marks_numbers.split('\n')[0] : 'N/A')}\n\n`;
    txt += `MARKS & NUMBERS:\n${data.marks_numbers || 'N/A'}\n\n`;
    txt += `NO. & KIND OF PACKAGES: ${data.no_of_packages || ''}\n\n`;
    txt += `DESCRIPTION OF GOODS & PACKAGES:\n${data.description || ''}\n\n`;
    txt += `TOTAL GROSS WEIGHT:     ${data.gross_weight || ''}\n`;
    txt += `TOTAL MEASUREMENT:      ${data.measurement || ''}\n`;
    txt += `----------------------------------------------------------------------------------------\n`;
    txt += `FREIGHT & EXECUTION PARTICULARS:\n`;
    txt += `FREIGHT & CHARGES:      ${data.freight_charges || 'AS ARRANGED'}\n`;
    txt += `FREIGHT TERMS:          ${data.prepaid_amount || data.collect_amount || 'FREIGHT PREPAID'}\n`;
    txt += `FREIGHT PAYABLE AT:     ${data.freight_payable_at || 'ORIGIN'}\n`;
    txt += `CURRENCY:               ${data.currency || 'USD'}\n`;
    txt += `SHIPPED ON BOARD DATE:  ${data.on_board_date || data.date_of_issue || ''}\n`;
    txt += `NO. OF ORIGINAL B/Ls:   THREE (3) ORIGINALS\n`;
    txt += `PLACE & DATE OF ISSUE:  ${data.place_of_receipt || ''} | ${data.date_of_issue || ''}\n\n`;
    txt += `SPECIAL REMARKS & INSTRUCTIONS:\n${data.hbl_remark || 'CLEAN ON BOARD'}\n`;
    txt += `========================================================================================\n`;
    txt += `SIGNATURE / CARRIER ENDORSEMENT:\n`;
    txt += `SIGNED FOR AND ON BEHALF OF THE CARRIER / ISSUING AGENT:\n`;
    txt += `${(data.forwarding_agent ? data.forwarding_agent.split('\n')[0] : 'AUTHORIZED ISSUING AGENT')}\n`;
    txt += `========================================================================================\n`;

    const blob = new Blob([txt], { type: 'text/plain;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `BL_${hblNo.replace(/[^a-zA-Z0-9_-]/g, '_')}_INFO.txt`;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
}

function toTitleCase(str) {
    return str.toLowerCase().replace(/(^|[\s\-\/\(\)])([a-z])/g, (_, sep, ch) => sep + ch.toUpperCase());
}

function transformFieldCase(el, mode) {
    if (!el) return;
    if (el.dataset.origCaseVal === undefined) {
        el.dataset.origCaseVal = el.value;
    }
    const start = el.selectionStart;
    const end = el.selectionEnd;
    const isFocused = document.activeElement === el;

    if (mode === 'upper') {
        el.value = el.value.toUpperCase();
    } else if (mode === 'lower') {
        el.value = el.value.toLowerCase();
    } else if (mode === 'title') {
        el.value = toTitleCase(el.value);
    } else if (mode === 'reset') {
        el.value = el.dataset.origCaseVal;
    }

    el.dispatchEvent(new Event('input', { bubbles: true }));
    if (isFocused && typeof start === 'number' && typeof end === 'number') {
        try { el.setSelectionRange(start, end); } catch (_) {}
    }
}

function getEditableFields(container) {
    if (!container) return [];
    return Array.from(container.querySelectorAll('input.hbl-field, textarea.hbl-field, input.corp-input, textarea.corp-textarea'));
}

function applyCaseToAll(mode) {
    const activeContainer = document.querySelector('.template-container.active');
    getEditableFields(activeContainer).forEach(el => transformFieldCase(el, mode));
}

function toggleCaseButtons() {
    const layer = document.getElementById('hblCaseLayer');
    const btn = document.getElementById('toggleCaseBtnsBtn');
    if (!layer || !btn) return;
    const isHidden = layer.classList.toggle('hidden');
    btn.querySelector('span').textContent = isHidden ? 'Buttons: OFF' : 'Buttons: ON';
}

function renderCaseControls() {
    const layer = document.getElementById('hblCaseLayer');
    const wrapper = document.getElementById('pageWrapper');
    const activeContainer = document.querySelector('.template-container.active');
    if (!layer || !wrapper || !activeContainer) return;

    layer.innerHTML = '';
    const wr = wrapper.getBoundingClientRect();
    const fields = getEditableFields(activeContainer);

    fields.forEach(el => {
        if (el.dataset.origCaseVal === undefined) {
            el.dataset.origCaseVal = el.value;
        }
        const rect = el.getBoundingClientRect();
        if (rect.width === 0 && rect.height === 0) return;

        const ctrl = document.createElement('div');
        ctrl.className = 'hbl-case-ctrl';
        ctrl.style.top = (rect.top - wr.top) + 'px';
        ctrl.style.left = (rect.right - wr.left) + 'px';

        const buttons = [
            { mode: 'upper', label: 'AA', title: 'UPPERCASE' },
            { mode: 'lower', label: 'aa', title: 'lowercase' },
            { mode: 'title', label: 'Aa', title: 'Title Case' },
            { mode: 'reset', label: '↺', title: 'Reset original casing', cls: 'is-reset' },
        ];

        buttons.forEach(cfg => {
            const b = document.createElement('button');
            b.type = 'button';
            b.textContent = cfg.label;
            b.title = cfg.title;
            if (cfg.cls) b.className = cfg.cls;
            b.addEventListener('mousedown', e => e.preventDefault());
            b.addEventListener('click', e => {
                e.stopPropagation();
                transformFieldCase(el, cfg.mode);
            });
            ctrl.appendChild(b);
        });

        if (!el.dataset.caseBound) {
            el.dataset.caseBound = '1';
            el.addEventListener('focus', () => el._caseCtrl && el._caseCtrl.classList.add('active'));
            el.addEventListener('blur', () => el._caseCtrl && el._caseCtrl.classList.remove('active'));
            el.addEventListener('mouseenter', () => el._caseCtrl && el._caseCtrl.classList.add('active'));
            el.addEventListener('mouseleave', () => {
                if (document.activeElement !== el && el._caseCtrl) {
                    el._caseCtrl.classList.remove('active');
                }
            });
        }
        el._caseCtrl = ctrl;
        layer.appendChild(ctrl);
    });
}

let HBL_PRESETS = @json($hblPresets ?? []);
const SHIPMENT_COMPANY_ID = @json($shipment->company_id ?? null);
const IS_SUPER_ADMIN = @json((bool) (auth()->user()?->isSuperAdmin()));
let currentAlignState = { id: null, offset_x_mm: 0, offset_y_mm: 0, scale_pct: 100, field_offsets: {} };
let selectedAlignFieldEl = null;

function getActiveTemplateKey() {
    const sel = document.getElementById('templateSelect');
    return sel ? sel.value : @json($selectedTpl ?: ($templates[0]['key'] ?? 'silk_container'));
}

function populatePresetDropdown(templateKey) {
    const sel = document.getElementById('presetSelect');
    const matching = HBL_PRESETS.filter(p => p.template_key === templateKey);
    if (!sel) {
        // No desk selector in the toolbar: still apply the template's default calibration
        const def = matching.find(p => p.is_default);
        applySelectedPreset(def ? String(def.id) : '');
        return;
    }
    sel.innerHTML = '<option value="">Default Alignment</option>';
    let defaultId = '';
    matching.forEach(p => {
        const opt = document.createElement('option');
        opt.value = String(p.id);
        opt.textContent = p.preset_name + (p.is_default ? ' (Default)' : '');
        sel.appendChild(opt);
        if (p.is_default && !defaultId) defaultId = String(p.id);
    });
    sel.value = defaultId;
    applySelectedPreset(defaultId);
}

function applySelectedPreset(presetId) {
    const preset = HBL_PRESETS.find(p => String(p.id) === String(presetId));
    if (preset) {
        currentAlignState = {
            id: preset.id,
            preset_name: preset.preset_name,
            offset_x_mm: Number(preset.offset_x_mm || 0),
            offset_y_mm: Number(preset.offset_y_mm || 0),
            scale_pct: Number(preset.scale_pct || 100),
            field_offsets: JSON.parse(JSON.stringify(preset.field_offsets || {})),
            is_default: !!preset.is_default,
        };
    } else {
        currentAlignState = { id: null, preset_name: '', offset_x_mm: 0, offset_y_mm: 0, scale_pct: 100, field_offsets: {}, is_default: false };
    }
    applyCalibrationTransform();
    syncAlignPanelInputs();
}

function applyCalibrationTransform() {
    const activeContainer = document.querySelector('.template-container.active');
    if (!activeContainer) return;
    const sheet = Array.from(activeContainer.children).find(el => el.tagName !== 'STYLE' && el.tagName !== 'SCRIPT');
    if (sheet) {
        const scale = (currentAlignState.scale_pct || 100) / 100;
        const x = currentAlignState.offset_x_mm || 0;
        const y = currentAlignState.offset_y_mm || 0;
        if (x !== 0 || y !== 0 || scale !== 1) {
            sheet.style.transformOrigin = 'top left';
            sheet.style.transform = `translate(${x}mm, ${y}mm) scale(${scale})`;
        } else {
            sheet.style.transform = '';
            sheet.style.transformOrigin = '';
        }
    }

    const fieldOffsets = currentAlignState.field_offsets || {};
    getEditableFields(activeContainer).forEach(el => {
        const fid = el.id;
        if (fid && fieldOffsets[fid]) {
            const fo = fieldOffsets[fid];
            const dx = Number(fo.dx || 0);
            const dy = Number(fo.dy || 0);
            el.style.transform = (dx || dy) ? `translate(${dx}px, ${dy}px)` : '';
            el.style.fontSize = fo.fontSize ? `${fo.fontSize}px` : '';
        } else {
            el.style.transform = '';
            el.style.fontSize = '';
        }
    });
    requestAnimationFrame(renderCaseControls);
}

function syncAlignPanelInputs() {
    if (!IS_SUPER_ADMIN) return;
    const nameEl = document.getElementById('alignPresetName');
    const ox = document.getElementById('alignOffsetX');
    const oy = document.getElementById('alignOffsetY');
    const sc = document.getElementById('alignScale');
    const defEl = document.getElementById('alignIsDefault');
    const delBtn = document.getElementById('deletePresetBtn');
    if (!nameEl) return;
    nameEl.value = currentAlignState.preset_name || '';
    ox.value = currentAlignState.offset_x_mm ?? 0;
    oy.value = currentAlignState.offset_y_mm ?? 0;
    sc.value = currentAlignState.scale_pct ?? 100;
    defEl.checked = !!currentAlignState.is_default;
    delBtn.style.display = currentAlignState.id ? 'inline-block' : 'none';
}

function toggleAlignPanel() {
    if (!IS_SUPER_ADMIN) return;
    const panel = document.getElementById('hblAlignPanel');
    if (!panel) return;
    const opening = panel.style.display === 'none';
    panel.style.display = opening ? 'block' : 'none';
    if (opening) {
        bindFieldSelectionForAlign();
        syncAlignPanelInputs();
    }
}

function bindFieldSelectionForAlign() {
    if (!IS_SUPER_ADMIN) return;
    document.querySelectorAll('.template-container').forEach(c => {
        getEditableFields(c).forEach(el => {
            if (el.dataset.alignBound) return;
            el.dataset.alignBound = '1';
            el.addEventListener('focus', () => {
                selectedAlignFieldEl = el;
                const lbl = document.getElementById('alignSelectedFieldLabel');
                if (lbl) lbl.textContent = el.id || el.name || 'Unnamed field';
                const fo = (currentAlignState.field_offsets || {})[el.id] || {};
                const dxEl = document.getElementById('alignFieldDx');
                const dyEl = document.getElementById('alignFieldDy');
                const fEl = document.getElementById('alignFieldFont');
                if (dxEl) dxEl.value = fo.dx ?? 0;
                if (dyEl) dyEl.value = fo.dy ?? 0;
                if (fEl) fEl.value = fo.fontSize ?? '';
            });
        });
    });
}

function onAlignInput() {
    if (!IS_SUPER_ADMIN) return;
    currentAlignState.offset_x_mm = parseFloat(document.getElementById('alignOffsetX').value) || 0;
    currentAlignState.offset_y_mm = parseFloat(document.getElementById('alignOffsetY').value) || 0;
    currentAlignState.scale_pct = parseFloat(document.getElementById('alignScale').value) || 100;
    applyCalibrationTransform();
}

function onFieldAlignInput() {
    if (!IS_SUPER_ADMIN || !selectedAlignFieldEl || !selectedAlignFieldEl.id) return;
    const fid = selectedAlignFieldEl.id;
    currentAlignState.field_offsets = currentAlignState.field_offsets || {};
    currentAlignState.field_offsets[fid] = {
        dx: parseFloat(document.getElementById('alignFieldDx').value) || 0,
        dy: parseFloat(document.getElementById('alignFieldDy').value) || 0,
        fontSize: document.getElementById('alignFieldFont').value ? parseFloat(document.getElementById('alignFieldFont').value) : null,
    };
    applyCalibrationTransform();
}

function resetAlignDraft() {
    if (!IS_SUPER_ADMIN) return;
    currentAlignState = { id: currentAlignState.id, preset_name: document.getElementById('alignPresetName').value, offset_x_mm: 0, offset_y_mm: 0, scale_pct: 100, field_offsets: {}, is_default: false };
    applyCalibrationTransform();
    syncAlignPanelInputs();
}

async function saveAlignPreset() {
    if (!IS_SUPER_ADMIN) return;
    const presetName = (document.getElementById('alignPresetName').value || '').trim();
    if (!presetName) { alert('Please enter a Desk / Printer Preset Name.'); return; }
    const res = await fetch('/super-admin/hbl-alignment', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}',
            'Accept': 'application/json',
        },
        body: JSON.stringify({
            id: currentAlignState.id,
            company_id: SHIPMENT_COMPANY_ID,
            template_key: getActiveTemplateKey(),
            preset_name: presetName,
            offset_x_mm: currentAlignState.offset_x_mm,
            offset_y_mm: currentAlignState.offset_y_mm,
            scale_pct: currentAlignState.scale_pct,
            field_offsets: currentAlignState.field_offsets,
            is_default: document.getElementById('alignIsDefault').checked,
        }),
    });
    const data = await res.json();
    if (res.ok && data.success) {
        if (data.preset.is_default) {
            HBL_PRESETS.forEach(p => { if (p.template_key === data.preset.template_key) p.is_default = false; });
        }
        const idx = HBL_PRESETS.findIndex(p => p.id === data.preset.id);
        if (idx >= 0) HBL_PRESETS[idx] = data.preset;
        else HBL_PRESETS.push(data.preset);
        populatePresetDropdown(getActiveTemplateKey());
        const presetSel = document.getElementById('presetSelect');
        if (presetSel) presetSel.value = String(data.preset.id);
        applySelectedPreset(String(data.preset.id));
        alert('Alignment preset saved.');
    } else {
        alert(data.message || 'Failed to save alignment preset.');
    }
}

async function deleteAlignPreset() {
    if (!IS_SUPER_ADMIN || !currentAlignState.id) return;
    if (!confirm('Delete this alignment preset?')) return;
    const res = await fetch('/super-admin/hbl-alignment/' + currentAlignState.id, {
        method: 'DELETE',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}',
            'Accept': 'application/json',
        },
    });
    if (res.ok) {
        HBL_PRESETS = HBL_PRESETS.filter(p => p.id !== currentAlignState.id);
        populatePresetDropdown(getActiveTemplateKey());
    }
}

window.addEventListener('resize', () => {
    requestAnimationFrame(renderCaseControls);
});

function notifyParentTemplateFields() {
    if (window.parent === window) return;
    const activeContainer = document.querySelector('.template-container.active');
    if (!activeContainer) return;
    const fields = getEditableFields(activeContainer)
        .filter(el => !!el.id)
        .map(el => ({ id: el.id, label: el.id.replace(/[_-]+/g, ' ').replace(/\b\w/g, c => c.toUpperCase()) }));
    window.parent.postMessage({ type: 'hbl-align-fields', fields }, window.location.origin);
}

window.applyAlignPreview = function({ templateKey, offsetX, offsetY, scalePct, fieldOffsets }) {
    if (templateKey) {
        document.querySelectorAll('.template-container').forEach(el => el.classList.remove('active'));
        const activeEl = document.getElementById('tpl-' + templateKey);
        if (activeEl) activeEl.classList.add('active');
        notifyParentTemplateFields();
    }
    currentAlignState = {
        ...currentAlignState,
        offset_x_mm: Number(offsetX || 0),
        offset_y_mm: Number(offsetY || 0),
        scale_pct: Number(scalePct || 100),
        field_offsets: fieldOffsets ? JSON.parse(JSON.stringify(fieldOffsets)) : (currentAlignState.field_offsets || {}),
    };
    applyCalibrationTransform();
};

window.addEventListener('message', (event) => {
    if (event.origin !== window.location.origin || !event.data || event.data.type !== 'hbl-align-preview') return;
    window.applyAlignPreview(event.data);
});

document.addEventListener('DOMContentLoaded', () => {
    const initialTpl = document.getElementById('templateSelect')?.value || @json(request('template', $templates[0]['key'] ?? 'silk_container'));
    switchTemplate(initialTpl);
    notifyParentTemplateFields();
    if (window.parent !== window) {
        document.querySelectorAll('.template-container').forEach(c => {
            getEditableFields(c).forEach(el => {
                if (!el.id) return;
                el.addEventListener('focus', () => {
                    window.parent.postMessage({ type: 'hbl-align-field-selected', fieldId: el.id }, window.location.origin);
                });
            });
        });
    }
});
</script>
</body>
</html>
