@props(['type' => 'admin'])
<aside id="app-sidebar" data-turbo-permanent class="flex-shrink-0 z-[2000] relative h-full overflow-hidden"
       x-data="{
    activeMenu: '{{ Request::segment(1) }}',
    openMenus: [],
    isCollapsed: document.body.classList.contains('sidebar-collapsed'),
    toggleMenu(menu) {
        if (this.isCollapsed) return;
        if (this.openMenus.includes(menu)) {
            this.openMenus = [];
        } else {
            this.openMenus = [menu];
        }
    }
}"
@sidebar-toggled.window="isCollapsed = document.body.classList.contains('sidebar-collapsed')"
x-init="
    if(activeMenu) { 
        openMenus = [activeMenu]; 
        if(activeMenu === 'settings') openMenus = ['settings-menu']; 
    }
">
    <div class="flex flex-col w-[200px] h-full border-r border-white/10" style="background-color: #405189 !important; color: #ffffff !important;">
        <!-- Logo Area -->
        <div class="flex items-center h-[50px] px-4 border-b border-white/10 justify-between" style="background-color: #405189 !important;">
            <a href="/" class="flex items-center font-bold tracking-widest text-[11px] uppercase" style="color: #ffffff !important; text-decoration: none;">
                <span style="color: #ffffff !important;">FMS</span>
            </a>
            <button onclick="document.body.classList.remove('sidebar-mobile-open')" class="text-gray-400 hover:text-white md:hidden">
                <i class="fa fa-times text-lg"></i>
            </button>
        </div>

        <div class="flex flex-col flex-1 overflow-y-auto w-full custom-sidebar-scrollbar" style="background-color: #405189 !important;">
            <!-- Search Bar Area -->

            <nav class="flex-1 w-full text-[11.5px] font-medium pb-8 pt-3">
                <!-- Main Items -->
                <a href="/" class="sidebar-nav-item flex items-center transition-all duration-200 {{ request()->is('/') ? 'active-link' : 'nav-link' }}" style="text-decoration: none;" :class="isCollapsed ? 'justify-center px-0' : 'px-4'">
                    <div class="flex items-center" :class="isCollapsed ? 'justify-center w-full' : ''">
                        <i class="fa fa-dashboard text-center text-[14px]" :class="isCollapsed ? '!mr-0 !w-auto' : 'mr-3 w-5'"></i>
                        <span x-show="!isCollapsed" class="uppercase tracking-widest font-bold">Dashboard</span>
                    </div>
                </a>

                <a href="/chat" class="sidebar-nav-item flex items-center transition-all duration-200 {{ request()->is('chat*') ? 'active-link' : 'nav-link' }}" style="text-decoration: none;" :class="isCollapsed ? 'justify-center px-0' : 'px-4'">
                    <div class="flex items-center" :class="isCollapsed ? 'justify-center w-full' : ''">
                        <i class="fa fa-comments text-center text-[14px]" :class="isCollapsed ? '!mr-0 !w-auto' : 'mr-3 w-5'"></i>
                        <span x-show="!isCollapsed" class="uppercase tracking-widest font-bold">Chat</span>
                    </div>
                </a>

                {{-- Hidden for now per user request --}}
                @if(false && $type === 'admin')
                <a href="/action-center" class="sidebar-nav-item flex items-center transition-all duration-200 {{ request()->is('action-center') ? 'active-link' : 'nav-link' }}" style="text-decoration: none;" :class="isCollapsed ? 'justify-center px-0' : 'px-4'">
                    <div class="flex items-center" :class="isCollapsed ? 'justify-center w-full' : ''">
                        <i class="fa fa-rocket text-center text-[14px]" :class="isCollapsed ? '!mr-0 !w-auto' : 'mr-3 w-5'"></i>
                        <span x-show="!isCollapsed" class="uppercase tracking-widest font-bold">Action Center</span>
                    </div>
                </a>
                @endif

                <!-- Modules Header -->
                <div x-show="!isCollapsed" class="sidebar-header-label uppercase tracking-widest border-b border-white/10 mb-2">
                    {{ $type === 'superadmin' ? 'Management' : 'Modules' }}
                </div>

                @php
                    if ($type === 'superadmin') {
                        $menus = [
                            ['id' => 'companies', 'label' => 'Companies', 'icon' => 'fa-building', 'url' => '/super-admin/companies', 'sub' => []],
                            ['id' => 'audit-log', 'label' => 'Audit Log', 'icon' => 'fa-history', 'url' => '/super-admin/audit-log', 'sub' => []],
                        ];
                    } elseif ($type === 'customer') {
                        $menus = [
                            ['id' => 'shipments', 'label' => 'Shipments', 'icon' => 'fa-ship', 'sub' => [
                                ['url' => '/customer-portal/shipments/ocean-import', 'label' => 'Ocean Import'],
                                ['url' => '/customer-portal/shipments/ocean-export', 'label' => 'Ocean Export'],
                                ['url' => '/customer-portal/shipments/air-import', 'label' => 'Air Import'],
                                ['url' => '/customer-portal/shipments/air-export', 'label' => 'Air Export'],
                            ]],
                            ['id' => 'quotes', 'label' => 'Quotes', 'icon' => 'fa-file-text-o', 'url' => '/customer-portal/quotes', 'sub' => []],
                            ['id' => 'invoices', 'label' => 'Invoices', 'icon' => 'fa-calculator', 'url' => '/customer-portal/invoices', 'sub' => []],
                        ];
                    } else {
                        $menus = [
                            ['id' => 'ocean-import', 'label' => 'Ocean Import', 'icon' => 'fa-ship', 'sub' => [
                                ['url' => '/ocean-import/create', 'label' => 'New Shipment'],
                                // ['url' => '/ocean-import/create-quote', 'label' => 'New Shipment from Quote'],
                                ['url' => '/ocean-import/list', 'label' => 'My Shipment List'],
                                // ['url' => '/ocean-import/list/mbl', 'label' => 'Master B/L List'],
                                ['url' => '/ocean-import/list/hbl', 'label' => 'House B/L List'],
                            ]],
                            ['id' => 'ocean-export', 'label' => 'Ocean Export', 'icon' => 'fa-anchor', 'sub' => [
                                ['url' => '/ocean-export/create', 'label' => 'New Shipment'],
                                ['url' => '/ocean-export/create-quote', 'label' => 'New Shipment from Quote'],
                                ['url' => '/ocean-export/list', 'label' => 'My Shipment List'],
                                ['url' => '/ocean-export/list/mbl', 'label' => 'Master B/L List'],
                                ['url' => '/ocean-export/list/hbl', 'label' => 'House B/L List'],
                                ['url' => '/edi/hub', 'label' => 'EDI Transmissions'],
                                // ['url' => '/ocean-export/booking/create', 'label' => 'New Booking'],
                                // ['url' => '/ocean-export/create-quote-booking', 'label' => 'New Booking from Quote'],
                                // ['url' => '/ocean-export/booking/list', 'label' => 'Booking List'],
                                // ['url' => '/ocean-export/vessel-schedule/create', 'label' => 'New Vessel Schedule'],
                                // ['url' => '/ocean-export/vessel-schedule/list', 'label' => 'Vessel Schedule List'],
                            ]],
                            ['id' => 'air-import', 'label' => 'Air Import', 'icon' => 'fa-plane', 'sub' => [
                                ['url' => '/air-import/create', 'label' => 'New Shipment'],
                                ['url' => '/air-import/create-quote', 'label' => 'New Shipment from Quote'],
                                ['url' => '/air-import/my-shipment-list', 'label' => 'My Shipment List'],
                                ['url' => '/air-import/list', 'label' => 'MAWB List'],
                                ['url' => '/air-import/list/hbl', 'label' => 'HAWB List'],
                            ]],
                            ['id' => 'air-export', 'label' => 'Air Export', 'icon' => 'fa-plane', 'sub' => [
                                ['url' => '/air-export/create', 'label' => 'New Shipment'],
                                ['url' => '/air-export/create?load_from_quotation=true', 'label' => 'New Shipment from Quote'],
                                ['url' => '/air-export/list', 'label' => 'My Shipment List'],
                                ['url' => '/air-export/list/mbl', 'label' => 'MAWB List'],
                                ['url' => '/air-export/list/hbl', 'label' => 'HAWB List'],
                                ['url' => '/edi/hub', 'label' => 'EDI Transmissions'],
                                // ['url' => '/air-export/booking/entry', 'label' => 'New Booking'],
                                // ['url' => '/air-export/booking/entry?load_from_quotation=true', 'label' => 'New Booking from Quote'],
                                // ['url' => '/air-export/booking/list', 'label' => 'Booking List'],
                                ['url' => '/air-export/booking/mawb-stock', 'label' => 'MAWB Stock List'],
                            ]],
                            ['id' => 'warehouse', 'label' => 'Warehouse', 'icon' => 'fa-building', 'sub' => [
                                ['label' => 'Receipt', 'type' => 'group', 'items' => [
                                    ['url' => '/warehouse/receipt/create', 'label' => 'New Receipt'],
                                    ['url' => '/warehouse/receipt', 'label' => 'Receipt List'],
                                ]],
                                ['label' => 'Receiving & Shipping', 'type' => 'group', 'items' => [
                                    ['url' => '/warehouse/receiving/create', 'label' => 'New Receiving'],
                                    ['url' => '/warehouse/receiving/list', 'label' => 'Receiving List'],
                                    ['url' => '/warehouse/shipping/create', 'label' => 'New Shipping'],
                                    ['url' => '/warehouse/shipping/list', 'label' => 'Shipping List'],
                                    ['url' => '/warehouse/items', 'label' => 'Item List'],
                                    ['url' => '/warehouse/inventory/summary', 'label' => 'Inventory Summary'],
                                    ['url' => '/warehouse/inventory/detail', 'label' => 'Inventory Detail'],
                                    ['url' => '/warehouse/adjustments', 'label' => 'Stock Adjustments'],
                                    ['url' => '/warehouse/ledger', 'label' => 'Stock Ledger'],
                                ]],
                                ['url' => '/warehouse/automobile', 'label' => 'Automobile List'],
                            ]],
                            ['id' => 'accounting', 'label' => 'Accounting', 'icon' => 'fa-calculator', 'sub' => [
                                ['url' => '/accounting/invoice', 'label' => 'INV/DN/CN'],
                                ['label' => 'Receivable', 'type' => 'group', 'items' => [
                                    ['url' => '/accounting/invoice/create', 'label' => 'Invoice Creation'],
                                    ['url' => '/accounting/payment/receive', 'label' => 'Receive Payment'],
                                    ['url' => '/accounting/payment/received-list', 'label' => 'Payment Received List (A/R)'],
                                ]],
                                ['label' => 'Payable', 'type' => 'group', 'items' => [
                                    ['url' => '/accounting/payment/make', 'label' => 'Make Payment'],
                                    ['url' => '/accounting/payment/made-list', 'label' => 'Payment Made List (A/P)'],
                                    ['url' => '/accounting/ga-expense-list', 'label' => 'G&A Expense List'],
                                    ['url' => '/accounting/ga-expense/create', 'label' => 'Create G&A Expense'],
                                ]],
                                ['label' => 'Agent A/C', 'type' => 'group', 'items' => [
                                    ['url' => '/accounting/report/agent-local-statement', 'label' => 'Agent / Local Statement'],
                                ]],
                                ['label' => 'Bank', 'type' => 'group', 'items' => [
                                    ['url' => '/accounting/bank/book-balance', 'label' => 'Bank Book Balance'],
                                    ['url' => '/accounting/bank/outstanding', 'label' => 'Bank Outstanding'],
                                    ['url' => '/accounting/bank/reconciliation', 'label' => 'Bank Reconciliation'],
                                    ['url' => '/accounting/bank/batch-process', 'label' => 'Batch Process'],
                                    ['url' => '/accounting/bank/clear-check-by-excel', 'label' => 'Clear Check by Excel'],
                                    ['url' => '/accounting/bank/check-deposit-report', 'label' => 'Check/Deposit Report'],
                                ]],
                                ['label' => 'Journal', 'type' => 'group', 'items' => [
                                    ['url' => '/accounting/journal/entry', 'label' => 'Journal Entry'],
                                    ['url' => '/accounting/general-journal', 'label' => 'General Journal'],
                                    ['url' => '/accounting/journal/block', 'label' => 'Accounting Block / Unblock'],
                                    ['url' => '/accounting/year-end-closing', 'label' => 'Year End Closing'],
                                ]],
                                ['label' => 'Reports', 'type' => 'group', 'items' => [
                                    ['url' => '/accounting/report/balance-sheet', 'label' => 'Balance Sheet'],
                                    ['url' => '/accounting/report/trial-balance', 'label' => 'Trial Balance'],
                                    ['url' => '/accounting/report/general-ledger', 'label' => 'General Ledger Report'],
                                    ['url' => '/accounting/report/aging-report', 'label' => 'Aging Report'],
                                    ['url' => '/accounting/report/income-statement', 'label' => 'Income Statement'],
                                    ['url' => '/accounting/report/revenue-cost', 'label' => 'Revenue / Cost Report'],
                                    ['url' => '/accounting/report/freight-statement', 'label' => 'Freight Statement'],
                                    ['url' => '/accounting/report/journal-report', 'label' => 'Journal Report'],
                                ]],
                            ]],
                            ['id' => 'sales', 'label' => 'Sales', 'icon' => 'fa-briefcase', 'sub' => [
                                ['url' => '/sales/quotation/create', 'label' => 'New Quotation'],
                                ['url' => '/sales/quotation/list', 'label' => 'Quotation List'],
                            ]],
                            ['id' => 'trade-partners', 'label' => 'Customers', 'icon' => 'fa-handshake-o', 'sub' => [
                                ['url' => '/trade-partner/create', 'label' => 'New Customer'],
                                ['url' => '/trade-partner/credit-entry', 'label' => 'Customer Credit Entry'],
                                ['url' => '/trade-partner/list', 'label' => 'Customer List'],
                            ]],
                            ['id' => 'reports', 'label' => 'Report', 'icon' => 'fa-bar-chart', 'sub' => [
                                ['url' => '/report/advanced', 'label' => 'Advanced Report'],
                                ['url' => '/report/volume-profit', 'label' => 'Volume & Profit Report'],
                                ['url' => '/report/volume-profit-chart', 'label' => 'Volume & Profit Chart'],
                                ['url' => '/report/employee-performance', 'label' => 'Employee Performance Report'],
                                ['url' => '/report/user-log', 'label' => 'User Log In/Out Active Report'],
                                ['url' => '/report/shipment', 'label' => 'Shipment Report'],
                                ['url' => '/report/container-storage', 'label' => 'Container Storage Report'],
                            ]],
                            ['id' => 'tracking', 'label' => 'Track & Trace', 'icon' => 'fa-location-arrow', 'url' => '/tracking', 'sub' => []],
                            ['id' => 'edi', 'label' => 'EDI Center', 'icon' => 'fa-exchange', 'url' => '/edi/hub', 'sub' => []],
                        ];
                    }
                @endphp

                @php
                    if (auth()->check() && !auth()->user()->isSuperAdmin() && auth()->user()->company) {
                        $menus = array_filter($menus, function($m) {
                            if (in_array($m['id'], ['tracking', 'edi'])) return true;
                            return auth()->user()->hasModuleAccess($m['id']);
                        });
                    }
                @endphp

                @foreach($menus as $menu)
                @if(empty($menu['sub']))
                <div class="relative">
                    <a href="{{ $menu['url'] ?? '#' }}"
                       class="sidebar-nav-item w-full flex items-center transition-all duration-200 {{ isset($menu['url']) && Request::is(trim($menu['url'], '/')) ? 'active-link' : 'nav-link' }}"
                       :class="isCollapsed ? 'justify-center px-0' : 'justify-between px-4'"
                       style="text-decoration: none;">
                        <div class="flex items-center" :class="isCollapsed ? 'justify-center w-full' : ''">
                            <i class="fa {{ $menu['icon'] }} text-center text-[14px] opacity-70" :class="isCollapsed ? '!mr-0 !w-auto' : 'mr-3 w-5'"></i>
                            <span x-show="!isCollapsed" class="uppercase tracking-widest font-bold">{{ $menu['label'] }}</span>
                        </div>
                    </a>
                </div>
                @else
                <div x-data="{ hovered: false }"
                     @mouseenter="if(isCollapsed) hovered = true"
                     @mouseleave="hovered = false"
                     class="relative">
                    <button @click="toggleMenu('{{ $menu['id'] }}')"
                            class="sidebar-nav-item w-full flex items-center transition-all duration-200 nav-link"
                            :class="[
                                isCollapsed ? 'justify-center px-0' : 'justify-between px-4',
                                openMenus.includes('{{ $menu['id'] }}') ? 'bg-white/10 text-white' : ''
                            ]">
                        <div class="flex items-center" :class="isCollapsed ? 'justify-center w-full' : ''">
                            <i class="fa {{ $menu['icon'] }} text-center text-[14px] opacity-70" :class="isCollapsed ? '!mr-0 !w-auto' : 'mr-3 w-5'"></i>
                            <span x-show="!isCollapsed" class="uppercase tracking-widest font-bold">{{ $menu['label'] }}</span>
                        </div>
                        <i class="sidebar-dropdown-icon fa fa-angle-right text-[11px] opacity-60 transition-transform duration-200" 
                           :class="openMenus.includes('{{ $menu['id'] }}') ? 'transform rotate-90 opacity-100' : ''" 
                           x-show="!isCollapsed"></i>
                    </button>
                    <div x-show="(!isCollapsed && openMenus.includes('{{ $menu['id'] }}')) || (isCollapsed && hovered)"
                         :class="isCollapsed ? ('collapsed-floating-submenu ' + ({{ $loop->index }} >= 5 ? 'collapsed-floating-submenu-bottom' : '')) : ''"
                         style="background-color: #3b4b7a !important; border-top: 1px solid rgba(255,255,255,0.05); z-index: 99999;">
                        @foreach($menu['sub'] as $sub)
                            @if(isset($sub['type']) && $sub['type'] === 'group')
                                @php
                                    $subOpen = false;
                                    foreach($sub['items'] ?? [] as $si) {
                                        if(Request::is(trim($si['url'], '/'))) { $subOpen = true; break; }
                                    }
                                @endphp
                                <div x-data="{ subOpen: {{ $subOpen ? 'true' : 'false' }} }" class="border-b border-white/5 last:border-none">
                                    <button @click="subOpen = !subOpen" class="sidebar-group-btn w-full flex items-center justify-between uppercase tracking-widest text-white/70 hover:text-white transition-all duration-200">
                                        <span class="font-bold">{{ $sub['label'] }}</span>
                                        <i class="fa fa-angle-down text-[9px] transition-transform duration-200" :class="subOpen ? 'transform rotate-180' : ''"></i>
                                    </button>
                                    <div x-show="subOpen" class="bg-black/15">
                                        @foreach($sub['items'] as $item)
                                            <a href="{{ $item['url'] }}" class="sidebar-nested-sub-item block transition-all duration-200 {{ Request::is(trim($item['url'], '/')) ? 'active-sub-link' : 'sub-link' }} uppercase tracking-widest">
                                                <i class="fa fa-circle-o mr-1.5 opacity-40" style="font-size: 6px;"></i> {{ $item['label'] }}
                                            </a>
                                        @endforeach
                                    </div>
                                </div>
                            @else
                                <a href="{{ $sub['url'] ?? '#' }}" class="sidebar-sub-item block transition-all duration-200 {{ isset($sub['url']) && Request::is(trim($sub['url'], '/')) ? 'active-sub-link' : 'sub-link' }} uppercase tracking-widest border-b border-white/5 last:border-none">
                                    {{ $sub['label'] }}
                                </a>
                            @endif
                        @endforeach
                    </div>
                </div>
                @endif
                @endforeach

                {{-- Support Center (Tenant Staff & Admins) --}}
                @if(auth()->check() && !auth()->user()->isSuperAdmin())
                <div class="relative mt-1 pt-1" style="border-top: 1px solid rgba(255,255,255,0.05);">
                    <a href="{{ route('support.tickets.index') }}"
                       class="sidebar-nav-item w-full flex items-center transition-all duration-200 nav-link {{ Request::is('support/tickets*') ? 'active-link' : '' }}"
                       :class="isCollapsed ? 'justify-center px-0' : 'justify-between px-4'"
                       style="text-decoration: none;">
                        <div class="flex items-center" :class="isCollapsed ? 'justify-center w-full' : ''">
                            <i class="fa fa-life-ring text-center text-[14px] opacity-70" :class="isCollapsed ? '!mr-0 !w-auto' : 'mr-3 w-5'"></i>
                            <span x-show="!isCollapsed" class="uppercase tracking-widest font-bold">Support Center</span>
                        </div>
                    </a>
                </div>
                @endif


                @if($type === 'admin')
                <!-- Intelligence Section -->
                <div x-show="!isCollapsed" class="sidebar-header-label uppercase tracking-widest border-b border-white/10 mb-2">Intelligence</div>

                <!-- Settings Menu with Accounting Submenu -->
                <div x-data="{ hovered: false }"
                     @mouseenter="if(isCollapsed) hovered = true"
                     @mouseleave="hovered = false"
                     class="relative">
                    <button @click="toggleMenu('settings-menu')"
                            class="sidebar-nav-item w-full flex items-center transition-all duration-200 nav-link"
                            :class="[
                                isCollapsed ? 'justify-center px-0' : 'justify-between px-4',
                                openMenus.includes('settings-menu') ? 'bg-white/10 text-white' : ''
                            ]">
                        <div class="flex items-center" :class="isCollapsed ? 'justify-center w-full' : ''">
                            <i class="fa fa-cogs text-center text-[14px] opacity-70" :class="isCollapsed ? '!mr-0 !w-auto' : 'mr-3 w-5'"></i>
                            <span x-show="!isCollapsed" class="uppercase tracking-widest font-bold">Settings</span>
                        </div>
                        <i class="sidebar-dropdown-icon fa fa-angle-right text-[11px] opacity-60 transition-transform duration-200" 
                           :class="openMenus.includes('settings-menu') ? 'transform rotate-90 opacity-100' : ''" 
                           x-show="!isCollapsed"></i>
                    </button>
                    <div x-show="(!isCollapsed && openMenus.includes('settings-menu')) || (isCollapsed && hovered)"
                         :class="isCollapsed ? 'collapsed-floating-submenu collapsed-floating-submenu-bottom' : ''"
                         style="background-color: #3b4b7a !important; border-top: 1px solid rgba(255,255,255,0.05); z-index: 99999;">
                        
                        <!-- Accounting Nested Submenu -->
                        @php
                            $accountingOpen = Request::is('accounting/currency-table') || Request::is('accounting/bank-list') || Request::is('accounting/billing-code-list') || Request::is('accounting/gl-code-list');
                        @endphp
                        <div x-data="{ subOpen: {{ $accountingOpen ? 'true' : 'false' }} }" class="border-b border-white/5 last:border-none">
                            <button @click="subOpen = !subOpen" class="sidebar-group-btn w-full flex items-center justify-between uppercase tracking-widest text-white/70 hover:text-white transition-all duration-200">
                                <span class="font-bold">Accounting</span>
                                <i class="fa fa-angle-down text-[9px] transition-transform duration-200" :class="subOpen ? 'transform rotate-180' : ''"></i>
                            </button>
                            <div x-show="subOpen" class="bg-black/15">
                                <a href="/accounting/currency-table" class="sidebar-nested-sub-item block transition-all duration-200 {{ Request::is('accounting/currency-table') ? 'active-sub-link' : 'sub-link' }} uppercase tracking-widest">
                                    <i class="fa fa-circle-o mr-1.5 opacity-40" style="font-size: 6px;"></i> Currency Table
                                </a>
                                <a href="/accounting/bank-list" class="sidebar-nested-sub-item block transition-all duration-200 {{ Request::is('accounting/bank-list') ? 'active-sub-link' : 'sub-link' }} uppercase tracking-widest">
                                    <i class="fa fa-circle-o mr-1.5 opacity-40" style="font-size: 6px;"></i> Bank List
                                </a>
                                <a href="/accounting/billing-code-list" class="sidebar-nested-sub-item block transition-all duration-200 {{ Request::is('accounting/billing-code-list') ? 'active-sub-link' : 'sub-link' }} uppercase tracking-widest">
                                    <i class="fa fa-circle-o mr-1.5 opacity-40" style="font-size: 6px;"></i> Billing Code
                                </a>
                                <a href="/accounting/gl-code-list" class="sidebar-nested-sub-item block transition-all duration-200 {{ Request::is('accounting/gl-code-list') ? 'active-sub-link' : 'sub-link' }} uppercase tracking-widest">
                                    <i class="fa fa-circle-o mr-1.5 opacity-40" style="font-size: 6px;"></i> G/L Code
                                </a>
                            </div>
                        </div>
                        
                        <!-- General Configuration (Timezone & Company Profile) -->
                        <a href="{{ route('settings.general') }}" class="sidebar-sub-item block transition-all duration-200 {{ Request::is('settings/general*') || Request::is('settings/company*') ? 'active-sub-link' : 'sub-link' }} uppercase tracking-widest border-b border-white/5 last:border-none">
                            <i class="fa fa-sliders mr-2" style="font-size: 9px;"></i> General Configuration
                        </a>

                        <!-- To Do List Link -->
                        <a href="/settings/todo-list" class="sidebar-sub-item block transition-all duration-200 {{ Request::is('settings/todo-list*') ? 'active-sub-link' : 'sub-link' }} uppercase tracking-widest border-b border-white/5 last:border-none">
                            <i class="fa fa-check-square-o mr-2" style="font-size: 9px;"></i> To Do List
                        </a>
                        
                        <!-- Container TP/SZ Link -->
                        <a href="/settings/container-types" class="sidebar-sub-item block transition-all duration-200 {{ Request::is('settings/container-types*') ? 'active-sub-link' : 'sub-link' }} uppercase tracking-widest border-b border-white/5 last:border-none">
                            <i class="fa fa-cube mr-2" style="font-size: 9px;"></i> Container TP/SZ
                        </a>
                        
                        <!-- Freight Default Values Link -->
                        <a href="/settings/freight-default-values" class="sidebar-sub-item block transition-all duration-200 {{ Request::is('settings/freight-default-values*') ? 'active-sub-link' : 'sub-link' }} uppercase tracking-widest border-b border-white/5 last:border-none">
                            <i class="fa fa-calculator mr-2" style="font-size: 9px;"></i> Freight Default Value
                        </a>
                        
                        <!-- User Management Link -->
                        <a href="/settings/user-management" class="sidebar-sub-item block transition-all duration-200 {{ Request::is('settings/user-management*') ? 'active-sub-link' : 'sub-link' }} uppercase tracking-widest border-b border-white/5 last:border-none">
                            <i class="fa fa-users mr-2" style="font-size: 9px;"></i> User Management
                        </a>

                        <!-- Roles & Permissions Submenu -->
                        @php
                            $rolesOpen = Request::is('settings/roles*');
                        @endphp
                        <div x-data="{ roleSubOpen: {{ $rolesOpen ? 'true' : 'false' }} }" class="border-b border-white/5 last:border-none">
                            <button @click="roleSubOpen = !roleSubOpen" class="sidebar-group-btn w-full flex items-center justify-between uppercase tracking-widest text-white/70 hover:text-white transition-all duration-200">
                                <span class="font-bold"><i class="fa fa-shield mr-2" style="font-size: 9px;"></i> Roles & Permissions</span>
                                <i class="fa fa-chevron-down text-[7px] transition-transform duration-200" :class="roleSubOpen ? 'transform rotate-180' : ''"></i>
                            </button>
                            <div x-show="roleSubOpen" class="bg-black/15">
                                <a href="{{ route('settings.roles.index') }}" class="sidebar-nested-sub-item block transition-all duration-200 {{ Request::is('settings/roles') ? 'active-sub-link' : 'sub-link' }} uppercase tracking-widest">
                                    <i class="fa fa-circle-o mr-1.5 opacity-40" style="font-size: 6px;"></i> Role Management
                                </a>
                                <a href="{{ route('settings.roles.matrix') }}" class="sidebar-nested-sub-item block transition-all duration-200 {{ Request::is('settings/roles/matrix*') ? 'active-sub-link' : 'sub-link' }} uppercase tracking-widest">
                                    <i class="fa fa-circle-o mr-1.5 opacity-40" style="font-size: 6px;"></i> Permission Matrix
                                </a>
                            </div>
                        </div>
                        
                        <!-- Shipment Memo Auto-Load Link -->
                        <a href="/settings/shipment-memo-auto-load" class="sidebar-sub-item block transition-all duration-200 {{ Request::is('settings/shipment-memo-auto-load*') ? 'active-sub-link' : 'sub-link' }} uppercase tracking-widest border-b border-white/5 last:border-none">
                            <i class="fa fa-file-text-o mr-2" style="font-size: 9px;"></i> Shipment Memo Auto-Load
                        </a>
                        
                        <!-- AWB No. Management Link -->
                        <a href="/settings/awb-management" class="sidebar-sub-item block transition-all duration-200 {{ Request::is('settings/awb-management*') ? 'active-sub-link' : 'sub-link' }} uppercase tracking-widest border-b border-white/5 last:border-none">
                            <i class="fa fa-barcode mr-2" style="font-size: 9px;"></i> AWB No. Management
                        </a>

                        <!-- Frexo AI Credits & Billing Link -->
                        <a href="{{ route('settings.ai-credits') }}" class="sidebar-sub-item block transition-all duration-200 {{ Request::is('settings/ai-credits*') ? 'active-sub-link' : 'sub-link' }} uppercase tracking-widest border-b border-white/5 last:border-none">
                            <i class="fa fa-bolt mr-2 text-amber-400" style="font-size: 9px;"></i> Frexo AI & Credits
                        </a>

                        <!-- Integrations & API Keys Link -->
                        <a href="{{ route('settings.integrations') }}" class="sidebar-sub-item block transition-all duration-200 {{ Request::is('settings/integrations*') ? 'active-sub-link' : 'sub-link' }} uppercase tracking-widest border-b border-white/5 last:border-none">
                            <i class="fa fa-plug mr-2 text-cyan-400" style="font-size: 9px;"></i> Integrations & API
                        </a>
                        
                        {{-- HBL Templates Link - hidden in sidebar (route still works at /settings/hbl-templates; uncomment to show again)
                        <a href="{{ route('settings.hbl-templates') }}" class="sidebar-sub-item block transition-all duration-200 {{ Request::is('settings/hbl-templates*') ? 'active-sub-link' : 'sub-link' }} uppercase tracking-widest border-b border-white/5 last:border-none">
                            <i class="fa fa-file-text mr-2" style="font-size: 9px;"></i> HBL Templates
                        </a>
                        --}}
                        
                    </div>
                </div>

                <a href="/useful-links" class="sidebar-nav-item flex items-center transition-all duration-200 {{ request()->is('useful-links*') ? 'active-link' : 'nav-link' }}" style="text-decoration: none;" :class="isCollapsed ? 'justify-center px-0' : 'px-4'">
                    <div class="flex items-center" :class="isCollapsed ? 'justify-center w-full' : ''">
                        <i class="fa fa-link text-center text-[14px] opacity-70" :class="isCollapsed ? '!mr-0 !w-auto' : 'mr-3 w-5'"></i>
                        <span x-show="!isCollapsed" class="uppercase tracking-widest font-bold">Useful Links</span>
                    </div>
                </a>
                @endif

            </nav>
        </div>
    </div>
