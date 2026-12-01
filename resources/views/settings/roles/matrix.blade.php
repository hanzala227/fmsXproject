<x-layout>
    @push('styles')
    <x-list-styles />
    <style>
        .perm-matrix-table th, .perm-matrix-table td {
            border: 1px solid #e2e8f0;
        }
        .perm-checkbox {
            cursor: pointer;
            width: 14px;
            height: 14px;
            accent-color: #0ab39c;
        }
    </style>
    @endpush

    <div class="px-4 py-3 bg-[#f0f2f5] min-h-screen">
        {{-- Header Bar --}}
        <div class="flex items-center justify-between mb-3 bg-white px-4 py-2.5 rounded shadow-xs border border-gray-200">
            <div class="flex items-center gap-2">
                <i class="fa fa-th text-[#405189] text-base"></i>
                <div>
                    <h1 class="text-sm font-bold text-gray-800 leading-tight">Role Permission Assignment Matrix</h1>
                    <p class="text-[10px] text-gray-500">Configure operational module access across all organizational roles</p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('settings.roles.index') }}" class="px-2.5 py-1 text-[11px] font-semibold text-gray-700 bg-gray-50 border border-gray-300 rounded hover:bg-gray-100 transition-colors">
                    <i class="fa fa-arrow-left mr-1 text-gray-500"></i> Roles List
                </a>
                <button form="matrix-form" type="submit" class="px-3 py-1 text-[11px] font-semibold text-white bg-[#0ab39c] rounded hover:bg-[#099885] transition-colors shadow-xs flex items-center gap-1.5 cursor-pointer">
                    <i class="fa fa-save"></i> Save Changes
                </button>
            </div>
        </div>

        {{-- Flash Messages --}}
        @if(session('success'))
        <div class="mb-3 px-3 py-2 bg-emerald-50 border border-emerald-200 rounded text-emerald-800 text-xs flex items-center justify-between">
            <span><i class="fa fa-check-circle mr-1.5 text-emerald-600"></i> {{ session('success') }}</span>
            <button onclick="this.parentElement.remove()" class="text-emerald-700 hover:text-emerald-900 font-bold">&times;</button>
        </div>
        @endif

        {{-- Matrix Form & Table --}}
        <div class="bg-white border border-gray-200 rounded shadow-xs overflow-hidden">
            <form id="matrix-form" action="{{ route('settings.roles.matrix.update') }}" method="POST">
                @csrf

                <div class="overflow-x-auto max-h-[75vh]">
                    <table class="w-full text-left text-xs border-collapse perm-matrix-table">
                        <thead class="sticky top-0 bg-gray-50 z-20 shadow-xs">
                            <tr class="bg-gray-100/90 text-gray-700 uppercase text-[10px] font-bold">
                                <th class="p-2.5 min-w-[240px] sticky left-0 bg-gray-100 z-30 border-r-2 border-gray-300">
                                    Operational Module \ Role
                                </th>
                                @foreach($roles as $role)
                                <th class="p-2 text-center min-w-[120px]">
                                    <div class="font-bold text-gray-800 text-[11px]">{{ $role->name }}</div>
                                    <button type="button" onclick="toggleColumn({{ $role->id }})" class="mt-1 text-[9px] font-normal text-indigo-600 hover:underline">Toggle All</button>
                                </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($permissionsGrouped as $module => $modulePerms)
                            {{-- Module Section Header --}}
                            <tr class="bg-slate-100/80 font-bold text-gray-700 text-[11px]">
                                <td colspan="{{ count($roles) + 1 }}" class="py-2 px-3 bg-slate-100 border-y border-gray-300">
                                    <i class="fa fa-folder-open-o text-[#405189] mr-1.5"></i> {{ $module }}
                                    <span class="text-[9px] font-normal text-gray-500 ml-2">({{ count($modulePerms) }} privileges)</span>
                                </td>
                            </tr>

                            {{-- Permission Rows --}}
                            @foreach($modulePerms as $perm)
                            <tr class="hover:bg-blue-50/30 transition-colors">
                                <td class="py-2 px-3 sticky left-0 bg-white hover:bg-blue-50/30 z-10 border-r-2 border-gray-300">
                                    <div class="font-semibold text-gray-800 text-[11px]">{{ $perm->name }}</div>
                                    @if($perm->guard_name !== 'web')
                                    <div class="text-[9px] text-gray-400">Guard: {{ $perm->guard_name }}</div>
                                    @endif
                                </td>
                                @foreach($roles as $role)
                                @php
                                    $hasPerm = isset($rolePermMap[$role->id][$perm->id]);
                                    $isAdmin = ($role->name === 'Admin');
                                @endphp
                                <td class="py-2 px-2 text-center">
                                    <input type="checkbox"
                                           name="matrix[{{ $role->id }}][{{ $perm->id }}]"
                                           value="1"
                                           class="perm-checkbox col-role-{{ $role->id }}"
                                           {{ $hasPerm ? 'checked' : '' }}>
                                </td>
                                @endforeach
                            </tr>
                            @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="p-3 bg-gray-50 border-t border-gray-200 flex items-center justify-between">
                    <span class="text-[11px] text-gray-500"><i class="fa fa-info-circle mr-1"></i> Permissions are applied immediately across all active users in the company.</span>
                    <button type="submit" class="px-4 py-1.5 text-xs font-semibold text-white bg-[#0ab39c] rounded hover:bg-[#099885] transition-colors shadow-xs flex items-center gap-1.5 cursor-pointer">
                        <i class="fa fa-save"></i> Save Permission Matrix
                    </button>
                </div>
            </form>
        </div>
    </div>

    @push('scripts')
    <script>
        function toggleColumn(roleId) {
            const boxes = document.querySelectorAll('.col-role-' + roleId);
            if (!boxes.length) return;
            const anyUnchecked = Array.from(boxes).some(b => !b.checked);
            boxes.forEach(b => b.checked = anyUnchecked);
        }
    </script>
    @endpush
</x-layout>
