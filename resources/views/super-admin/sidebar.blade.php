<aside class="flex-shrink-0 h-full" style="background: #405189; width: 220px; flex-shrink: 0; height: 100%;">
    <div class="flex flex-col h-full" style="background: #405189; color: #fff;">
        {{-- Logo Area --}}
        <div style="height: 50px; display: flex; align-items: center; padding: 0 16px; border-bottom: 1px solid rgba(255,255,255,0.1); justify-content: space-between;">
            <a href="{{ route('super-admin.dashboard') }}" style="color: #fff; text-decoration: none; font-size: 11px; font-weight: 700; letter-spacing: 2px; text-transform: uppercase;">
                FMS <span style="color: #0ab39c; font-size: 8px; vertical-align: super;">ADMIN</span>
            </a>
            <button onclick="document.body.classList.remove('sidebar-mobile-open')" class="md:hidden" style="background: none; border: none; color: rgba(255,255,255,0.6); font-size: 14px; cursor: pointer;">
                <i class="fa fa-times"></i>
            </button>
        </div>

        {{-- Navigation --}}
        <nav class="flex-1 overflow-y-auto sidebar-no-scrollbar" style="padding: 12px 0;">
            @php
                $menuGroups = [
                    'Core' => [
                        [
                            'label' => 'Dashboard', 'icon' => 'fa-dashboard', 'route' => 'super-admin.dashboard', 'match' => 'super-admin', 'perm' => 'superadmin.dashboard',
                            'sub' => []
                        ],
                        [
                            'label' => 'Companies', 'icon' => 'fa-building', 'route' => 'super-admin.companies.index', 'match' => ['super-admin/companies', 'super-admin/branches'], 'perm' => 'superadmin.companies',
                            'sub' => [
                                ['label' => 'All Companies', 'route' => 'super-admin.companies.index', 'params' => []],
                                ['label' => 'Add New Company', 'route' => 'super-admin.companies.create', 'params' => []],
                                ['label' => 'Branch Management', 'route' => 'super-admin.branches.index', 'params' => []],
                            ]
                        ],
                        [
                            'label' => 'Accounts & Access', 'icon' => 'fa-users', 'route' => 'super-admin.users.index', 'match' => 'super-admin/users', 'perm' => 'superadmin.users',
                            'sub' => [
                                ['label' => 'All Users', 'route' => 'super-admin.users.index', 'params' => []],
                            ]
                        ],
                    ],
                    'Operations' => [
                        [
                            'label' => 'Roles & Rules', 'icon' => 'fa-shield', 'route' => 'super-admin.roles.index', 'match' => 'super-admin/role', 'perm' => 'superadmin.roles',
                            'sub' => [
                                ['label' => 'Roles', 'route' => 'super-admin.roles.index'],
                                ['label' => 'Permissions', 'route' => 'super-admin.permissions.index'],
                                ['label' => 'Role Permissions', 'route' => 'super-admin.role-permissions.index'],
                            ]
                        ],
                        [
                            'label' => 'Bug Management', 'icon' => 'fa-bug', 'route' => 'super-admin.bugs.index', 'match' => 'super-admin/bugs', 'perm' => 'superadmin.bugs',
                            'sub' => [
                                ['label' => 'All Reported Bugs', 'route' => 'super-admin.bugs.index'],
                                ['label' => 'Urgent Triage', 'route' => 'super-admin.bugs.index', 'params' => ['tab' => 'urgent']],
                            ]
                        ],
                        [
                            'label' => 'Support Center', 'icon' => 'fa-life-ring', 'route' => 'super-admin.support-center.index', 'match' => 'super-admin/support-center', 'perm' => 'superadmin.support',
                            'sub' => [
                                ['label' => 'All Tickets', 'route' => 'super-admin.support-center.index'],
                                ['label' => 'Log New Ticket', 'route' => 'super-admin.support-center.create'],
                                ['label' => 'My Assigned Tickets', 'route' => 'super-admin.support-center.my-tickets'],
                                ['label' => 'SLA Management', 'route' => 'super-admin.support-center.sla-management'],
                                ['label' => 'Knowledge Base', 'route' => 'super-admin.support-center.knowledge-base'],
                            ]
                        ],
                    ],
                    'Platform' => [
                        [
                            'label' => 'Module Management', 'icon' => 'fa-puzzle-piece', 'route' => 'super-admin.modules.index', 'match' => 'super-admin/modules', 'perm' => 'superadmin.settings',
                            'sub' => [
                                ['label' => 'All Modules', 'route' => 'super-admin.modules.index'],
                                ['label' => 'Module Packages', 'route' => 'super-admin.modules.packages'],
                                ['label' => 'Company Modules', 'route' => 'super-admin.modules.company'],
                                ['label' => 'Feature Flags', 'route' => 'super-admin.modules.feature-flags'],
                            ]
                        ],
                        [
                            'label' => 'Integration & API Management', 'icon' => 'fa-plug', 'route' => 'super-admin.carrier-tracking.index', 'match' => ['super-admin/carrier-tracking', 'super-admin/ai-settings', 'super-admin/integrations'], 'perm' => 'superadmin.integrations',
                            'sub' => [
                                ['label' => 'Carrier Tracking (ShipmentBeat)', 'route' => 'super-admin.carrier-tracking.index'],
                                ['label' => 'AI Engine API (Gemini)', 'route' => 'super-admin.ai-settings.index'],
                                ['label' => 'Frexo AI Credits & Pricing', 'route' => 'super-admin.ai-settings.credits'],
                                ['label' => 'API Keys & Webhooks', 'route' => 'super-admin.integrations.api-keys'],
                            ]
                        ],
                        [
                            'label' => 'HBL Print Alignment', 'icon' => 'fa-crosshairs', 'route' => 'super-admin.hbl-alignment.open', 'match' => 'super-admin/hbl-alignment', 'perm' => 'superadmin.settings',
                            'sub' => []
                        ],
                    ],
                    'System' => [
                        [
                            'label' => 'Billing & Plans', 'icon' => 'fa-credit-card', 'route' => 'super-admin.billing.index', 'match' => 'super-admin/billing', 'perm' => 'superadmin.billing',
                            'sub' => [
                                ['label' => 'Tenant Subscriptions', 'route' => 'super-admin.billing.index'],
                                ['label' => 'Commercial Packages', 'route' => 'super-admin.modules.packages'],
                            ]
                        ],
                        [
                            'label' => 'Release & System', 'icon' => 'fa-code-fork', 'route' => 'super-admin.releases.index', 'match' => 'super-admin/releases', 'perm' => 'superadmin.settings',
                            'sub' => [
                                ['label' => 'Releases & Updates', 'route' => 'super-admin.releases.index'],
                                ['label' => 'System Reports', 'route' => 'super-admin.dashboard.reports'],
                            ]
                        ],
                        [
                            'label' => 'Audit Log', 'icon' => 'fa-history', 'route' => 'super-admin.audit-log', 'match' => 'super-admin/audit-log', 'perm' => 'superadmin.audit',
                            'sub' => [
                                ['label' => 'Security Audit Trail', 'route' => 'super-admin.audit-log'],
                            ]
                        ],
                        [
                            'label' => 'Settings', 'icon' => 'fa-cog', 'route' => 'super-admin.settings.index', 'match' => 'super-admin/settings', 'perm' => 'superadmin.settings',
                            'sub' => [
                                ['label' => 'Platform & Security', 'route' => 'super-admin.settings.index'],
                            ]
                        ],
                    ]
                ];
                $currentUser = auth()->user();
            @endphp

            @foreach($menuGroups as $groupName => $items)
                @php
                    $visibleItems = collect($items)->filter(fn($i) => $currentUser && ($currentUser->isSuperAdmin() || $currentUser->can($i['perm'])));
                @endphp
                @if($visibleItems->isNotEmpty())
                <div style="padding: 12px 12px 4px; font-size: 9px; font-weight: 800; text-transform: uppercase; letter-spacing: 1.5px; color: rgba(195,203,228,0.7); margin-top: {{ $loop->first ? '0' : '8px' }};">
                    {{ $groupName }}
                </div>

                @foreach($visibleItems as $item)
                    @php
                        if (is_array($item['match'])) {
                            $isActive = false;
                            foreach ($item['match'] as $m) {
                                if (request()->is($m . '*')) {
                                    $isActive = true;
                                    break;
                                }
                            }
                        } else {
                            $isActive = $item['match'] === 'super-admin'
                                ? request()->is('super-admin') && !request()->is('super-admin/*')
                                : request()->is($item['match'] . '*');
                        }
                    @endphp
                    <div x-data="{ open: {{ $isActive ? 'true' : 'false' }} }" style="margin: 2px 8px;">
                        <a href="{{ $item['route'] !== '#' ? route($item['route']) : '#' }}"
                           @if($item['sub']) @click.prevent="open = !open" @endif
                           style="display: flex; align-items: center; justify-content: space-between; padding: 10px 12px; border-radius: 4px; font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.8px; text-decoration: none; transition: all 0.2s;
                           {{ $isActive ? 'background: rgba(255,255,255,0.12); color: #fff; border-left: 3px solid #0ab39c;' : 'color: rgba(195,203,228,0.85); border-left: 3px solid transparent;' }}"
                           onmouseover="if(!{{ $isActive ? 'true' : 'false' }}) { this.style.background='rgba(255,255,255,0.06)'; this.style.color='#fff'; }"
                           onmouseout="if(!{{ $isActive ? 'true' : 'false' }}) { this.style.background='transparent'; this.style.color='rgba(195,203,228,0.85)'; }">
                            <div style="display: flex; align-items: center;">
                                <i class="fa {{ $item['icon'] }}" style="width: 20px; text-align: center; font-size: 13px; margin-right: 10px; opacity: 0.9;"></i>
                                {{ $item['label'] }}
                            </div>
                            @if(count($item['sub']) > 0)
                                <i class="fa fa-angle-down" style="font-size: 14px; transition: transform 0.2s;" :style="open ? 'transform: rotate(180deg);' : ''"></i>
                            @endif
                        </a>
                        
                        @if(count($item['sub']) > 0)
                            <div x-show="open" x-collapse x-cloak style="padding-left: 32px; padding-top: 4px; padding-bottom: 4px; display: none;" :style="open ? 'display: block;' : 'display: none;'">
                                @foreach($item['sub'] as $sub)
                                    @php
                                        // A simple check if the current sub is active based on route and query param
                                        $isSubActive = false;
                                        if ($sub['route'] !== '#') {
                                            $isSubActive = request()->routeIs($sub['route']);
                                            if ($isSubActive && isset($sub['params']) && !empty($sub['params'])) {
                                                foreach($sub['params'] as $key => $val) {
                                                    if(request()->query($key) !== $val) $isSubActive = false;
                                                }
                                            } elseif ($isSubActive && !empty(request()->query())) {
                                                // If we're on the "All" link (no params specified in the sidebar item) 
                                                // but the URL has params (e.g. status=active), it's not active.
                                                if (empty($sub['params'])) {
                                                    $isSubActive = false;
                                                }
                                            }
                                        }
                                    @endphp
                                    <a href="{{ $sub['route'] !== '#' ? route($sub['route'], $sub['params'] ?? []) : '#' }}" 
                                       style="display: block; padding: 8px 12px; font-size: 10px; text-decoration: none; transition: color 0.2s;
                                       {{ $isSubActive ? 'color: #fff; font-weight: 600;' : 'color: rgba(195,203,228,0.7);' }}"
                                       onmouseover="this.style.color='#fff';"
                                       onmouseout="if(!{{ $isSubActive ? 'true' : 'false' }}) this.style.color='rgba(195,203,228,0.7)';">
                                        {{ $sub['label'] }}
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach
                @endif
            @endforeach

            {{-- Divider --}}
            <div style="margin: 16px 16px 8px; border-top: 1px solid rgba(255,255,255,0.08);"></div>
            <div style="padding: 0 12px 8px; font-size: 9px; font-weight: 800; text-transform: uppercase; letter-spacing: 1.5px; color: rgba(195,203,228,0.7);">
                Quick Links
            </div>

            <a href="/"
               style="display: flex; align-items: center; padding: 10px 16px; margin: 1px 8px; border-radius: 4px; font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.8px; text-decoration: none; color: rgba(195,203,228,0.85); transition: all 0.2s; border-left: 3px solid transparent;"
               onmouseover="this.style.background='rgba(255,255,255,0.06)'; this.style.color='#fff';"
               onmouseout="this.style.background='transparent'; this.style.color='rgba(195,203,228,0.85)';">
                <i class="fa fa-external-link" style="width: 20px; text-align: center; font-size: 13px; margin-right: 10px; opacity: 0.9;"></i>
                ERP Dashboard
            </a>
            
            <div style="height: 30px;"></div>
        </nav>

        {{-- Footer --}}
        <div style="padding: 12px 16px; border-top: 1px solid rgba(255,255,255,0.08); font-size: 9px; color: rgba(195,203,228,0.5); text-align: center; text-transform: uppercase; letter-spacing: 1px;">
            FreitX SaaS v2.0
        </div>
    </div>
</aside>