</aside>

<style>
.sidebar-header-label {
    color: #c3cbe4 !important;
    font-size: 9px !important;
    font-weight: 800 !important;
    padding: 16px 16px 6px 16px !important;
    letter-spacing: 0.08em !important;
}

.sidebar-nav-item {
    padding-left: 16px !important;
    padding-right: 16px !important;
    padding-top: 11px !important;
    padding-bottom: 11px !important;
    font-size: 11px !important;
    letter-spacing: 0.025em !important;
}
.sidebar-nav-item i {
    font-size: 13.5px !important;
}

.sidebar-sub-item {
    padding-left: 40px !important;
    padding-right: 14px !important;
    padding-top: 9px !important;
    padding-bottom: 9px !important;
    font-size: 10px !important;
    text-decoration: none !important;
    overflow: hidden !important;
    text-overflow: ellipsis !important;
    white-space: nowrap !important;
    max-width: 100% !important;
}

.sidebar-group-btn {
    padding-left: 40px !important;
    padding-right: 14px !important;
    padding-top: 8.5px !important;
    padding-bottom: 8.5px !important;
    font-size: 9.5px !important;
}

.sidebar-nested-sub-item {
    padding-left: 52px !important;
    padding-right: 14px !important;
    padding-top: 7.5px !important;
    padding-bottom: 7.5px !important;
    font-size: 9px !important;
    text-decoration: none !important;
    overflow: hidden !important;
    text-overflow: ellipsis !important;
    white-space: nowrap !important;
    max-width: 100% !important;
}

