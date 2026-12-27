<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="turbo-cache-control" content="no-cache">
    <title>FreightX</title>
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.css" rel="stylesheet">
    
    <!-- Professional Typography -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Oswald:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script>
        window.dynamicOptions = window.dynamicOptions || {};
    </script>
    <style>
        * { box-sizing: border-box; }
        .turbo-progress-bar, #nprogress, .pace { display: none !important; opacity: 0 !important; visibility: hidden !important; pointer-events: none !important; height: 0 !important; width: 0 !important; }
        html {
            zoom: 100%;
        }
        html, body { 
            margin: 0; 
            padding: 0; 
            width: 100%; 
            max-width: 100%; 
            overflow-x: auto; 
            min-height: 100%; 
            position: relative;
        }
        body { font-family: 'Inter', sans-serif; background: #eef1f5; }
        .font-oswald { font-family: 'Oswald', sans-serif; }

        @media print {
            html {
                zoom: 100% !important;
                -moz-transform: none !important;
            }
            .app-wrapper {
                min-height: auto !important;
                height: auto !important;
            }
        }
        
        /* CONTENT CONTAINER REINFORCEMENT */
        .app-wrapper { 
            display: flex; 
            width: 100%; 
            max-width: 100%; 
            min-height: 100vh;
            height: 100vh; 
            overflow: hidden; 
        }
        .main-content-wrapper { 
            display: flex; 
            flex-direction: column; 
            flex: 1; 
            min-width: 0; 
            max-width: 100%; 
            overflow: hidden; 
        }
        main { 
            flex: 1; 
            overflow-y: auto; 
            overflow-x: visible; 
            padding: 0; 
            width: 100%; 
            max-width: 100%; 
        }

        /* Sidebar Visibility Fix */
        aside { width: 200px !important; height: 100% !important; flex-shrink: 0 !important; display: flex !important; transition: width 0.2s cubic-bezier(0.4, 0, 0.2, 1) !important; }
        .main-content-wrapper { flex: 1; min-width: 0; display: flex; flex-direction: column; overflow: hidden; }
        
        /* Smooth Transitions */
        aside, aside > div {
            transition: width 0.2s cubic-bezier(0.4, 0, 0.2, 1) !important;
        }

        /* Sidebar Collapsed State (Desktop) */
        body.sidebar-collapsed aside {
            width: 60px !important;
            overflow: visible !important; /* Allow popover menus to float outside! */
        }
        body.sidebar-collapsed aside .flex.flex-col.w-\[200px\],
        body.sidebar-collapsed aside nav,
        body.sidebar-collapsed aside .custom-sidebar-scrollbar {
            width: 60px !important;
            overflow: visible !important;
            overflow-x: visible !important;
            overflow-y: visible !important;
        }

        /* 1. HIDE ALL non-icon elements on the collapsed 60px rail */
        body.sidebar-collapsed aside nav span,
        body.sidebar-collapsed aside nav div.pt-6,
        body.sidebar-collapsed aside nav i.fa-angle-right,
        body.sidebar-collapsed aside nav i.fa-angle-down,
        body.sidebar-collapsed aside .px-3.py-4 {
            display: none !important;
        }

        /* 2. Format ALL rail links and buttons as 60px centered flex boxes */
        body.sidebar-collapsed aside nav a.sidebar-nav-item,
        body.sidebar-collapsed aside nav button.sidebar-nav-item,
        body.sidebar-collapsed aside nav .sidebar-nav-item {
            display: flex !important;
            justify-content: center !important;
            align-items: center !important;
            padding: 0 !important;
            margin: 0 !important;
            height: 42px !important;
            width: 60px !important;
            min-width: 60px !important;
            max-width: 60px !important;
            border-left: none !important;
            position: relative !important;
            overflow: hidden !important;
        }

        /* 3. Center the inner flex container inside button & link tags */
        body.sidebar-collapsed aside nav button.sidebar-nav-item .flex,
        body.sidebar-collapsed aside nav a.sidebar-nav-item .flex,
        body.sidebar-collapsed aside nav div > button .flex,
        body.sidebar-collapsed aside nav div > a .flex {
            display: flex !important;
            justify-content: center !important;
            align-items: center !important;
            width: 100% !important;
            height: 100% !important;
            margin: 0 !important;
            padding: 0 !important;
        }

        /* 4. Force ALL rail icons to be perfectly centered, remove all margins (mr-3, etc) */
        body.sidebar-collapsed aside nav a i,
        body.sidebar-collapsed aside nav button i,
        body.sidebar-collapsed aside nav .sidebar-nav-item i {
            margin: 0 !important;
            margin-left: 0 !important;
            margin-right: 0 !important;
            padding: 0 !important;
            font-size: 14px !important;
            width: 20px !important;
            height: 20px !important;
            min-width: 20px !important;
            min-height: 20px !important;
            max-width: 20px !important;
            max-height: 20px !important;
            line-height: 1 !important;
            text-align: center !important;
            display: inline-flex !important;
            justify-content: center !important;
            align-items: center !important;
            flex-shrink: 0 !important;
            flex-grow: 0 !important;
            position: relative !important;
            left: 0 !important;
            right: 0 !important;
        }

        /* Strictly hide all dropdown chevrons on the collapsed rail */
        body.sidebar-collapsed aside nav button > i.sidebar-dropdown-icon,
        body.sidebar-collapsed aside nav button > i.fa-angle-right,
        body.sidebar-collapsed aside nav button > i.fa-angle-down,
        body.sidebar-collapsed aside nav .sidebar-nav-item > i.sidebar-dropdown-icon,
        body.sidebar-collapsed aside nav .sidebar-nav-item > i.fa-angle-right,
        body.sidebar-collapsed aside nav .sidebar-nav-item > i.fa-angle-down {
            display: none !important;
            visibility: hidden !important;
            width: 0 !important;
            height: 0 !important;
            min-width: 0 !important;
            min-height: 0 !important;
            max-width: 0 !important;
            max-height: 0 !important;
            opacity: 0 !important;
            pointer-events: none !important;
        }

        /* 5. Center logo area */
        body.sidebar-collapsed aside .flex.items-center.h-\[50px\].px-4 {
            justify-content: center !important;
            padding: 0 !important;
        }

        /* 6. PREMIUM COLLAPSED FLOATING SUBMENUS OVERRIDES */
        body.sidebar-collapsed aside nav > div {
            position: relative !important;
        }

        body.sidebar-collapsed .collapsed-floating-submenu {
            position: absolute !important;
            left: 60px !important;
            top: 0 !important;
            width: 230px !important;
            min-width: 230px !important;
            max-width: 260px !important;
            z-index: 99999 !important;
            background-color: #3b4b7a !important;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.5), 0 8px 10px -6px rgba(0, 0, 0, 0.4) !important;
            border-radius: 0 6px 6px 0 !important;
            border-left: 3px solid #0ab39c !important;
            padding: 6px 0 !important;
            height: auto !important;
            max-height: calc(100vh - 40px) !important;
            overflow-y: auto !important;
            overflow-x: hidden !important;
        }

        body.sidebar-collapsed .collapsed-floating-submenu.collapsed-floating-submenu-bottom {
            top: auto !important;
            bottom: 0 !important;
        }

        body.sidebar-collapsed .collapsed-floating-submenu a,
        body.sidebar-collapsed .collapsed-floating-submenu button {
            display: flex !important;
            align-items: center !important;
            justify-content: flex-start !important;
            padding-left: 16px !important;
            padding-right: 14px !important;
            padding-top: 9px !important;
            padding-bottom: 9px !important;
            text-align: left !important;
            color: #c3cbe4 !important;
            text-decoration: none !important;
            font-size: 9px !important;
            text-transform: uppercase !important;
            letter-spacing: 0.05em !important;
            width: 100% !important;
            height: auto !important;
            min-height: 32px !important;
            border-bottom: 1px solid rgba(255, 255, 255, 0.04) !important;
            white-space: normal !important;
            word-break: break-word !important;
            position: relative !important;
            overflow: visible !important;
            margin: 0 !important;
        }

        body.sidebar-collapsed .collapsed-floating-submenu a:hover,
        body.sidebar-collapsed .collapsed-floating-submenu button:hover {
            color: #ffffff !important;
            background-color: rgba(255, 255, 255, 0.08) !important;
        }

        body.sidebar-collapsed .collapsed-floating-submenu button .flex.items-center {
            justify-content: flex-start !important;
            width: 100% !important;
        }

        body.sidebar-collapsed .collapsed-floating-submenu span {
            display: inline-block !important; /* Re-enable link & header text */
            color: inherit !important;
            font-size: 9px !important;
            font-weight: bold !important;
        }

        body.sidebar-collapsed .collapsed-floating-submenu i.fa-angle-right,
        body.sidebar-collapsed .collapsed-floating-submenu i.fa-angle-down {
            display: inline-block !important; /* Re-enable nested sub-arrows inside popups */
            margin-left: auto !important;
            width: auto !important;
            height: auto !important;
            font-size: 8px !important;
            opacity: 0.6 !important;
        }

        body.sidebar-collapsed .collapsed-floating-submenu div[x-show="subOpen"] a {
            padding-left: 28px !important;
            font-size: 8.5px !important;
            color: #a0a8c1 !important;
            background-color: rgba(0, 0, 0, 0.15) !important;
        }

        body.sidebar-collapsed .collapsed-floating-submenu div[x-show="subOpen"] a:hover {
            color: #ffffff !important;
            background-color: rgba(255, 255, 255, 0.1) !important;
        }

        /* UPPERCASE display for all field values and entered text (remove this block to undo) */
        input, textarea, select, .form-control, .form-select {
            text-transform: uppercase;
        }
        /* UPPERCASE display for ALL text across the project (remove this block to undo) */
        body, body *:not(i):not(.fa):not(.fas):not(.far):not(.fab):not(.fal):not(.fad) {
            text-transform: uppercase;
        }
        /* Keep long selected values from stretching the field width */
        .form-group, .form-group-gf, .form-group-custom { min-width: 0 !important; max-width: 100% !important; }
        .form-grid-2 > *, .form-grid-3 > *, .form-grid-4 > *, .form-row > * { min-width: 0 !important; }
        .flex.flex-col { min-width: 0 !important; }
        .form-input-container { min-width: 0 !important; max-width: 100% !important; }
        .form-input-container .form-control-gf { min-width: 0 !important; max-width: 100% !important; }
        .form-input-container input, .form-input-container select, .form-input-container textarea { min-width: 0 !important; max-width: 100% !important; }
        select.form-control-gf { text-overflow: ellipsis; white-space: nowrap; overflow: hidden; }
        .fms-searchable-select-wrapper { min-width: 0 !important; max-width: 100% !important; overflow: hidden !important; }
        .fms-ss-control { min-width: 0 !important; max-width: 100% !important; overflow: hidden !important; }
        .fms-ss-text { flex: 1 1 0% !important; width: 0 !important; min-width: 0 !important; max-width: 100% !important; overflow: hidden !important; text-overflow: ellipsis !important; white-space: nowrap !important; }

        /* Quick add/edit customer modal (works on every screen) */
        .partner-quick-modal { position: fixed; inset: 0; width: 100%; height: 100%; background: rgba(15, 23, 42, 0.6); display: flex; align-items: center; justify-content: center; z-index: 10000; backdrop-filter: blur(2px); }
        .partner-quick-container { background: #ffffff; width: 90%; max-width: 760px; border-radius: 6px; box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.3); overflow: hidden; border-top: 3px solid #3b82f6; }
        .partner-quick-container .modal-body { max-height: 70vh; overflow-y: auto; padding: 15px; background: #fff; }
        .partner-quick-container .modal-header { padding: 10px 15px; background: #fff; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; font-size: 13px; font-weight: 700; color: #0f172a; }
        .partner-quick-container .modal-footer { padding: 10px 15px; text-align: right; border-top: 1px solid #eee; background: #f9f9f9; }
        [x-cloak] { display: none !important; }
        .custom-scrollbar::-webkit-scrollbar { width: 6px; height: 6px; }
        @media (max-width: 768px) {
            body:not(.sidebar-mobile-open) aside { display: none !important; }
            .sidebar-mobile-open aside { display: flex !important; position: fixed; z-index: 2000; width: 200px; }
            /* Prevent desktop collapsed styles from clashing on mobile */
            body.sidebar-collapsed aside { width: 200px !important; }
        }
    </style>
</head>
<body class="h-full font-sans antialiased text-[#333] bg-[#eef1f5]">
    {{-- Page CSS sits in the body, so Turbo swaps it together with the page and it
         cannot pile up in the head. Keep it here, not in <head>. --}}
    @stack('styles')
    <script>window.__turbo_tracking_listeners = true;</script>
    <script>
        (function () {
            try {
                if (localStorage.getItem('sidebarCollapsed') === '1') {
                    document.body.classList.add('sidebar-collapsed');
                }
            } catch (e) {}
        })();
    </script>
    @include('components.global-preloader')
    <div class="app-wrapper" style="display: flex; flex-direction: row; flex-wrap: nowrap; width: 100%; max-width: 100%; min-height: 100vh; height: 100vh; overflow: hidden;">
        <!-- Sidebar -->
        <x-sidebar :type="$type ?? 'admin'" />

        <div class="main-content-wrapper" style="display: flex; flex-direction: column; flex: 1; min-width: 0; max-width: 100%; overflow: hidden;">
            <!-- Mobile Overlay -->
            <div onclick="document.body.classList.remove('sidebar-mobile-open')" class="fixed inset-0 bg-black/50 z-[1999] md:hidden transition-opacity cursor-pointer hidden [.sidebar-mobile-open_&]:block"></div>
            
            <!-- Top Navbar -->
            <x-navbar :type="$type ?? 'admin'" />

            <!-- Content Area -->
            <main class="custom-scrollbar focus:outline-none" style="flex: 1; overflow-y: auto; overflow-x: visible; padding: 0; width: 100%; max-width: 100%;">
                {{ $slot }}
            </main>
        </div>
    </div>
    
    <x-add-new-modal />
    <x-track-trace />
    @include('components.carrier-tracking-drawer')
    
    {{-- 
    <script>
        window.FrexConfig = {
            userName: "{{ auth()->user()->name ?? 'Boss' }}"
        };
    </script>
    <script src="{{ asset('js/frex-voice.js') }}"></script>
    --}}
    
    <x-searchable-select-global />
    <script src="{{ asset('js/iso6346-validator.js') }}"></script>
    <x-form-usability-nav />
    
    <script>
        (function () {
            function normalize(p) { return (p || '/').replace(/\/+$/, '') || '/'; }
            function updateSidebarActive() {
                var sidebar = document.getElementById('app-sidebar');
                if (!sidebar) return;
                var path = normalize(window.location.pathname);
                sidebar.querySelectorAll('.active-link').forEach(function (el) { el.classList.remove('active-link'); });
                sidebar.querySelectorAll('.active-sub-link').forEach(function (el) { el.classList.remove('active-sub-link'); });
                sidebar.querySelectorAll('a.sidebar-nav-item, a.sidebar-sub-item, a.sidebar-nested-sub-item').forEach(function (a) {
                    var href = a.getAttribute('href');
                    if (!href || href === '#') return;
                    var linkPath;
                    try { linkPath = normalize(new URL(href, window.location.origin).pathname); } catch (e) { return; }
                    if (linkPath !== path) return;
                    if (a.classList.contains('sidebar-sub-item') || a.classList.contains('sidebar-nested-sub-item')) {
                        a.classList.add('active-sub-link');
                    } else {
                        a.classList.add('active-link');
                    }
                    // Open any ancestor group that contains this link
                    var node = a.parentElement;
                    while (node && node !== sidebar) {
                        if (node.hasAttribute && node.hasAttribute('x-data') && /subOpen/.test(node.getAttribute('x-data'))) {
                            try {
                                if (window.Alpine && typeof window.Alpine.$data === 'function') {
                                    window.Alpine.$data(node).subOpen = true;
                                }
                            } catch (e) {}
                        }
                        node = node.parentElement;
                    }
                });
            }
            document.addEventListener('turbo:load', updateSidebarActive);
            if (document.readyState === 'complete' || document.readyState === 'interactive') {
                setTimeout(updateSidebarActive, 0);
            } else {
                document.addEventListener('DOMContentLoaded', updateSidebarActive);
            }
        })();
    </script>

    <script>
        (function () {
            function inferPartnerType(select) {
                var n = ((select && (select.name || select.id)) || '').toLowerCase();
                if (n.indexOf('consignee') !== -1 || n.indexOf('notify') !== -1) return 'CN';
                if (n.indexOf('shipper') !== -1) return 'SH';
                if (n.indexOf('carrier') !== -1) return 'CR';
                if (n.indexOf('agent') !== -1 || n.indexOf('loader') !== -1) return 'PR';
                if (n.indexOf('trucker') !== -1) return 'TK';
                if (n.indexOf('delivery_location') !== -1) return 'PICKUP_DELIVERY_LOCATION';
                if (n.indexOf('vendor') !== -1) return 'VR';
                if (n.indexOf('warehouse') !== -1) return 'WH';
                return 'CS';
            }

            window.openAddNewModal = function (module, selectName) {
                var select = selectName ? document.querySelector('select[name="' + selectName + '"]') : null;
                if (module === 'trade-partner') {
                    window.dispatchEvent(new CustomEvent('open-partner-modal', {
                        detail: { mode: 'add', module: 'trade-partner', targetModel: '', targetSelect: selectName || '', defaultType: inferPartnerType(select) }
                    }));
                    return;
                }
                window.dispatchEvent(new CustomEvent('open-add-new-modal', {
                    detail: { module: module, targetModel: '', targetSelect: selectName || '' }
                }));
            };

            window.openPartnerAddModal = function (selectEl) {
                var select = typeof selectEl === 'string' ? document.querySelector(selectEl) : selectEl;
                var targetSelect = select ? select.name : '';
                window.dispatchEvent(new CustomEvent('open-partner-modal', {
                    detail: { mode: 'add', module: 'trade-partner', targetModel: '', targetSelect: targetSelect, defaultType: inferPartnerType(select) }
                }));
            };

            window.openPartnerEditModal = function (id, selectEl) {
                var select = typeof selectEl === 'string' ? document.querySelector(selectEl) : selectEl;
                var targetSelect = select ? select.name : '';
                if (!id || id === 'ADD_NEW') {
                    window.openPartnerAddModal(select);
                    return;
                }
                window.dispatchEvent(new CustomEvent('open-partner-modal', {
                    detail: { mode: 'edit', id: id, module: 'trade-partner', targetModel: '', targetSelect: targetSelect, defaultType: inferPartnerType(select) }
                }));
            };

            function addPartnerButtons() {
                var labels = document.querySelectorAll('label, span');
                labels.forEach(function (label) {
                    var text = (label.textContent || '').trim().toUpperCase();
                    var isPartner = /^(\*\s*)?(ACTUAL\s+)?SHIPPER\b/.test(text) || /^(\*\s*)?CONSIGNEE\b/.test(text);
                    if (!isPartner) return;
                    var group = label.closest('.form-group-gf, .form-group-custom, .form-group');
                    if (!group) return;
                    var select = group.querySelector('select');
                    if (!select) return;
                    var existingActions = group.querySelector('.partner-quick-actions');
                    var holder = group.querySelector('.form-input-container') || select.parentElement;
                    if (!holder) return;

                    // Hide the old add/edit buttons in this field so only our two icons show.
                    group.querySelectorAll('button.btn-default-gf').forEach(function (btn) {
                        if (!btn.closest('.partner-quick-actions')) {
                            btn.style.setProperty('display', 'none', 'important');
                        }
                    });
                    if (existingActions) return;

                    var actions = document.createElement('span');
                    actions.className = 'partner-quick-actions';
                    actions.style.cssText = 'display:inline-flex;align-items:center;gap:2px;margin-left:2px;flex-shrink:0;';

                    var editBtn = document.createElement('button');
                    editBtn.type = 'button';
                    editBtn.tabIndex = -1;
                    editBtn.className = 'btn-default-gf partner-quick-edit';
                    editBtn.style.cssText = 'height:18px;padding:0 4px;';
                    editBtn.innerHTML = '<i class="fa fa-edit" style="font-size:9px;"></i>';

                    var addBtn = document.createElement('button');
                    addBtn.type = 'button';
                    addBtn.tabIndex = -1;
                    addBtn.className = 'btn-default-gf partner-quick-add';
                    addBtn.style.cssText = 'height:18px;padding:0 4px;';
                    addBtn.innerHTML = '<i class="fa fa-plus" style="font-size:9px;"></i>';

                    function syncButtons() {
                        var hasValue = select.value && select.value !== 'ADD_NEW';
                        editBtn.disabled = !hasValue;
                        editBtn.style.opacity = hasValue ? '1' : '0.45';
                        editBtn.style.cursor = hasValue ? 'pointer' : 'not-allowed';
                        editBtn.title = hasValue ? ('Edit ' + text) : ('Select a ' + text + ' first');
                        addBtn.title = 'Add ' + text;
                    }

                    editBtn.addEventListener('click', function () {
                        if (select.value && select.value !== 'ADD_NEW') {
                            window.openPartnerEditModal(select.value, select);
                        }
                    });
                    addBtn.addEventListener('click', function () {
                        window.openPartnerAddModal(select);
                    });
                    select.addEventListener('change', syncButtons);
                    select.addEventListener('input', syncButtons);
                    syncButtons();
                    setTimeout(syncButtons, 300);
                    actions.appendChild(editBtn);
                    actions.appendChild(addBtn);
                    holder.appendChild(actions);
                });
            }

            var timer = null;
            var partnerObserver = null;
            var partnerRootEl = null;
            function attachPartnerObserver() {
                var root = document.querySelector('main') || document.body;
                if (!root || root === partnerRootEl) return;
                if (partnerObserver) partnerObserver.disconnect();
                partnerRootEl = root;
                partnerObserver = new MutationObserver(schedulePartnerButtons);
                partnerObserver.observe(root, { childList: true, subtree: true });
            }
            function schedulePartnerButtons() {
                attachPartnerObserver();
                clearTimeout(timer);
                timer = setTimeout(addPartnerButtons, 150);
            }

            document.addEventListener('turbo:load', schedulePartnerButtons);
            document.addEventListener('DOMContentLoaded', schedulePartnerButtons);
            document.addEventListener('alpine:initialized', schedulePartnerButtons);
            if (document.readyState === 'complete' || document.readyState === 'interactive') {
                schedulePartnerButtons();
            }
            attachPartnerObserver();
        })();
    </script>
    @stack('scripts')
</body>
</html>

