<x-layout>
    @push('styles')
    <style>
        /* ================= EDI TRANSMISSION CENTER - PAGE SCOPED UI ================= */
        .edi-hub { padding: 8px 12px 24px; background: #eef1f5; min-height: calc(100vh - 50px); font-family: 'Inter', 'Open Sans', sans-serif; }
        .edi-hub *, .edi-hub *::before, .edi-hub *::after { box-sizing: border-box; }

        /* ---------- Breadcrumb bar ---------- */
        .edi-bar { background: #fff; border: 1px solid #e9ebec; border-radius: 4px; padding: 7px 14px; margin-bottom: 8px; }
        .edi-crumbs { list-style: none; padding: 0; margin: 0; display: flex; align-items: center; flex-wrap: wrap; }
        .edi-crumbs li { display: inline-flex; align-items: center; font-size: 11px; color: #64748b; }
        .edi-crumbs li a { color: #337ab7; text-decoration: none; font-weight: 500; }
        .edi-crumbs li a:hover { color: #1d4ed8; text-decoration: underline; }
        .edi-crumbs li i.fa { margin: 0 7px; font-size: 9px; color: #94a3b8; }
        .edi-crumbs li > span { color: #334155; font-weight: 700; }

        /* ---------- Hero banner ---------- */
        .edi-hero { position: relative; overflow: hidden; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px; background: linear-gradient(120deg, #1e293b 0%, #0f172a 100%); border: 1px solid #0f172a; border-radius: 5px; padding: 14px 18px; margin-bottom: 10px; box-shadow: 0 6px 18px -10px rgba(15, 23, 42, 0.6); }
        .edi-hero::after { content: ''; position: absolute; right: -50px; top: -70px; width: 190px; height: 190px; border-radius: 50%; background: radial-gradient(circle, rgba(56, 189, 248, 0.18), transparent 65%); pointer-events: none; }
        .edi-hero-main { display: flex; align-items: flex-start; gap: 12px; position: relative; z-index: 1; min-width: 0; }
        .edi-hero-icon { width: 38px; height: 38px; flex-shrink: 0; display: inline-flex; align-items: center; justify-content: center; border-radius: 6px; background: rgba(56, 189, 248, 0.15); border: 1px solid rgba(56, 189, 248, 0.35); color: #38bdf8; font-size: 16px; }
        .edi-hero-title { font-size: 15px; font-weight: 800; letter-spacing: 0.6px; color: #fff; margin: 0; line-height: 1.25; }
        .edi-hero-sub { margin: 4px 0 0; color: #94a3b8; font-size: 10.5px; line-height: 1.55; max-width: 760px; }
        .edi-hero-actions { display: flex; align-items: center; flex-wrap: wrap; gap: 7px; position: relative; z-index: 1; }

        /* ---------- Buttons ---------- */
        .edi-btn { display: inline-flex; align-items: center; justify-content: center; gap: 5px; padding: 5px 10px; min-height: 24px; border-radius: 3px; border: 1px solid transparent; font-size: 10px; font-weight: 600; line-height: 1.2; white-space: nowrap; cursor: pointer; text-decoration: none; transition: background 0.15s ease, border-color 0.15s ease, color 0.15s ease, box-shadow 0.15s ease; }
        .edi-btn i.fa { font-size: 10px; line-height: 1; }
        .edi-btn:hover { box-shadow: 0 3px 8px rgba(15, 23, 42, 0.14); }
        .edi-btn:active { box-shadow: none; }
        .edi-btn-lg { padding: 7px 13px; min-height: 30px; font-size: 10.5px; border-radius: 4px; gap: 6px; }

        .edi-btn-primary { background: #2563eb; border-color: #1d4ed8; color: #fff; }
        .edi-btn-primary:hover { background: #1d4ed8; color: #fff; }
        .edi-btn-sky { background: #0284c7; border-color: #0369a1; color: #fff; }
        .edi-btn-sky:hover { background: #0369a1; color: #fff; }
        .edi-btn-teal { background: #0f766e; border-color: #115e59; color: #fff; }
        .edi-btn-teal:hover { background: #115e59; color: #fff; }
        .edi-btn-green { background: #047857; border-color: #065f46; color: #fff; }
        .edi-btn-green:hover { background: #065f46; color: #fff; }
        .edi-btn-purple { background: #7c3aed; border-color: #6d28d9; color: #fff; }
        .edi-btn-purple:hover { background: #6d28d9; color: #fff; }
        .edi-btn-blue-soft { background: #eff6ff; border-color: #bfdbfe; color: #1d4ed8; }
        .edi-btn-blue-soft:hover { background: #dbeafe; border-color: #93c5fd; color: #1e40af; }
        .edi-btn-green-soft { background: #f0fdf4; border-color: #bbf7d0; color: #166534; }
        .edi-btn-green-soft:hover { background: #dcfce7; border-color: #86efac; color: #14532d; }
        .edi-btn-amber-soft { background: #fff7ed; border-color: #fed7aa; color: #c2410c; }
        .edi-btn-amber-soft:hover { background: #ffedd5; border-color: #fdba74; color: #9a3412; }
        .edi-btn-slate { background: #334155; border-color: #475569; color: #f8fafc; }
        .edi-btn-slate:hover { background: #475569; border-color: #64748b; color: #fff; }
        .edi-btn-ghost { background: #fff; border-color: #cbd5e1; color: #334155; }
        .edi-btn-ghost:hover { background: #f8fafc; border-color: #94a3b8; color: #0f172a; }

        /* ---------- Format cards strip ---------- */
        .edi-formats { display: grid; grid-template-columns: repeat(auto-fit, minmax(215px, 1fr)); gap: 8px; margin-bottom: 10px; }
        .edi-format { display: flex; align-items: center; gap: 10px; background: #fff; border: 1px solid #e2e8f0; border-left-width: 3px; border-radius: 4px; padding: 9px 12px; box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04); transition: box-shadow 0.15s ease, transform 0.15s ease; }
        .edi-format:hover { box-shadow: 0 4px 12px -4px rgba(15, 23, 42, 0.18); transform: translateY(-1px); }
        .edi-format-icon { width: 28px; height: 28px; flex-shrink: 0; display: inline-flex; align-items: center; justify-content: center; border-radius: 4px; font-size: 12px; }
        .edi-format-code { font-size: 9.5px; font-weight: 700; letter-spacing: 0.045em; text-transform: uppercase; line-height: 1.3; }
        .edi-format-name { font-size: 11px; font-weight: 600; color: #1e293b; line-height: 1.3; margin-top: 1px; }
        .edi-format-desc { font-size: 9.5px; color: #64748b; line-height: 1.35; margin-top: 2px; }
        .edi-fmt-blue { border-left-color: #2563eb; }
        .edi-fmt-blue .edi-format-icon { background: #eff6ff; color: #2563eb; }
        .edi-fmt-blue .edi-format-code { color: #2563eb; }
        .edi-fmt-green { border-left-color: #059669; }
        .edi-fmt-green .edi-format-icon { background: #ecfdf5; color: #059669; }
        .edi-fmt-green .edi-format-code { color: #059669; }
        .edi-fmt-sky { border-left-color: #0284c7; }
        .edi-fmt-sky .edi-format-icon { background: #f0f9ff; color: #0284c7; }
        .edi-fmt-sky .edi-format-code { color: #0284c7; }
        .edi-fmt-purple { border-left-color: #7c3aed; }
        .edi-fmt-purple .edi-format-icon { background: #f5f3ff; color: #7c3aed; }
        .edi-fmt-purple .edi-format-code { color: #7c3aed; }

        /* ---------- Tabs ---------- */
        .edi-tabs { display: flex; align-items: stretch; gap: 3px; background: #fff; border: 1px solid #e2e8f0; border-radius: 4px; padding: 4px; margin-bottom: 10px; overflow-x: auto; }
        .edi-tab { display: inline-flex; align-items: center; gap: 7px; padding: 8px 13px; background: none; border: none; border-bottom: 2px solid transparent; border-radius: 3px 3px 0 0; font-size: 11px; font-weight: 600; color: #64748b; cursor: pointer; white-space: nowrap; transition: background 0.15s ease, color 0.15s ease; }
        .edi-tab:hover { background: #f8fafc; color: #334155; }
        .edi-tab i.fa { font-size: 11px; }
        .edi-tab .pill { font-size: 9.5px; font-weight: 700; padding: 1px 7px; border-radius: 10px; background: #f1f5f9; color: #475569; border: 1px solid #e2e8f0; }
        .edi-tab.is-active.is-ocean { color: #2563eb; border-bottom-color: #2563eb; background: #eff6ff; }
        .edi-tab.is-active.is-ocean .pill { background: #dbeafe; color: #1d4ed8; border-color: #bfdbfe; }
        .edi-tab.is-active.is-air { color: #0284c7; border-bottom-color: #0284c7; background: #f0f9ff; }
        .edi-tab.is-active.is-air .pill { background: #e0f2fe; color: #0369a1; border-color: #bae6fd; }
        .edi-tab.is-active.is-history { color: #059669; border-bottom-color: #059669; background: #ecfdf5; }
        .edi-tab.is-active.is-history .pill { background: #d1fae5; color: #047857; border-color: #a7f3d0; }

        /* ---------- Table cards ---------- */
        .edi-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 4px; overflow: hidden; box-shadow: 0 1px 2px rgba(15, 23, 42, 0.05); }
        .edi-scroll { overflow-x: auto; }
        .edi-table { width: 100%; border-collapse: collapse; font-size: 11px; }
        .edi-table thead th { background: #f8fafc; color: #64748b; font-size: 9.5px; font-weight: 700; letter-spacing: 0.05em; text-transform: uppercase; padding: 9px 12px; border-bottom: 1px solid #cbd5e1; text-align: left; white-space: nowrap; }
        .edi-table tbody td { padding: 8px 12px; border-bottom: 1px solid #f1f5f9; color: #334155; vertical-align: middle; }
        .edi-table tbody tr:last-child td { border-bottom: none; }
        .edi-table tbody tr:hover td { background: #f8fafc; }
        .edi-file { font-weight: 700; color: #2563eb; text-decoration: none; font-size: 11px; }
        .edi-file:hover { text-decoration: underline; color: #1d4ed8; }
        .edi-file.air { color: #0284c7; }
        .edi-file.air:hover { color: #0369a1; }
        .edi-sub { font-size: 9.5px; color: #94a3b8; margin-top: 2px; line-height: 1.3; }
        .edi-strong { font-weight: 600; color: #334155; }
        .edi-muted { color: #64748b; }
        .edi-route { display: inline-flex; align-items: center; gap: 6px; color: #475569; }
        .edi-route i.fa { font-size: 9px; color: #94a3b8; }
        .edi-tag { display: inline-block; background: #f1f5f9; border: 1px solid #e2e8f0; color: #334155; padding: 2px 8px; border-radius: 10px; font-weight: 700; font-size: 9.5px; white-space: nowrap; }
        .edi-code { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 10px; color: #334155; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 3px; padding: 1px 5px; }
        .edi-actions { display: flex; align-items: center; flex-wrap: wrap; gap: 5px; justify-content: flex-end; }
        .edi-status { display: inline-block; padding: 2px 9px; border-radius: 10px; font-size: 9.5px; font-weight: 700; letter-spacing: 0.02em; white-space: nowrap; }
        .edi-clip { max-width: 240px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; display: block; }
        .edi-empty { text-align: center; padding: 34px 16px; color: #94a3b8; }
        .edi-empty i.fa { font-size: 22px; display: block; margin-bottom: 8px; color: #cbd5e1; }
        .edi-empty span { font-size: 11px; }
        .edi-pager { padding: 8px 12px; border-top: 1px solid #e2e8f0; background: #f8fafc; }

        /* ---------- Modals ---------- */
        .edi-modal { position: fixed; inset: 0; z-index: 99999; display: flex; align-items: center; justify-content: center; padding: 16px; background: rgba(15, 23, 42, 0.6); }
        .edi-modal-card { width: 100%; max-height: 90vh; display: flex; flex-direction: column; background: #fff; border-radius: 6px; overflow: hidden; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.35); }
        .edi-modal-card.w-640 { max-width: 640px; }
        .edi-modal-card.w-850 { max-width: 850px; }
        .edi-modal-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; background: #1e293b; color: #fff; padding: 11px 16px; }
        .edi-modal-title { display: flex; align-items: center; gap: 8px; font-size: 11.5px; font-weight: 700; letter-spacing: 0.3px; }
        .edi-modal-title i.fa { color: #38bdf8; }
        .edi-modal-x { background: none; border: none; color: #94a3b8; font-size: 20px; line-height: 1; cursor: pointer; padding: 0 2px; }
        .edi-modal-x:hover { color: #fff; }
        .edi-modal-body { padding: 14px 16px; overflow-y: auto; }
        .edi-modal-foot { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 10px 16px; background: #f8fafc; border-top: 1px solid #e2e8f0; }
        .edi-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px 12px; }
        .edi-field label { display: block; font-size: 10.5px; font-weight: 600; color: #334155; margin-bottom: 4px; }
        .edi-input, .edi-select { width: 100%; height: 28px; padding: 3px 8px; border: 1px solid #cbd5e1; border-radius: 3px; background: #fff; color: #1e293b; font-size: 11px; font-family: inherit; transition: border-color 0.15s ease, box-shadow 0.15s ease; }
        .edi-input:focus, .edi-select:focus { outline: none; border-color: #3b82f6; box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.15); }
        .edi-span2 { grid-column: span 2; }
        .edi-note { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 4px; padding: 8px 10px; font-size: 10.5px; color: #475569; line-height: 1.5; }
        .edi-check { display: inline-flex; align-items: center; gap: 6px; font-size: 10.5px; color: #334155; cursor: pointer; }
        .edi-meta { display: flex; flex-wrap: wrap; gap: 6px 16px; background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 4px; padding: 8px 12px; font-size: 10.5px; color: #166534; margin-bottom: 12px; }
        .edi-meta strong { font-weight: 700; }
        .edi-loading { text-align: center; padding: 38px; color: #64748b; }
        .edi-loading i.fa { font-size: 26px; color: #2563eb; }
        .edi-loading p { margin: 10px 0 0; font-size: 11px; }
        .edi-pre { background: #0f172a; color: #38bdf8; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, 'Courier New', monospace; font-size: 11px; line-height: 1.55; padding: 14px; border-radius: 5px; border: 1px solid #1e293b; max-height: 380px; overflow: auto; white-space: pre-wrap; word-break: break-all; margin: 0; }

        @media (max-width: 720px) {
            .edi-hub { padding: 8px 8px 20px; }
            .edi-hero { padding: 12px 14px; }
            .edi-hero-actions { width: 100%; }
            .edi-grid { grid-template-columns: 1fr; }
            .edi-span2 { grid-column: auto; }
            .edi-modal-foot { flex-direction: column-reverse; align-items: stretch; }
        }
        @media print {
            .edi-bar, .edi-hero-actions, .edi-tabs, .edi-pager { display: none !important; }
            .edi-hub { background: #fff; padding: 0; }
        }
    </style>
    @endpush

    <div class="page-content edi-hub" x-data="ediHubModule()">
        <!-- Breadcrumbs -->
        <div class="edi-bar">
            <ul class="edi-crumbs">
                <li><i class="fa fa-home"></i> <a href="/">Home</a> <i class="fa fa-angle-right"></i></li>
                <li><a href="javascript:void(0);">Operations</a> <i class="fa fa-angle-right"></i></li>
                <li><span>EDI Transmission Center</span></li>
            </ul>
        </div>

        <!-- Header / Banner -->
        <div class="edi-hero">
            <div class="edi-hero-main">
                <span class="edi-hero-icon"><i class="fa fa-exchange"></i></span>
                <div>
                    <h1 class="edi-hero-title">EDI TRANSMISSION CENTER</h1>
                    <p class="edi-hero-sub">
                        Electronic Data Interchange engine for ocean carriers (UN/EDIFACT D96A IFTMIN &amp; D16A VERMAS SOLAS VGM) and air carriers (IATA Cargo-IMP e-AWB FWB/16 &amp; FHL/4).
                    </p>
                </div>
            </div>
            <div class="edi-hero-actions">
                <button type="button" @click="showConnectionModal = true" class="edi-btn edi-btn-lg"
                        style="background: {{ ($activeConnection && !$activeConnection->sandbox_mode && $activeConnection->endpoint_url) ? '#065f46' : '#78350f' }}; color: #fff; border-color: rgba(255,255,255,0.22);">
                    <i class="fa fa-plug"></i>
                    @if($activeConnection && !$activeConnection->sandbox_mode && $activeConnection->endpoint_url)
                        API Live ({{ strtoupper($activeConnection->provider) }})
                    @else
                        API Aggregator (Sandbox)
                    @endif
                </button>
                <a href="{{ route('ocean-export.index') }}" class="edi-btn edi-btn-lg edi-btn-slate">
                    <i class="fa fa-ship"></i> Ocean Export List
                </a>
                <a href="{{ route('air-export.index') }}" class="edi-btn edi-btn-lg edi-btn-slate">
                    <i class="fa fa-plane"></i> Air Export List
                </a>
            </div>
        </div>

        <!-- Format Badges & Info Strip -->
        <div class="edi-formats">
            <div class="edi-format edi-fmt-blue">
                <span class="edi-format-icon"><i class="fa fa-ship"></i></span>
                <div>
                    <div class="edi-format-code">UN/EDIFACT IFTMIN</div>
                    <div class="edi-format-name">Shipping Instructions (D96A)</div>
                    <div class="edi-format-desc">Electronic Booking &amp; B/L SI data for shipping lines.</div>
                </div>
            </div>
            <div class="edi-format edi-fmt-green">
                <span class="edi-format-icon"><i class="fa fa-balance-scale"></i></span>
                <div>
                    <div class="edi-format-code">UN/EDIFACT VERMAS</div>
                    <div class="edi-format-name">SOLAS VGM Certified Weight (D16A)</div>
                    <div class="edi-format-desc">Certified Gross Mass reporting per container.</div>
                </div>
            </div>
            <div class="edi-format edi-fmt-sky">
                <span class="edi-format-icon"><i class="fa fa-plane"></i></span>
                <div>
                    <div class="edi-format-code">IATA Cargo-IMP FWB/16</div>
                    <div class="edi-format-name">Electronic Air Waybill (e-MAWB)</div>
                    <div class="edi-format-desc">Direct electronic AWB data for airlines.</div>
                </div>
            </div>
            <div class="edi-format edi-fmt-purple">
                <span class="edi-format-icon"><i class="fa fa-list-ul"></i></span>
                <div>
                    <div class="edi-format-code">IATA Cargo-IMP FHL/4</div>
                    <div class="edi-format-name">Consolidation List (e-HAWB)</div>
                    <div class="edi-format-desc">House waybill manifest for consolidated flights.</div>
                </div>
            </div>
        </div>

        <!-- Tab Switcher -->
        <div class="edi-tabs">
            <button type="button" @click="activeTab = 'ocean'" class="edi-tab is-ocean" :class="activeTab === 'ocean' && 'is-active'">
                <i class="fa fa-ship"></i> Ocean Export EDI (IFTMIN &amp; VERMAS)
                <span class="pill">{{ $oceanExports->total() }}</span>
            </button>
            <button type="button" @click="activeTab = 'air'" class="edi-tab is-air" :class="activeTab === 'air' && 'is-active'">
                <i class="fa fa-plane"></i> Air Export EDI (IATA Cargo-IMP)
                <span class="pill">{{ $airExports->total() }}</span>
            </button>
            <button type="button" @click="activeTab = 'history'" class="edi-tab is-history" :class="activeTab === 'history' && 'is-active'">
                <i class="fa fa-history"></i> Transmission History
                <span class="pill">{{ $transmissions->count() }}</span>
            </button>
        </div>

        <!-- Ocean Freight Table -->
        <div x-show="activeTab === 'ocean'" class="edi-card">
            <div class="edi-scroll">
                <table class="edi-table">
                    <thead>
                        <tr>
                            <th>FILE / BOOKING NO</th>
                            <th>MB/L NO</th>
                            <th>CARRIER</th>
                            <th>ROUTING</th>
                            <th>VESSEL / VOYAGE</th>
                            <th style="text-align: center;">CONTAINERS</th>
                            <th style="text-align: right;">EDI TRANSMISSION ACTIONS</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($oceanExports as $oe)
                        <tr>
                            <td>
                                <a href="{{ route('ocean-export.edit', $oe->id) }}" class="edi-file">
                                    {{ $oe->file_no ?: 'SI #' . $oe->id }}
                                </a>
                                @if($oe->booking_no)
                                    <div class="edi-sub">BK: {{ $oe->booking_no }}</div>
                                @endif
                            </td>
                            <td class="edi-strong">
                                {{ $oe->mbl_no ?: '-' }}
                            </td>
                            <td>
                                {{ $oe->carrier?->name ?: ($oe->carrier?->code ?: 'Standard Line') }}
                            </td>
                            <td>
                                <span class="edi-route">
                                    <span>{{ $oe->pol?->code ?: ($oe->pol?->name ?: '-') }}</span>
                                    <i class="fa fa-arrow-right"></i>
                                    <span>{{ $oe->pod?->code ?: ($oe->pod?->name ?: '-') }}</span>
                                </span>
                            </td>
                            <td>
                                <div>{{ $oe->vessel?->name ?: '-' }}</div>
                                @if($oe->voyage)
                                    <div class="edi-sub">Voy: {{ $oe->voyage }}</div>
                                @endif
                            </td>
                            <td style="text-align: center;">
                                <span class="edi-tag">{{ $oe->containers->count() }} Cont.</span>
                            </td>
                            <td>
                                <div class="edi-actions">
                                    <!-- Preview IFTMIN -->
                                    <button type="button" @click="openModal('iftmin', {{ $oe->id }})" class="edi-btn edi-btn-blue-soft">
                                        <i class="fa fa-eye"></i> IFTMIN Preview
                                    </button>
                                    <!-- Download IFTMIN -->
                                    <a href="{{ route('edi.ocean-export.iftmin.download', $oe->id) }}" class="edi-btn edi-btn-primary">
                                        <i class="fa fa-download"></i> .edi (SI)
                                    </a>
                                    <!-- Preview VERMAS (SOLAS) -->
                                    <button type="button" @click="openModal('vermas', {{ $oe->id }})" class="edi-btn edi-btn-green-soft">
                                        <i class="fa fa-balance-scale"></i> SOLAS VGM
                                    </button>
                                    <!-- Transmit IFTMIN -->
                                    <button type="button" @click="transmitEdi('/edi/ocean-export/{{ $oe->id }}/iftmin/transmit', 'IFTMIN')" class="edi-btn edi-btn-teal">
                                        <i class="fa fa-paper-plane"></i> Send SI
                                    </button>
                                    <!-- Transmit VERMAS -->
                                    <button type="button" @click="transmitEdi('/edi/ocean-export/{{ $oe->id }}/vermas/transmit', 'VERMAS')" class="edi-btn edi-btn-green">
                                        <i class="fa fa-paper-plane"></i> Send VGM
                                    </button>
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="7">
                                <div class="edi-empty">
                                    <i class="fa fa-ship"></i>
                                    <span>No ocean export shipments available for EDI generation.</span>
                                </div>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($oceanExports->hasPages())
                <div class="edi-pager">
                    {{ $oceanExports->links() }}
                </div>
            @endif
        </div>

        <!-- Air Freight Table -->
        <div x-show="activeTab === 'air'" class="edi-card">
            <div class="edi-scroll">
                <table class="edi-table">
                    <thead>
                        <tr>
                            <th>FILE / MAWB NO</th>
                            <th>CARRIER</th>
                            <th>FLIGHT NO</th>
                            <th>ROUTING</th>
                            <th style="text-align: center;">PIECES / WEIGHT</th>
                            <th style="text-align: right;">IATA CARGO-IMP TRANSMISSION</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($airExports as $ae)
                        <tr>
                            <td>
                                <a href="{{ route('air-export.create', ['id' => $ae->id]) }}" class="edi-file air">
                                    {{ $ae->file_no ?: 'AE #' . $ae->id }}
                                </a>
                                @if($ae->mawb_no)
                                    <div class="edi-sub">MAWB: {{ $ae->mawb_no }}</div>
                                @endif
                            </td>
                            <td>
                                {{ $ae->carrier?->name ?: ($ae->carrier?->code ?: 'Airline') }}
                            </td>
                            <td class="edi-strong">
                                {{ $ae->flight_no ?: '-' }}
                            </td>
                            <td>
                                <span class="edi-route">
                                    <span>{{ $ae->depPort?->code ?: ($ae->depPort?->name ?: '-') }}</span>
                                    <i class="fa fa-arrow-right"></i>
                                    <span>{{ $ae->dstPort?->code ?: ($ae->dstPort?->name ?: '-') }}</span>
                                </span>
                            </td>
                            <td style="text-align: center;">
                                <span class="edi-tag">{{ $ae->pkg_qty ?: 0 }} pcs / {{ number_format((float) $ae->gross_weight, 1) }} kg</span>
                            </td>
                            <td>
                                <div class="edi-actions">
                                    <!-- Download FWB -->
                                    <a href="{{ route('edi.air-export.fwb.download', $ae->id) }}" class="edi-btn edi-btn-sky">
                                        <i class="fa fa-download"></i> e-MAWB (FWB/16)
                                    </a>
                                    <!-- Download FHL -->
                                    <a href="{{ route('edi.air-export.fhl.download', $ae->id) }}" class="edi-btn edi-btn-purple">
                                        <i class="fa fa-download"></i> e-HAWB (FHL/4)
                                    </a>
                                    <!-- Transmit FWB -->
                                    <button type="button" @click="transmitEdi('/edi/air-export/{{ $ae->id }}/fwb/transmit', 'FWB')" class="edi-btn edi-btn-teal">
                                        <i class="fa fa-paper-plane"></i> Send FWB
                                    </button>
                                    <!-- Transmit FHL -->
                                    <button type="button" @click="transmitEdi('/edi/air-export/{{ $ae->id }}/fhl/transmit', 'FHL')" class="edi-btn edi-btn-purple">
                                        <i class="fa fa-paper-plane"></i> Send FHL
                                    </button>
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="6">
                                <div class="edi-empty">
                                    <i class="fa fa-plane"></i>
                                    <span>No air export shipments available for EDI generation.</span>
                                </div>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($airExports->hasPages())
                <div class="edi-pager">
                    {{ $airExports->links() }}
                </div>
            @endif
        </div>

        <!-- Transmission History Table -->
        <div x-show="activeTab === 'history'" class="edi-card">
            <div class="edi-scroll">
                <table class="edi-table">
                    <thead>
                        <tr>
                            <th>DATE</th>
                            <th>TYPE</th>
                            <th>CONTROL REF</th>
                            <th>CARRIER</th>
                            <th>EXT. TX ID</th>
                            <th>STATUS</th>
                            <th>ACK / ERROR</th>
                            <th style="text-align: right;">ACTION</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($transmissions as $tx)
                        <tr>
                            <td class="edi-muted">{{ $tx->created_at?->format('Y-m-d H:i') }}</td>
                            <td class="edi-strong">{{ $tx->message_type }}</td>
                            <td><code class="edi-code">{{ $tx->control_reference }}</code></td>
                            <td>{{ $tx->carrier_scac }}</td>
                            <td class="edi-muted">{{ $tx->external_transaction_id ?: '-' }}</td>
                            <td>
                                @php
                                    $badgeStyle = match($tx->status) {
                                        'ACKNOWLEDGED', 'DELIVERED' => 'background:#dcfce7;color:#166534;',
                                        'TRANSMITTED', 'QUEUED'     => 'background:#dbeafe;color:#1d4ed8;',
                                        'FAILED'                    => 'background:#fee2e2;color:#991b1b;',
                                        default                     => 'background:#f1f5f9;color:#475569;',
                                    };
                                @endphp
                                <span class="edi-status" style="{{ $badgeStyle }}">{{ $tx->status }}</span>
                            </td>
                            <td>
                                <span class="edi-clip" style="color: {{ $tx->error_message ? '#b91c1c' : '#64748b' }};" title="{{ $tx->error_message ?: $tx->ack_code }}">
                                    {{ $tx->error_message ?: ($tx->ack_code ?: '-') }}
                                </span>
                            </td>
                            <td style="text-align: right;">
                                @if(in_array($tx->status, ['FAILED', 'QUEUED']))
                                    <button type="button" @click="retryTransmission({{ $tx->id }})" class="edi-btn edi-btn-amber-soft">
                                        <i class="fa fa-refresh"></i> Retry
                                    </button>
                                @else
                                    <span class="edi-muted" style="font-size: 10px;">-</span>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="8">
                                <div class="edi-empty">
                                    <i class="fa fa-history"></i>
                                    <span>No EDI transmissions logged yet.</span>
                                </div>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- API Aggregator Connection Settings Modal -->
        <div x-show="showConnectionModal" class="edi-modal" x-cloak>
            <div class="edi-modal-card w-640">
                <div class="edi-modal-head">
                    <span class="edi-modal-title"><i class="fa fa-plug"></i> Paid EDI API Aggregator Connection</span>
                    <button type="button" @click="showConnectionModal = false" class="edi-modal-x">&times;</button>
                </div>
                <div class="edi-modal-body">
                    <div class="edi-grid">
                        <div class="edi-field">
                            <label>Aggregator Provider</label>
                            <select x-model="connForm.provider" class="edi-select">
                                @foreach(config('edi.providers', []) as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="edi-field">
                            <label>Auth Type</label>
                            <select x-model="connForm.auth_type" class="edi-select">
                                <option value="bearer">Bearer Token</option>
                                <option value="api_key_header">API Key Header</option>
                                <option value="basic">Basic Auth</option>
                            </select>
                        </div>
                        <div class="edi-field edi-span2">
                            <label>API Endpoint URL</label>
                            <input type="url" x-model="connForm.endpoint_url" class="edi-input" placeholder="https://api.edi-aggregator.com/v1/transmissions">
                        </div>
                        <div class="edi-field">
                            <label>API Key / Token</label>
                            <input type="password" x-model="connForm.api_key" class="edi-input" placeholder="{{ $activeConnection?->api_key ? '•••••••• (saved)' : 'Enter API key' }}">
                        </div>
                        <div class="edi-field">
                            <label>API Secret (optional)</label>
                            <input type="password" x-model="connForm.api_secret" class="edi-input" placeholder="{{ $activeConnection?->api_secret ? '•••••••• (saved)' : 'Optional secret' }}">
                        </div>
                        <div class="edi-field">
                            <label>UNB Sender ID</label>
                            <input type="text" x-model="connForm.sender_id" class="edi-input" placeholder="e.g. FREIGHTX01">
                        </div>
                        <div class="edi-field">
                            <label>Webhook Secret (HMAC-SHA256)</label>
                            <input type="password" x-model="connForm.webhook_secret" class="edi-input" placeholder="{{ $activeConnection?->webhook_secret ? '•••••••• (saved)' : 'Webhook signing secret' }}">
                        </div>
                        <div class="edi-span2">
                            <div class="edi-note">
                                <strong>Inbound Webhook URL:</strong> <code class="edi-code" x-text="window.location.origin + '/api/webhooks/edi/' + connForm.provider"></code>
                            </div>
                        </div>
                        <div class="edi-span2" style="display: flex; gap: 18px; align-items: center; flex-wrap: wrap;">
                            <label class="edi-check">
                                <input type="checkbox" x-model="connForm.sandbox_mode"> Sandbox Mode (simulate locally)
                            </label>
                            <label class="edi-check">
                                <input type="checkbox" x-model="connForm.is_active"> Active
                            </label>
                        </div>
                    </div>
                </div>
                <div class="edi-modal-foot" style="justify-content: flex-end;">
                    <button type="button" class="edi-btn edi-btn-ghost" @click="showConnectionModal = false">Cancel</button>
                    <button type="button" class="edi-btn edi-btn-primary" @click="saveConnection">
                        <i class="fa fa-save"></i> Save Connection
                    </button>
                </div>
            </div>
        </div>

        <!-- Global EDI Preview Modal -->
        <div x-show="showModal" class="edi-modal" x-cloak>
            <div class="edi-modal-card w-850">
                <div class="edi-modal-head">
                    <div class="edi-modal-title">
                        <i class="fa fa-exchange"></i>
                        <span x-text="currentType === 'iftmin' ? 'UN/EDIFACT D96A IFTMIN (SHIPPING INSTRUCTIONS)' : 'UN/EDIFACT D16A VERMAS (SOLAS VGM CERTIFIED WEIGHT)'"></span>
                    </div>
                    <button type="button" @click="showModal = false" class="edi-modal-x">&times;</button>
                </div>

                <div class="edi-modal-body">
                    <!-- Metadata Strip -->
                    <div x-show="previewData" class="edi-meta">
                        <div><strong>Message:</strong> <span x-text="previewData?.message_type"></span></div>
                        <div><strong>Control Ref:</strong> <code class="edi-code" x-text="previewData?.control_ref"></code></div>
                        <div><strong>Segments:</strong> <span x-text="previewData?.segment_count"></span></div>
                        <div><strong>Target File:</strong> <span x-text="previewData?.file_name"></span></div>
                    </div>

                    <!-- Loading -->
                    <div x-show="loading" class="edi-loading">
                        <i class="fa fa-spinner fa-spin"></i>
                        <p>Compiling standard UN/EDIFACT segments...</p>
                    </div>

                    <!-- Raw EDI Output -->
                    <div x-show="!loading && previewData">
                        <pre class="edi-pre" x-text="previewData?.raw_edi"></pre>
                    </div>
                </div>

                <div class="edi-modal-foot">
                    <button type="button" class="edi-btn edi-btn-ghost" @click="showModal = false">Close</button>
                    <div style="display: flex; gap: 8px;">
                        <button type="button" @click="copyEdi" class="edi-btn edi-btn-ghost">
                            <i class="fa fa-copy"></i> Copy EDI
                        </button>
                        <a :href="downloadUrl" class="edi-btn edi-btn-primary">
                            <i class="fa fa-download"></i> Download .edi
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        function ediHubModule() {
            return {
                activeTab: 'ocean',
                showModal: false,
                showConnectionModal: false,
                currentType: 'iftmin',
                currentShipmentId: null,
                loading: false,
                previewData: null,
                downloadUrl: '#',
                connForm: {
                    provider: @json($activeConnection?->provider ?? 'aggregator_api'),
                    auth_type: @json($activeConnection?->auth_type ?? 'bearer'),
                    endpoint_url: @json($activeConnection?->endpoint_url ?? ''),
                    sender_id: @json($activeConnection?->sender_id ?? ''),
                    api_key: '',
                    api_secret: '',
                    webhook_secret: '',
                    sandbox_mode: @json($activeConnection ? (bool) $activeConnection->sandbox_mode : true),
                    is_active: @json($activeConnection ? (bool) $activeConnection->is_active : true),
                },

                openModal(type, shipmentId) {
                    this.currentType = type;
                    this.currentShipmentId = shipmentId;
                    this.previewData = null;
                    this.showModal = true;
                    this.fetchPreview();
                },

                fetchPreview() {
                    this.loading = true;
                    let url = this.currentType === 'iftmin'
                        ? `/edi/ocean-export/${this.currentShipmentId}/iftmin/preview`
                        : `/edi/ocean-export/${this.currentShipmentId}/vermas/preview`;

                    this.downloadUrl = this.currentType === 'iftmin'
                        ? `/edi/ocean-export/${this.currentShipmentId}/iftmin/download`
                        : `/edi/ocean-export/${this.currentShipmentId}/vermas/download`;

                    fetch(url, { headers: { 'Accept': 'application/json' } })
                        .then(r => r.json())
                        .then(data => {
                            this.loading = false;
                            if (data.success) {
                                this.previewData = data;
                            } else {
                                alert(data.message || 'Error generating EDI');
                            }
                        })
                        .catch(() => {
                            this.loading = false;
                            alert('Network or server error generating EDI preview.');
                        });
                },

                copyEdi() {
                    if (!this.previewData || !this.previewData.raw_edi) return;
                    navigator.clipboard.writeText(this.previewData.raw_edi).then(() => {
                        alert('EDI message copied to clipboard!');
                    });
                },

                transmitEdi(url, msgType) {
                    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                    fetch(url, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrf
                        },
                        body: JSON.stringify({ protocol: 'API' })
                    })
                    .then(async r => {
                        const data = await r.json();
                        if (!r.ok || !data.success) {
                            alert((data.errors && data.errors.join('\n')) || data.message || `Failed to transmit ${msgType}`);
                            return;
                        }
                        alert(data.message || `${msgType} queued for transmission.`);
                        window.location.reload();
                    })
                    .catch(() => alert('Network error while transmitting EDI.'));
                },

                retryTransmission(id) {
                    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                    fetch(`/edi/transmissions/${id}/retry`, {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }
                    })
                    .then(r => r.json())
                    .then(data => {
                        alert(data.message || 'Retry queued.');
                        window.location.reload();
                    })
                    .catch(() => alert('Network error while retrying transmission.'));
                },

                saveConnection() {
                    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                    fetch('/edi/connections', {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrf
                        },
                        body: JSON.stringify(this.connForm)
                    })
                    .then(async r => {
                        const data = await r.json();
                        if (!r.ok || !data.success) {
                            alert(data.message || 'Failed to save EDI connection.');
                            return;
                        }
                        alert(data.message || 'Saved!');
                        window.location.reload();
                    })
                    .catch(() => alert('Network error saving EDI connection.'));
                }
            }
        }
    </script>
</x-layout>