.nav-link {
    color: #c3cbe4 !important;
}
.nav-link:hover {
    background-color: rgba(255,255,255,0.1) !important;
    color: #ffffff !important;
}
.active-link {
    background-color: rgba(255,255,255,0.15) !important;
    color: #ffffff !important;
    border-left: 3px solid #60a5fa !important;
}
.sub-link {
    color: #d1d7ec !important;
    font-weight: 500 !important;
    letter-spacing: 0.02em !important;
}
.sub-link:hover {
    color: #ffffff !important;
    background-color: rgba(255,255,255,0.08) !important;
}
.active-sub-link {
    color: #ffffff !important;
    font-weight: 700 !important;
    letter-spacing: 0.02em !important;
    background-color: rgba(255,255,255,0.18) !important;
    border-left: 3px solid #60a5fa !important;
}

/* Medium / Standard Laptop & Desktop screens */
@media (min-height: 950px) {
    .sidebar-header-label {
        padding: 20px 16px 6px 16px !important;
        font-size: 9.5px !important;
    }
    .sidebar-nav-item {
        padding-top: 12.5px !important;
        padding-bottom: 12.5px !important;
        font-size: 11.5px !important;
    }
    .sidebar-nav-item i {
        font-size: 14px !important;
    }
    .sidebar-sub-item {
        padding-top: 10px !important;
        padding-bottom: 10px !important;
        font-size: 10.5px !important;
    }
    .sidebar-group-btn {
        padding-top: 9px !important;
        padding-bottom: 9px !important;
        font-size: 10px !important;
    }
    .sidebar-nested-sub-item {
        padding-top: 8px !important;
        padding-bottom: 8px !important;
        font-size: 9.5px !important;
    }
}

