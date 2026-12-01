<x-layout>
    @push('styles')
    <x-list-styles />
    <style>
        .role-badge {
            display: inline-flex;
            align-items: center;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }
    </style>
    @endpush

    <div class="px-4 py-3 bg-[#f0f2f5] min-h-screen">
        {{-- Breadcrumb & Title Bar --}}
        <div class="flex items-center justify-between mb-3 bg-white px-4 py-2.5 rounded shadow-xs border border-gray-200">
            <div class="flex items-center gap-2">
                <i class="fa fa-shield text-[#405189] text-base"></i>
                <div>
                    <h1 class="text-sm font-bold text-gray-800 leading-tight">Roles & Access Control</h1>
                    <p class="text-[10px] text-gray-500">Manage organizational security roles and operational permissions for your company staff</p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('settings.user-management') }}" class="px-2.5 py-1 text-[11px] font-semibold text-gray-700 bg-gray-50 border border-gray-300 rounded hover:bg-gray-100 transition-colors">
                    <i class="fa fa-users mr-1 text-gray-500"></i> User Accounts
                </a>
                <a href="{{ route('settings.roles.matrix') }}" class="px-3 py-1 text-[11px] font-semibold text-white bg-[#0ab39c] rounded hover:bg-[#099885] transition-colors shadow-xs">
                    <i class="fa fa-th mr-1"></i> Permission Matrix
                </a>
            </div>
        </div>

        {{-- Flash Messages --}}
        @if(session('success'))
        <div class="mb-3 px-3 py-2 bg-emerald-50 border border-emerald-200 rounded text-emerald-800 text-xs flex items-center justify-between">
            <span><i class="fa fa-check-circle mr-1.5 text-emerald-600"></i> {{ session('success') }}</span>
            <button onclick="this.parentElement.remove()" class="text-emerald-700 hover:text-emerald-900 font-bold">&times;</button>
        </div>
        @endif

        {{-- Main Table Container --}}
        <div class="bg-white border border-gray-200 rounded shadow-xs overflow-hidden">
            <div class="px-3 py-2 border-b border-gray-200 bg-gray-50 flex items-center justify-between flex-wrap gap-2">
                <div class="flex items-center gap-2">
                    <span class="text-xs font-bold text-gray-700 uppercase tracking-wider">Company Roles</span>
                    <span class="text-[10px] font-bold px-2 py-0.5 bg-indigo-100 text-indigo-700 rounded-full">{{ $roles->total() }} Roles Configured</span>
                </div>
                <form method="GET" action="{{ route('settings.roles.index') }}" class="flex items-center gap-1.5 m-0">
                    <div class="relative">
                        <input type="text" name="search" value="{{ request('search') }}" placeholder="Filter roles..."
                               class="h-7 w-48 pl-7 pr-2 text-xs border border-gray-300 rounded focus:border-[#405189] focus:outline-none">
                        <i class="fa fa-search absolute left-2.5 top-2 text-gray-400 text-xs"></i>
                    </div>
                    @if(request('search'))
                    <a href="{{ route('settings.roles.index') }}" class="h-7 px-2 flex items-center text-xs text-gray-500 hover:text-gray-800">Clear</a>
                    @endif
                </form>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="bg-gray-100/70 border-b border-gray-200 text-gray-600 font-semibold uppercase text-[10px]">
                            <th class="py-2.5 px-3 w-12 text-center border-r border-gray-200">#</th>
                            <th class="py-2.5 px-3 border-r border-gray-200">Role Title & Responsibility</th>
                            <th class="py-2.5 px-3 w-36 text-center border-r border-gray-200">Permissions Count</th>
                            <th class="py-2.5 px-3 w-32 text-center border-r border-gray-200">Staff Assigned</th>
                            <th class="py-2.5 px-3 w-32 text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @php
                            $roleMeta = [
                                'SuperAdmin' => ['icon' => 'fa-star', 'color' => '#6b21a8', 'bg' => '#f3e8ff', 'desc' => 'Multi-Tenant Platform SaaS Operator'],
                                'Admin' => ['icon' => 'fa-briefcase', 'color' => '#3730a3', 'bg' => '#e0e7ff', 'desc' => 'Company Organization Administrator'],
                                'Operation' => ['icon' => 'fa-cogs', 'color' => '#0369a1', 'bg' => '#e0f2fe', 'desc' => 'Multimodal Freight Operations Management'],
                                'Ocean Freight Operator' => ['icon' => 'fa-ship', 'color' => '#0284c7', 'bg' => '#e0f2fe', 'desc' => 'FCL/LCL Container Shipments & B/L Execution'],
                                'Air Cargo Specialist' => ['icon' => 'fa-plane', 'color' => '#5b21b6', 'bg' => '#ede9fe', 'desc' => 'Air Flight Bookings & IATA Regulations'],
                                'Customs Broker' => ['icon' => 'fa-file-text-o', 'color' => '#b45309', 'bg' => '#fef3c7', 'desc' => 'Customs Clearance & Tariff Compliance'],
                                'Freight Accountant' => ['icon' => 'fa-money', 'color' => '#15803d', 'bg' => '#dcfce7', 'desc' => 'Invoicing, Billing, AP/AR & Ledger Reconciliation'],
                                'Customer' => ['icon' => 'fa-user', 'color' => '#92400e', 'bg' => '#fef3c7', 'desc' => 'Client & Shipper Portal Access'],
                            ];
                        @endphp

                        @forelse($roles as $role)
                        @php
                            $meta = $roleMeta[$role->name] ?? ['icon' => 'fa-shield', 'color' => '#475569', 'bg' => '#f1f5f9', 'desc' => 'Operational Security Role'];
                        @endphp
                        <tr class="hover:bg-blue-50/40 transition-colors">
                            <td class="py-2.5 px-3 text-center text-gray-400 font-mono text-[11px] border-r border-gray-100">
                                {{ $role->id }}
                            </td>
                            <td class="py-2.5 px-3 border-r border-gray-100">
                                <div class="flex items-center gap-2.5">
                                    <div class="w-7 h-7 rounded flex items-center justify-center text-xs" style="background: {{ $meta['bg'] }}; color: {{ $meta['color'] }};">
                                        <i class="fa {{ $meta['icon'] }}"></i>
                                    </div>
                                    <div>
                                        <div class="font-bold text-gray-800 text-[11px]">{{ $role->name }}</div>
                                        <div class="text-[10px] text-gray-500">{{ $meta['desc'] }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="py-2.5 px-3 text-center border-r border-gray-100">
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-gray-100 text-gray-700">
                                    {{ $role->permissions_count }} privileges
                                </span>
                            </td>
                            <td class="py-2.5 px-3 text-center border-r border-gray-100">
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $role->company_users_count > 0 ? 'bg-blue-50 text-blue-700 border border-blue-200' : 'bg-gray-50 text-gray-400' }}">
                                    {{ $role->company_users_count }} users
                                </span>
                            </td>
                            <td class="py-2.5 px-3 text-center">
                                <a href="{{ route('settings.roles.matrix') }}" class="px-2.5 py-1 text-[10px] font-semibold text-[#405189] hover:bg-blue-50 rounded border border-blue-200 transition-colors inline-flex items-center gap-1">
                                    <i class="fa fa-pencil"></i> Configure
                                </a>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="5" class="py-8 text-center text-gray-400 text-xs">
                                No security roles found.
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($roles->hasPages())
            <div class="px-3 py-2 border-t border-gray-200 bg-gray-50">
                {{ $roles->links() }}
            </div>
            @endif
        </div>
    </div>
</x-layout>
