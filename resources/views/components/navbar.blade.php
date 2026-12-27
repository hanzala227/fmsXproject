@props(['type' => 'admin'])
<div class="page-header navbar navbar-fixed-top bg-white border-b border-gray-200 h-[50px] flex items-center justify-between px-3 sm:px-4 shadow-sm relative z-[1001] !overflow-visible"
     @if($type === 'admin')
     x-data="{
        query: '',
        selectedModule: 'All',
        moduleOpen: false,
        openDropdown: false,
        mobileSearchOpen: false,
        loading: false,
        selectedIndex: 0,
        debounceTimer: null,
        modules: ['All', 'Ocean Import', 'Ocean Export', 'Air Import', 'Air Export', 'Accounting', 'Sales', 'Customers', 'Report', 'Track & Trace', 'EDI Center', 'Settings'],
        pages: [
            { name: 'Dashboard', category: 'General', icon: 'fa-dashboard', url: '/', keywords: 'dashboard home main stats profit analytics' },
            
            // Ocean Import
            { name: 'Ocean Import - New Shipment', category: 'Ocean Import', icon: 'fa-ship', url: '/ocean-import/create', keywords: 'ocean import new shipment create add oi' },
            { name: 'Ocean Import - My Shipment List', category: 'Ocean Import', icon: 'fa-list', url: '/ocean-import/list', keywords: 'ocean import list shipments oi' },
            { name: 'Ocean Import - House B/L List', category: 'Ocean Import', icon: 'fa-file-o', url: '/ocean-import/list/hbl', keywords: 'ocean import hbl list house bl' },

            // Ocean Export
            { name: 'Ocean Export - New Shipment', category: 'Ocean Export', icon: 'fa-anchor', url: '/ocean-export/create', keywords: 'ocean export new shipment create add oe' },
            { name: 'Ocean Export - New Shipment from Quote', category: 'Ocean Export', icon: 'fa-file-text-o', url: '/ocean-export/create-quote', keywords: 'ocean export shipment quote booking' },
            { name: 'Ocean Export - My Shipment List', category: 'Ocean Export', icon: 'fa-list', url: '/ocean-export/list', keywords: 'ocean export list shipments oe' },
            { name: 'Ocean Export - Master B/L List', category: 'Ocean Export', icon: 'fa-file-text', url: '/ocean-export/list/mbl', keywords: 'ocean export mbl list master bl' },
            { name: 'Ocean Export - House B/L List', category: 'Ocean Export', icon: 'fa-file-o', url: '/ocean-export/list/hbl', keywords: 'ocean export hbl list house bl' },
            { name: 'Ocean Export - EDI Transmissions', category: 'Ocean Export', icon: 'fa-exchange', url: '/edi/hub', keywords: 'ocean export edi transmissions hub' },

            // Air Import
            { name: 'Air Import - New Shipment', category: 'Air Import', icon: 'fa-plane', url: '/air-import/create', keywords: 'air import new shipment create add ai' },
            { name: 'Air Import - New Shipment from Quote', category: 'Air Import', icon: 'fa-file-text-o', url: '/air-import/create-quote', keywords: 'air import quote shipment' },
            { name: 'Air Import - My Shipment List', category: 'Air Import', icon: 'fa-list', url: '/air-import/my-shipment-list', keywords: 'air import my shipment list' },
            { name: 'Air Import - MAWB List', category: 'Air Import', icon: 'fa-file-text', url: '/air-import/list', keywords: 'air import mawb list master awb' },
            { name: 'Air Import - HAWB List', category: 'Air Import', icon: 'fa-file-o', url: '/air-import/list/hbl', keywords: 'air import hawb list house awb' },

            // Air Export
            { name: 'Air Export - New Shipment', category: 'Air Export', icon: 'fa-plane', url: '/air-export/create', keywords: 'air export new shipment create add ae' },
            { name: 'Air Export - New Shipment from Quote', category: 'Air Export', icon: 'fa-file-text-o', url: '/air-export/create?load_from_quotation=true', keywords: 'air export quote shipment' },
            { name: 'Air Export - My Shipment List', category: 'Air Export', icon: 'fa-list', url: '/air-export/list', keywords: 'air export list shipments ae' },
            { name: 'Air Export - MAWB List', category: 'Air Export', icon: 'fa-file-text', url: '/air-export/list/mbl', keywords: 'air export mawb list master awb' },
            { name: 'Air Export - HAWB List', category: 'Air Export', icon: 'fa-file-o', url: '/air-export/list/hbl', keywords: 'air export hawb list house awb' },
            { name: 'Air Export - EDI Transmissions', category: 'Air Export', icon: 'fa-exchange', url: '/edi/hub', keywords: 'air export edi transmissions hub' },
            { name: 'Air Export - MAWB Stock List', category: 'Air Export', icon: 'fa-barcode', url: '/air-export/booking/mawb-stock', keywords: 'mawb stock list air export awb' },

            // Accounting
            { name: 'Accounting - INV/DN/CN List', category: 'Accounting', icon: 'fa-file-text-o', url: '/accounting/invoice', keywords: 'invoice list inv dn cn invoices ar ap' },
            { name: 'Accounting - Create Invoice', category: 'Accounting', icon: 'fa-plus', url: '/accounting/invoice/create', keywords: 'create invoice new invoice ar receivable' },
            { name: 'Accounting - Receive Payment (AR)', category: 'Accounting', icon: 'fa-download', url: '/accounting/payment/receive', keywords: 'receive payment customer pay ar' },
            { name: 'Accounting - Payment Received List (A/R)', category: 'Accounting', icon: 'fa-list', url: '/accounting/payment/received-list', keywords: 'payment received list customer ar' },
            { name: 'Accounting - Make Payment (AP)', category: 'Accounting', icon: 'fa-credit-card', url: '/accounting/payment/make', keywords: 'make payment vendor pay ap payable' },
            { name: 'Accounting - Payment Made List (A/P)', category: 'Accounting', icon: 'fa-list', url: '/accounting/payment/made-list', keywords: 'payment made list vendor ap' },
            { name: 'Accounting - G&A Expense List', category: 'Accounting', icon: 'fa-calculator', url: '/accounting/ga-expense-list', keywords: 'ga expense list expenses' },
            { name: 'Accounting - Create G&A Expense', category: 'Accounting', icon: 'fa-plus', url: '/accounting/ga-expense/create', keywords: 'create ga expense new' },
            { name: 'Accounting - Agent Local Statement', category: 'Accounting', icon: 'fa-file-pdf-o', url: '/accounting/report/agent-local-statement', keywords: 'agent statement local statement soa' },
            { name: 'Accounting - Bank Book Balance', category: 'Accounting', icon: 'fa-university', url: '/accounting/bank/book-balance', keywords: 'bank book balance' },
            { name: 'Accounting - Bank Outstanding', category: 'Accounting', icon: 'fa-clock-o', url: '/accounting/bank/outstanding', keywords: 'bank outstanding checks' },
            { name: 'Accounting - Bank Reconciliation', category: 'Accounting', icon: 'fa-check-circle-o', url: '/accounting/bank/reconciliation', keywords: 'bank reconciliation statement' },
            { name: 'Accounting - Bank Batch Process', category: 'Accounting', icon: 'fa-cogs', url: '/accounting/bank/batch-process', keywords: 'batch process bank' },
            { name: 'Accounting - Clear Check by Excel', category: 'Accounting', icon: 'fa-file-excel-o', url: '/accounting/bank/clear-check-by-excel', keywords: 'clear check by excel bank cycle' },
            { name: 'Accounting - Check / Deposit Report', category: 'Accounting', icon: 'fa-list-alt', url: '/accounting/bank/check-deposit-report', keywords: 'check deposit report' },
            { name: 'Accounting - Journal Entry', category: 'Accounting', icon: 'fa-pencil-square-o', url: '/accounting/journal/entry', keywords: 'journal entry journal voucher jv' },
            { name: 'Accounting - General Journal', category: 'Accounting', icon: 'fa-book', url: '/accounting/general-journal', keywords: 'general journal gj' },
            { name: 'Accounting - Block / Unblock', category: 'Accounting', icon: 'fa-lock', url: '/accounting/journal/block', keywords: 'accounting block unblock period' },
            { name: 'Accounting - Year End Closing', category: 'Accounting', icon: 'fa-calendar-check-o', url: '/accounting/year-end-closing', keywords: 'year end closing fiscal year' },
            { name: 'Accounting - Balance Sheet', category: 'Accounting', icon: 'fa-balance-scale', url: '/accounting/report/balance-sheet', keywords: 'balance sheet financial statement' },
            { name: 'Accounting - Trial Balance', category: 'Accounting', icon: 'fa-calculator', url: '/accounting/report/trial-balance', keywords: 'trial balance debits credits' },
            { name: 'Accounting - General Ledger Report', category: 'Accounting', icon: 'fa-book', url: '/accounting/report/general-ledger', keywords: 'general ledger report gl' },
            { name: 'Accounting - Aging Report', category: 'Accounting', icon: 'fa-clock-o', url: '/accounting/report/aging-report', keywords: 'aging report ar ap receivables payables' },
            { name: 'Accounting - Income Statement', category: 'Accounting', icon: 'fa-line-chart', url: '/accounting/report/income-statement', keywords: 'income statement profit loss p&l' },
            { name: 'Accounting - Revenue / Cost Report', category: 'Accounting', icon: 'fa-pie-chart', url: '/accounting/report/revenue-cost', keywords: 'revenue cost report' },
            { name: 'Accounting - Freight Statement', category: 'Accounting', icon: 'fa-file-text-o', url: '/accounting/report/freight-statement', keywords: 'freight statement' },
            { name: 'Accounting - Journal Report', category: 'Accounting', icon: 'fa-list-ol', url: '/accounting/report/journal-report', keywords: 'journal report entries' },

            // Sales
            { name: 'Sales - New Quotation', category: 'Sales', icon: 'fa-plus', url: '/sales/quotation/create', keywords: 'sales new quotation create quote' },
            { name: 'Sales - Quotation List', category: 'Sales', icon: 'fa-briefcase', url: '/sales/quotation/list', keywords: 'sales quotation list quotes' },

            // Customers
            { name: 'Customers - Customer List', category: 'Customers', icon: 'fa-handshake-o', url: '/trade-partner/list', keywords: 'customers trade partners list vendor shipper consignee' },
            { name: 'Customers - New Customer', category: 'Customers', icon: 'fa-user-plus', url: '/trade-partner/create', keywords: 'new customer create trade partner vendor' },
            { name: 'Customers - Credit Entry', category: 'Customers', icon: 'fa-shield', url: '/trade-partner/credit-entry', keywords: 'customer credit entry limit terms' },
            { name: 'Customers - Mapping List', category: 'Customers', icon: 'fa-exchange', url: '/trade-partner/mapping-list', keywords: 'customer mapping list edi code' },

            // Report
            { name: 'Report - Advanced Report', category: 'Report', icon: 'fa-bar-chart', url: '/report/advanced', keywords: 'advanced report business analytics profit volume' },
            { name: 'Report - Volume & Profit Report', category: 'Report', icon: 'fa-table', url: '/report/volume-profit', keywords: 'volume profit report summary' },
            { name: 'Report - Volume & Profit Chart', category: 'Report', icon: 'fa-area-chart', url: '/report/volume-profit-chart', keywords: 'volume profit chart visual' },
            { name: 'Report - Employee Performance Report', category: 'Report', icon: 'fa-users', url: '/report/employee-performance', keywords: 'employee performance sales report' },
            { name: 'Report - User Log In/Out Active Report', category: 'Report', icon: 'fa-history', url: '/report/user-log', keywords: 'user log in out active session audit' },
            { name: 'Report - Shipment Report', category: 'Report', icon: 'fa-ship', url: '/report/shipment', keywords: 'shipment report operational shipments' },
            { name: 'Report - Container Storage Report', category: 'Report', icon: 'fa-cube', url: '/report/container-storage', keywords: 'container storage demurrage detention' },

            // Track & Trace
            { name: 'Track & Trace - Container Radar', category: 'Track & Trace', icon: 'fa-location-arrow', url: '/tracking', keywords: 'tracking track trace container vessel radar shipmentbeat' },

            // EDI Center
            { name: 'EDI Center - Hub & Transmissions', category: 'EDI Center', icon: 'fa-exchange', url: '/edi/hub', keywords: 'edi center hub transmissions iftmin vermas fwb fhl' },

            // Support Center
            { name: 'Support Center - Helpdesk Tickets', category: 'Support Center', icon: 'fa-life-ring', url: '/support/tickets', keywords: 'support center tickets help desk' },

            // Settings
            { name: 'Settings - Currency Table', category: 'Settings', icon: 'fa-money', url: '/accounting/currency-table', keywords: 'currency table exchange rates fx settings' },
            { name: 'Settings - Bank List', category: 'Settings', icon: 'fa-university', url: '/accounting/bank-list', keywords: 'bank list check sequence settings' },
            { name: 'Settings - Billing Code', category: 'Settings', icon: 'fa-code', url: '/accounting/billing-code-list', keywords: 'billing code list charges tariffs settings' },
            { name: 'Settings - G/L Code', category: 'Settings', icon: 'fa-book', url: '/accounting/gl-code-list', keywords: 'gl code list general ledger chart of accounts' },
            { name: 'Settings - General Configuration', category: 'Settings', icon: 'fa-sliders', url: '/settings/general', keywords: 'general configuration company profile timezone settings' },
            { name: 'Settings - To Do List', category: 'Settings', icon: 'fa-check-square-o', url: '/settings/todo-list', keywords: 'todo list task configuration settings' },
            { name: 'Settings - Container TP/SZ', category: 'Settings', icon: 'fa-cube', url: '/settings/container-types', keywords: 'container types sizes tp sz settings' },
            { name: 'Settings - Freight Default Values', category: 'Settings', icon: 'fa-calculator', url: '/settings/freight-default-values', keywords: 'freight default values terms settings' },
            { name: 'Settings - User Management', category: 'Settings', icon: 'fa-users', url: '/settings/user-management', keywords: 'user management operators staff settings' },
            { name: 'Settings - Role Management', category: 'Settings', icon: 'fa-shield', url: '/settings/roles', keywords: 'role management roles permissions' },
            { name: 'Settings - Permission Matrix', category: 'Settings', icon: 'fa-th', url: '/settings/roles/matrix', keywords: 'permission matrix access control' },
            { name: 'Settings - Shipment Memo Auto-Load', category: 'Settings', icon: 'fa-file-text-o', url: '/settings/shipment-memo-auto-load', keywords: 'shipment memo auto load notes' },
            { name: 'Settings - AWB No. Management', category: 'Settings', icon: 'fa-barcode', url: '/settings/awb-management', keywords: 'awb management airway bill stock' },
            { name: 'Settings - Frexo AI & Credits', category: 'Settings', icon: 'fa-bolt', url: '/settings/ai-credits', keywords: 'frexo ai credits tokens billing top up' },
            { name: 'Settings - Integrations & API', category: 'Settings', icon: 'fa-plug', url: '/settings/integrations', keywords: 'integrations api shipmentbeat stripe keys' },
            { name: 'Settings - HBL Templates', category: 'Settings', icon: 'fa-file-text', url: '/settings/hbl-templates', keywords: 'hbl templates bill of lading layout' },

            // Useful Links
            { name: 'Useful Links', category: 'Useful Links', icon: 'fa-link', url: '/useful-links', keywords: 'useful links shipping ports carriers tools' }
        ],
        dbResults: [],
        get filteredPages() {
            if (!this.query.trim()) return [];
            const q = this.query.toLowerCase().trim();
            return this.pages.filter(p => {
                if (this.selectedModule !== 'All' && p.category !== this.selectedModule) return false;
                return p.name.toLowerCase().includes(q) || p.category.toLowerCase().includes(q) || p.keywords.toLowerCase().includes(q);
            }).slice(0, 6);
        },
        get allResults() {
            const pageItems = this.filteredPages.map(p => ({ ...p, isPage: true }));
            const dbItems = this.dbResults.map(d => ({ ...d, isPage: false }));
            return [...pageItems, ...dbItems];
        },
        searchDb() {
            if (!this.query.trim()) {
                this.dbResults = [];
                return;
            }
            this.loading = true;
            fetch(`/api/global-search?q=${encodeURIComponent(this.query)}&module=${encodeURIComponent(this.selectedModule)}`)
                .then(res => res.json())
                .then(data => {
                    this.dbResults = data.records || [];
                    this.loading = false;
                })
                .catch(() => {
                    this.dbResults = [];
                    this.loading = false;
                });
        },
        onInput() {
            this.openDropdown = true;
            this.selectedIndex = 0;
            clearTimeout(this.debounceTimer);
            this.debounceTimer = setTimeout(() => {
                this.searchDb();
            }, 200);
        },
        navigate(url) {
            if (!url) return;
            this.openDropdown = false;
            this.mobileSearchOpen = false;
            window.location.href = url;
        },
        onKeyDown(e) {
            if (!this.openDropdown) return;
            const total = this.allResults.length;
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                this.selectedIndex = (this.selectedIndex + 1) % (total || 1);
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                this.selectedIndex = (this.selectedIndex - 1 + total) % (total || 1);
            } else if (e.key === 'Enter') {
                e.preventDefault();
                if (this.allResults[this.selectedIndex]) {
                    this.navigate(this.allResults[this.selectedIndex].url);
                }
            } else if (e.key === 'Escape') {
                this.openDropdown = false;
                this.mobileSearchOpen = false;
            }
        }
     }"
     @endif