/* Large / High Resolution screens (1080p+) */
@media (min-height: 1100px) {
    .sidebar-header-label {
        padding: 22px 16px 8px 16px !important;
        font-size: 10px !important;
    }
    .sidebar-nav-item {
        padding-top: 14px !important;
        padding-bottom: 14px !important;
        font-size: 12px !important;
    }
    .sidebar-nav-item i {
        font-size: 14.5px !important;
    }
    .sidebar-sub-item {
        padding-top: 11px !important;
        padding-bottom: 11px !important;
        font-size: 11px !important;
    }
    .sidebar-group-btn {
        padding-top: 10px !important;
        padding-bottom: 10px !important;
        font-size: 10.5px !important;
    }
    .sidebar-nested-sub-item {
        padding-top: 9px !important;
        padding-bottom: 9px !important;
        font-size: 10px !important;
    }
}

.custom-sidebar-scrollbar::-webkit-scrollbar {
    width: 4px;
}
.custom-sidebar-scrollbar::-webkit-scrollbar-track {
    background: transparent;
}
.custom-sidebar-scrollbar::-webkit-scrollbar-thumb {
    background: rgba(255, 255, 255, 0.15);
    border-radius: 4px;
}
.custom-sidebar-scrollbar:hover::-webkit-scrollbar-thumb {
    background: rgba(255, 255, 255, 0.35);
}
.custom-sidebar-scrollbar {
    scrollbar-width: thin;
    scrollbar-color: rgba(255, 255, 255, 0.2) transparent;
}

/* ==========================================================================
   Sidebar Collapsed Rail Mode — Strict Icon Alignment & No Dropdown Chevrons
   ========================================================================== */
body.sidebar-collapsed aside nav .sidebar-header-label {
    display: none !important;
}

body.sidebar-collapsed aside nav a.sidebar-nav-item,
body.sidebar-collapsed aside nav button.sidebar-nav-item,
body.sidebar-collapsed aside nav .sidebar-nav-item {
    display: flex !important;
    justify-content: center !important;
    align-items: center !important;
    padding: 0 !important;
    margin: 0 !important;
    height: 40px !important;
    width: 60px !important;
    min-width: 60px !important;
    max-width: 60px !important;
    border-left: none !important;
    text-align: center !important;
}

body.sidebar-collapsed aside nav .sidebar-nav-item .flex,
body.sidebar-collapsed aside nav .sidebar-nav-item > div {
    display: flex !important;
    justify-content: center !important;
    align-items: center !important;
    width: 100% !important;
    height: 100% !important;
    margin: 0 !important;
    padding: 0 !important;
}

body.sidebar-collapsed aside nav .sidebar-nav-item i {
    font-size: 14.5px !important;
    margin: 0 !important;
    padding: 0 !important;
    text-align: center !important;
    display: inline-flex !important;
    justify-content: center !important;
    align-items: center !important;
    width: 20px !important;
    height: 20px !important;
    min-width: 20px !important;
    min-height: 20px !important;
    max-width: 20px !important;
    max-height: 20px !important;
    opacity: 0.75 !important;
}