>
    <!-- Left: Sidebar Toggler & Branch Selection -->
    <div class="flex items-center space-x-2 flex-shrink-0">
        <button onclick="if(window.innerWidth > 768) { var _c = document.body.classList.toggle('sidebar-collapsed'); try { localStorage.setItem('sidebarCollapsed', _c ? '1' : '0'); } catch (e) {} window.dispatchEvent(new CustomEvent('sidebar-toggled')); } else { document.body.classList.toggle('sidebar-mobile-open'); }" class="text-gray-500 hover:text-gray-700 focus:outline-none p-1.5 rounded hover:bg-gray-100 flex items-center justify-center">
            <i class="fa fa-bars text-base text-gray-500"></i>
        </button>

        @if($type === 'admin')
        <!-- Branch Selection (Left Side - Desktop only) -->
        <div class="relative hidden sm:block" x-data="{ open: false }">
            <div @click="open = !open" class="flex items-center space-x-1.5 px-2.5 py-1 bg-gray-50 border border-gray-200 rounded cursor-pointer hover:bg-gray-100 transition-colors h-[32px]">
                <i class="fa fa-building text-gray-400 text-[11px]"></i>
                <span class="text-[10px] font-bold text-gray-600 uppercase tracking-tight">Main Branch</span>
                <i class="fa fa-angle-down text-gray-400 text-[10px] transition-transform duration-200" :class="open ? 'rotate-180' : ''"></i>
            </div>
            
            <div x-show="open" 
                 @click.away="open = false" 
                 x-transition
                 class="absolute left-0 top-[calc(100%+8px)] w-[200px] bg-white border border-gray-200 shadow-xl rounded-md py-1 z-[9999]" 
                 x-cloak>
                <div class="px-4 py-2 border-b border-gray-50 bg-gray-50/50">
                    <p class="text-[9px] font-black text-gray-400 uppercase tracking-widest">Assigned Branch</p>
                </div>
                <a href="#" class="flex items-center px-4 py-2 text-[10px] font-bold text-gray-700 bg-gray-100 border-l-2 border-gray-500">
                    <i class="fa fa-check-circle mr-2 text-gray-500"></i> MAIN BRANCH
                </a>
            </div>
        </div>
        @elseif($type === 'superadmin')
            <span style="font-size: 13px; font-weight: 600; color: #405189; letter-spacing: 0.5px; text-transform: uppercase; margin-left: 8px;">Super Admin Panel</span>
        @elseif($type === 'customer')
            <span style="font-size: 13px; font-weight: 600; color: #405189; letter-spacing: 0.5px; text-transform: uppercase; margin-left: 8px;">Customer Portal</span>
        @endif
    </div>

    @if($type === 'admin')
    <!-- Center: Desktop Global Command Palette & Search Bar (hidden on mobile) -->
    <!-- NOTE: sits in normal flex flow (not absolute) so it can never overlap the right-side icons -->
    <div class="hidden sm:flex flex-1 items-center justify-center min-w-0 px-1 sm:px-2 z-[1002] relative"
         @click.away="openDropdown = false; moduleOpen = false">
        <div class="flex items-center bg-gray-50 border border-gray-300 rounded-lg px-3 h-[40px] focus-within:ring-2 focus-within:ring-gray-300 focus-within:border-gray-400 transition-all relative w-full max-w-[440px] min-w-0">
            <!-- Module Dropdown Selector -->
            <div class="relative flex items-center h-full border-r border-gray-300 pr-2 mr-2 cursor-pointer select-none flex-shrink-0" @click.stop="moduleOpen = !moduleOpen">
                <span class="text-[13px] font-bold text-gray-600 whitespace-nowrap" x-text="selectedModule"></span>
                <i class="fa fa-angle-down ml-1.5 text-gray-400 text-[10px] transition-transform duration-200" :class="moduleOpen ? 'rotate-180' : ''"></i>
                
                <!-- Module Select Options -->
                <div x-show="moduleOpen" x-cloak x-transition
                     class="absolute left-0 top-[calc(100%+8px)] w-[160px] max-h-[240px] overflow-y-auto bg-white border border-gray-200 shadow-xl rounded-md py-1 z-[10000]">
                    <template x-for="mod in modules" :key="mod">
                        <div @click.stop="selectedModule = mod; moduleOpen = false; searchDb()"
                             class="px-3 py-1.5 text-[13px] font-semibold text-gray-700 hover:bg-gray-100 hover:text-gray-900 cursor-pointer flex items-center justify-between"
                             :class="selectedModule === mod ? 'bg-gray-100 text-gray-900 font-bold' : ''">
                            <span x-text="mod"></span>
                            <i class="fa fa-check text-[10px] text-gray-500" x-show="selectedModule === mod"></i>
                        </div>
                    </template>
                </div>
            </div>

            <!-- Search Input -->
            <input type="text" 
                   x-model="query"
                   @input="onInput()"
                   @focus="openDropdown = true"
                   @keydown="onKeyDown($event)"
                   class="bg-transparent border-none text-[13px] w-full focus:outline-none focus:ring-0 placeholder-gray-400 font-medium text-gray-700 min-w-[80px] p-0" 
                   placeholder="Search views, file #, MBL...">

            <!-- Loading / Clear / Search Icon -->
            <div class="flex items-center space-x-1 flex-shrink-0 ml-1">
                <i x-show="loading" class="fa fa-circle-o-notch fa-spin text-gray-500 text-[13px]" x-cloak></i>
                <button type="button" x-show="query" @click="query = ''; dbResults = []; openDropdown = false" class="text-gray-400 hover:text-gray-600 flex items-center justify-center p-0.5" x-cloak>
                    <i class="fa fa-times text-[10px] text-gray-400"></i>
                </button>
                <button type="button" @click="openDropdown = true; searchDb()" class="text-gray-400 hover:text-gray-600 flex items-center justify-center p-0.5">
                    <i class="fa fa-search text-[13px] text-gray-400"></i>
                </button>
            </div>
        </div>

        <!-- Desktop Autocomplete Results Dropdown -->
        <div x-show="openDropdown && query.trim().length > 0 && !mobileSearchOpen" 
             x-cloak 
             x-transition:enter="transition ease-out duration-100"
             x-transition:enter-start="opacity-0 translate-y-1"
             x-transition:enter-end="opacity-100 translate-y-0"
             class="absolute left-1/2 -translate-x-1/2 top-[calc(100%+8px)] w-[460px] max-w-[90vw] bg-white border border-gray-200 shadow-2xl rounded-lg py-2 z-[10000] max-h-[60vh] overflow-y-auto">
            @include('partials.search-dropdown-results')
        </div>
    </div>
    @endif

    <!-- Right: Menus -->
    <div class="flex items-center space-x-1.5 sm:space-x-3 flex-shrink-0 justify-end relative z-[1003] pl-1">
        @if($type === 'admin')
        <!-- Mobile Search Trigger Button (sm:hidden) -->
        <button type="button" 
                @click="mobileSearchOpen = true; openDropdown = (query.trim().length > 0); $nextTick(() => $refs.mobileSearchInput?.focus())"
                class="sm:hidden w-8 h-8 flex items-center justify-center text-gray-500 hover:text-gray-700 hover:bg-gray-100 rounded-full transition-colors mr-0.5"
                title="Search">
            <i class="fa fa-search text-[14px]"></i>
        </button>
        @endif

        <div class="flex items-center space-x-1">
            @include('partials.navbar-notifications')
        </div>

        <!-- Frexo AI Credits Top-Bar Pill -->
        @php
            $navCompany = Auth::user()?->company ?: \App\Models\Company::first();
            $navBalance = $navCompany ? (float)($navCompany->frexo_ai_credits ?? 0) : 0;
            $navUnlimited = $navCompany?->frexo_ai_unlimited;
        @endphp
        <a href="{{ route('settings.ai-credits') }}" 
           class="hidden sm:inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold transition-all border shadow-sm text-decoration-none"
           style="{{ $navUnlimited ? 'background: #f3e8ff; color: #7e22ce; border-color: #d8b4fe;' : ($navBalance < 50 ? 'background: #fef2f2; color: #b91c1c; border-color: #fecaca;' : 'background: #eff6ff; color: #1d4ed8; border-color: #bfdbfe;') }}"
           title="Frexo AI Document Extraction Credits & Top-Up">
            <i class="fa fa-bolt {{ $navUnlimited ? 'text-purple-600' : ($navBalance < 50 ? 'text-red-500' : 'text-blue-500') }}"></i>
            <span>{{ $navUnlimited ? 'AI Unlimited' : number_format($navBalance, 0) . ' Credits' }}</span>
            <span class="text-[9px] font-bold bg-white/80 px-1.5 py-0.5 rounded-full uppercase ml-0.5 shadow-xs">Top-Up</span>
        </a>

        <!-- Support Center Shortcut -->
        <a href="{{ route('support.tickets.index') }}" 
           class="hidden md:inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold transition-all border shadow-xs text-decoration-none bg-gray-50 text-gray-700 hover:bg-gray-100 hover:text-indigo-600 border-gray-200"
           title="Support Tickets, Bug Reporting & SLA Resolution">
            <i class="fa fa-life-ring text-indigo-500"></i>
            <span>Support</span>
        </a>

        <!-- User Profile -->
        <div class="relative flex items-center pl-1.5 sm:pl-3 border-l border-gray-200 cursor-pointer group !overflow-visible" x-data="{ open: false }">
            <div @click="open = !open" class="flex items-center space-x-1.5 sm:space-x-2">
                <div class="relative flex items-center">
                    <img src="https://ui-avatars.com/api/?name={{ urlencode(Auth::user()?->name ?? 'User') }}&color=6B7280&background=F3F4F6" alt="Avatar" class="w-7 h-7 rounded-full border border-gray-200">
                </div>
                <span class="hidden md:inline text-[11px] font-bold text-gray-600 group-hover:text-gray-900 transition-colors uppercase">{{ Auth::user()?->name ?? 'Guest' }}</span>
                <i class="fa fa-angle-down text-gray-400 text-[10px] transition-transform duration-200" :class="open ? 'rotate-180' : ''"></i>
            </div>

            <!-- Premium Dropdown Menu -->
            <div x-show="open" 
                 @click.away="open = false" 
                 x-transition:enter="transition ease-out duration-150"
                 x-transition:enter-start="opacity-0 translate-y-1"
                 x-transition:enter-end="opacity-100 translate-y-0"
                 x-transition:leave="transition ease-in duration-100"
                 x-transition:leave-start="opacity-100 translate-y-0"
                 x-transition:leave-end="opacity-0 translate-y-1"
                 class="absolute right-0 top-[calc(100%+12px)] w-[200px] bg-white border border-gray-200 shadow-xl rounded-md py-1 z-[9999]" 
                 x-cloak>
                <div class="px-4 py-2.5 border-b border-gray-50 bg-gray-50/50">
                    <p class="text-[9px] font-black text-gray-400 uppercase tracking-widest">Operator Account</p>
                    <p class="text-[11px] font-bold text-gray-800 truncate mt-0.5">{{ Auth::user()?->email ?? '' }}</p>
                </div>
                
                <div class="py-1">
                    <a href="{{ route('profile.edit') }}" class="flex items-center px-4 py-2 text-[11px] font-bold text-gray-600 hover:bg-gray-50 hover:text-gray-900 transition-colors">
                        <i class="fa fa-user-circle-o w-4 text-center mr-2.5 text-gray-400"></i> PROFILE SETTINGS
                    </a>
                    <a href="{{ route('support.tickets.index') }}" class="flex items-center px-4 py-2 text-[11px] font-bold text-gray-600 hover:bg-gray-50 hover:text-gray-900 transition-colors">
                        <i class="fa fa-life-ring w-4 text-center mr-2.5 text-indigo-500"></i> HELP & SUPPORT
                    </a>
                </div>

                <div class="border-t border-gray-100 mt-1">
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="flex items-center w-full text-left px-4 py-2.5 text-[11px] font-bold text-gray-600 hover:bg-gray-50 hover:text-gray-900 transition-colors">
                            <i class="fa fa-power-off w-4 text-center mr-2.5 text-gray-400"></i> LOGOUT SYSTEM
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    @if($type === 'admin')
    <!-- Mobile Search Full-Width Header Bar & Results Overlay -->
    <div x-show="mobileSearchOpen" x-cloak
         x-transition:enter="transition ease-out duration-150"
         x-transition:enter-start="opacity-0 -translate-y-2"
         x-transition:enter-end="opacity-100 translate-y-0"
         x-transition:leave="transition ease-in duration-100"
         x-transition:leave-start="opacity-100 translate-y-0"
         x-transition:leave-end="opacity-0 -translate-y-2"
         class="sm:hidden fixed bg-white flex items-center px-3 space-x-2 border-b border-gray-200 shadow-sm"
         style="left: 0; right: 0; top: 0; height: 50px; z-index: 10005;">
        <button type="button" @click="mobileSearchOpen = false; openDropdown = false; query = ''; dbResults = []" class="text-gray-500 hover:text-gray-700 p-1.5 focus:outline-none">
            <i class="fa fa-arrow-left text-sm text-gray-600"></i>
        </button>
        <div class="flex-1 flex items-center bg-gray-50 border border-gray-300 rounded-lg px-2.5 h-[36px] focus-within:ring-1 focus-within:ring-blue-500">
            <input type="text" 
                   id="mobile-search-input"
                   x-ref="mobileSearchInput"
                   x-model="query"
                   @input="onInput()"
                   @focus="openDropdown = true"
                   class="w-full bg-transparent border-none text-[13px] focus:outline-none placeholder-gray-400 font-medium text-gray-700 p-0" 
                   placeholder="Search views, file #, MBL...">
            <i x-show="loading" class="fa fa-circle-o-notch fa-spin text-gray-400 text-[12px] ml-1" x-cloak></i>
            <button type="button" x-show="query" @click="query = ''; dbResults = []" class="text-gray-400 hover:text-gray-600 p-1 ml-1" x-cloak>
                <i class="fa fa-times text-[10px]"></i>
            </button>
        </div>
    </div>

    <!-- Mobile Autocomplete Results Dropdown -->
    <div x-show="mobileSearchOpen && openDropdown && query.trim().length > 0" x-cloak
         @click.away="openDropdown = false"
         class="sm:hidden fixed bg-white border border-gray-200 shadow-2xl rounded-xl py-2 overflow-y-auto"
         style="left: 10px; right: 10px; top: 56px; max-height: calc(100vh - 70px); z-index: 10006;">
        @include('partials.search-dropdown-results')
    </div>
    @endif
</div>