body.sidebar-collapsed aside nav .sidebar-nav-item:hover i,
body.sidebar-collapsed aside nav .sidebar-nav-item.active-link i {
    opacity: 1 !important;
}

/* Strictly hide all dropdown chevrons and labels on the collapsed rail */
body.sidebar-collapsed aside nav i.sidebar-dropdown-icon,
body.sidebar-collapsed aside nav .sidebar-nav-item > i.fa-angle-right,
body.sidebar-collapsed aside nav .sidebar-nav-item > i.fa-angle-down,
body.sidebar-collapsed aside nav i.fa-angle-right,
body.sidebar-collapsed aside nav i.fa-angle-down,
body.sidebar-collapsed aside nav span {
    display: none !important;
    visibility: hidden !important;
    width: 0 !important;
    height: 0 !important;
    opacity: 0 !important;
    pointer-events: none !important;
}

/* BUT re-enable spans and sub-arrows inside floating popup submenus when hovering on collapsed rail */
body.sidebar-collapsed .collapsed-floating-submenu span {
    display: inline-block !important;
    visibility: visible !important;
    width: auto !important;
    height: auto !important;
    opacity: 1 !important;
}
body.sidebar-collapsed .collapsed-floating-submenu i.fa-angle-right,
body.sidebar-collapsed .collapsed-floating-submenu i.fa-angle-down {
    display: inline-block !important;
    visibility: visible !important;
    width: auto !important;
    height: auto !important;
    opacity: 0.6 !important;
}
</style>