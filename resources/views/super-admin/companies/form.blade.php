@extends('super-admin.layout')

@section('content')
<div style="padding: 16px 20px 100px; width: 100%;">
    {{-- Page Header --}}
    <div style="margin-bottom: 16px; display: flex; align-items: center; justify-content: space-between;">
        <div>
            <h1 style="font-size: 14px; font-weight: 600; color: #1e293b; margin: 0;">
                <i class="fa fa-{{ $company ? 'pencil' : 'plus-circle' }}" style="color: #405189; margin-right: 4px;"></i>
                {{ $company ? 'Edit Company' : 'Create New Company' }}
            </h1>
            <p style="font-size: 10px; color: #64748b; margin: 4px 0 0;">{{ $company ? 'Update company information and module access' : 'Set up a new company account with admin user' }}</p>
        </div>
        <a href="{{ route('super-admin.companies.index') }}" style="height: 28px; padding: 0 12px; display: inline-flex; align-items: center; gap: 4px; font-size: 10px; border: 1px solid #cbd5e1; border-radius: 3px; color: #475569; text-decoration: none; background: #fff;"
           onmouseover="this.style.background='#f8fafc'" onmouseout="this.style.background='#fff'">
            <i class="fa fa-arrow-left"></i> Back
        </a>
    </div>

    {{-- Validation Errors --}}
    @if(isset($errors) && $errors->any())
    <div style="margin-bottom: 12px; padding: 10px 14px; background: #fee2e2; border: 1px solid #fca5a5; border-radius: 4px;">
        <div style="font-size: 11px; font-weight: 600; color: #991b1b; margin-bottom: 4px;"><i class="fa fa-exclamation-triangle"></i> Please fix the following errors:</div>
        @foreach($errors->all() as $error)
        <div style="font-size: 10px; color: #b91c1c; padding-left: 16px;">• {{ $error }}</div>
        @endforeach
    </div>
    @endif

    <form method="POST" action="{{ $company ? route('super-admin.companies.update', $company) : route('super-admin.companies.store') }}">
        @csrf
        @if($company) @method('PUT') @endif

        {{-- Company Information --}}
        <div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; margin-bottom: 12px;">
            <div style="padding: 10px 14px; border-bottom: 1px solid #e2e8f0; font-size: 11px; font-weight: 600; color: #405189;">
                <i class="fa fa-building" style="margin-right: 4px;"></i> Company Information
            </div>
            <div style="padding: 14px; display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                <div>
                    <label style="display: block; font-size: 10px; font-weight: 600; color: #475569; margin-bottom: 3px;">Company Name <span style="color: #ef4444;">*</span></label>
                    <input type="text" name="company_name" value="{{ old('company_name', $company?->name) }}" required
                        style="width: 100%; height: 30px; padding: 0 10px; font-size: 11px; border: 1px solid #cbd5e1; border-radius: 3px; outline: none;"
                        @focus="$el.style.borderColor='#405189'" @blur="$el.style.borderColor='#cbd5e1'">
                </div>
                <div>
                    <label style="display: block; font-size: 10px; font-weight: 600; color: #475569; margin-bottom: 3px;">Legal Name</label>
                    <input type="text" name="legal_name" value="{{ old('legal_name', $company?->legal_name) }}"
                        style="width: 100%; height: 30px; padding: 0 10px; font-size: 11px; border: 1px solid #cbd5e1; border-radius: 3px; outline: none;" placeholder="e.g. ACME Corp Ltd.">
                </div>
                <div>
                    <label style="display: block; font-size: 10px; font-weight: 600; color: #475569; margin-bottom: 3px;">Company Code</label>
                    <input type="text" name="company_code" value="{{ old('company_code', $company?->code) }}"
                        style="width: 100%; height: 30px; padding: 0 10px; font-size: 11px; border: 1px solid #cbd5e1; border-radius: 3px; outline: none;" placeholder="e.g. ACME">
                </div>
                <div>
                    <label style="display: block; font-size: 10px; font-weight: 600; color: #475569; margin-bottom: 3px;">Country</label>
                    <input type="text" name="country" value="{{ old('country', $company?->country) }}"
                        style="width: 100%; height: 30px; padding: 0 10px; font-size: 11px; border: 1px solid #cbd5e1; border-radius: 3px; outline: none;">
                </div>
                <div>
                    <label style="display: block; font-size: 10px; font-weight: 600; color: #475569; margin-bottom: 3px;">Company Email</label>
                    <input type="email" name="company_email" value="{{ old('company_email', $company?->email) }}"
                        style="width: 100%; height: 30px; padding: 0 10px; font-size: 11px; border: 1px solid #cbd5e1; border-radius: 3px; outline: none;">
                </div>
                <div>
                    <label style="display: block; font-size: 10px; font-weight: 600; color: #475569; margin-bottom: 3px;">Phone</label>
                    <input type="text" name="company_phone" value="{{ old('company_phone', $company?->phone) }}"
                        style="width: 100%; height: 30px; padding: 0 10px; font-size: 11px; border: 1px solid #cbd5e1; border-radius: 3px; outline: none;">
                </div>
                <div style="grid-column: span 2;">
                    <label style="display: block; font-size: 10px; font-weight: 600; color: #475569; margin-bottom: 3px;">Address</label>
                    <textarea name="company_address" rows="2"
                        style="width: 100%; padding: 6px 10px; font-size: 11px; border: 1px solid #cbd5e1; border-radius: 3px; outline: none; resize: vertical;">{{ old('company_address', $company?->address) }}</textarea>
                </div>
            </div>
        </div>

        {{-- Subscription & Limits --}}
        <div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; margin-bottom: 12px;">
            <div style="padding: 10px 14px; border-bottom: 1px solid #e2e8f0; font-size: 11px; font-weight: 600; color: #405189;">
                <i class="fa fa-credit-card" style="margin-right: 4px;"></i> Subscription & Configuration
            </div>
            <div style="padding: 14px; display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                <div>
                    <label style="display: block; font-size: 10px; font-weight: 600; color: #475569; margin-bottom: 3px;">Subscription Status <span style="color: #ef4444;">*</span></label>
                    <select name="subscription_status" required style="width: 100%; height: 30px; padding: 0 10px; font-size: 11px; border: 1px solid #cbd5e1; border-radius: 3px; outline: none; background: #fff;">
                        <option value="active" {{ old('subscription_status', $company?->subscription_status) === 'active' ? 'selected' : '' }}>Active</option>
                        <option value="trial" {{ old('subscription_status', $company?->subscription_status ?? 'trial') === 'trial' ? 'selected' : '' }}>Trial</option>
                        <option value="suspended" {{ old('subscription_status', $company?->subscription_status) === 'suspended' ? 'selected' : '' }}>Suspended</option>
                        <option value="expired" {{ old('subscription_status', $company?->subscription_status) === 'expired' ? 'selected' : '' }}>Expired</option>
                        <option value="cancelled" {{ old('subscription_status', $company?->subscription_status) === 'cancelled' ? 'selected' : '' }}>Cancelled</option>
                    </select>
                </div>
                <div>
                    <label style="display: block; font-size: 10px; font-weight: 600; color: #475569; margin-bottom: 3px;">Storage Limit (GB) <span style="color: #ef4444;">*</span></label>
                    <input type="number" name="storage_limit" value="{{ old('storage_limit', $company?->storage_limit ?? 5) }}" required min="1"
                        style="width: 100%; height: 30px; padding: 0 10px; font-size: 11px; border: 1px solid #cbd5e1; border-radius: 3px; outline: none;">
                </div>
                <div>
                    <label style="display: block; font-size: 10px; font-weight: 600; color: #475569; margin-bottom: 3px;">User Limit <span style="color: #ef4444;">*</span></label>
                    <input type="number" name="user_limit" value="{{ old('user_limit', $company?->user_limit ?? 10) }}" required min="1"
                        style="width: 100%; height: 30px; padding: 0 10px; font-size: 11px; border: 1px solid #cbd5e1; border-radius: 3px; outline: none;">
                </div>
                <div>
                    <label style="display: block; font-size: 10px; font-weight: 600; color: #475569; margin-bottom: 3px;">Operational Timezone <span style="color: #ef4444;">*</span></label>
                    <select name="timezone" required style="width: 100%; height: 30px; padding: 0 8px; font-size: 11px; border: 1px solid #cbd5e1; border-radius: 3px; outline: none; background: #fff;">
                        @php
                            $tzList = $timezones ?? \App\Services\TimezoneService::getTimezones();
                            $currentTimezone = old('timezone', $company?->timezone ?? 'UTC');
                        @endphp
                        @foreach($tzList as $tzVal => $tzLabel)
                            <option value="{{ $tzVal }}" {{ $currentTimezone === $tzVal ? 'selected' : '' }}>
                                {{ $tzLabel }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        {{-- Admin Account --}}
        <div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; margin-bottom: 12px;">
            <div style="padding: 10px 14px; border-bottom: 1px solid #e2e8f0; font-size: 11px; font-weight: 600; color: #405189;">
                <i class="fa fa-user" style="margin-right: 4px;"></i> Admin Account
                @if($company)
                <span style="font-size: 9px; color: #94a3b8; font-weight: 400;">— Password can be reset from the company list</span>
                @endif
            </div>
            <div style="padding: 14px; display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                <div>
                    <label style="display: block; font-size: 10px; font-weight: 600; color: #475569; margin-bottom: 3px;">Full Name <span style="color: #ef4444;">*</span></label>
                    <input type="text" name="admin_name" value="{{ old('admin_name', $adminUser?->name) }}" required
                        style="width: 100%; height: 30px; padding: 0 10px; font-size: 11px; border: 1px solid #cbd5e1; border-radius: 3px; outline: none;">
                </div>
                <div>
                    <label style="display: block; font-size: 10px; font-weight: 600; color: #475569; margin-bottom: 3px;">Email <span style="color: #ef4444;">*</span></label>
                    <input type="email" name="admin_email" value="{{ old('admin_email', $adminUser?->email) }}" required
                        style="width: 100%; height: 30px; padding: 0 10px; font-size: 11px; border: 1px solid #cbd5e1; border-radius: 3px; outline: none;">
                </div>
                @unless($company)
                <div>
                    <label style="display: block; font-size: 10px; font-weight: 600; color: #475569; margin-bottom: 3px;">Password <span style="color: #ef4444;">*</span></label>
                    <input type="password" name="admin_password" required minlength="8"
                        style="width: 100%; height: 30px; padding: 0 10px; font-size: 11px; border: 1px solid #cbd5e1; border-radius: 3px; outline: none;">
                </div>
                <div>
                    <label style="display: block; font-size: 10px; font-weight: 600; color: #475569; margin-bottom: 3px;">Confirm Password <span style="color: #ef4444;">*</span></label>
                    <input type="password" name="admin_password_confirmation" required minlength="8"
                        style="width: 100%; height: 30px; padding: 0 10px; font-size: 11px; border: 1px solid #cbd5e1; border-radius: 3px; outline: none;">
                </div>
                @endunless
            </div>
        </div>

        {{-- Permissions Access --}}
        @php
            $selectedPerms = old('permissions', $companyPermissions);
        @endphp
        <div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; margin-bottom: 12px;">
            <div style="padding: 10px 14px; border-bottom: 1px solid #e2e8f0; font-size: 11px; font-weight: 600; color: #405189; display: flex; align-items: center; justify-content: space-between;">
                <span><i class="fa fa-key" style="margin-right: 4px;"></i> Company Permissions</span>
                <label style="font-size: 10px; color: #475569; font-weight: 500; cursor: pointer; display: flex; align-items: center; gap: 5px;">
                    <input type="checkbox" id="select-all-modules" onclick="toggleAllModules(this)" style="cursor: pointer;"> Select All (Full Control)
                </label>
            </div>
            
            <div style="padding: 12px 14px;">
                @if($permissionsGrouped->isNotEmpty())
                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(340px, 1fr)); gap: 10px;">
                    @foreach($permissionsGrouped as $moduleName => $perms)
                        @php
                            $allNames = $perms->pluck('name')->values()->all();
                            $viewNames = $perms->filter(function ($p) {
                                $n = strtolower($p->name);
                                return str_ends_with($n, '.view')
                                    || str_contains($n, '.view')
                                    || str_contains($n, 'view &')
                                    || str_starts_with($n, 'module:')
                                    || str_contains($n, 'profit_view');
                            })->pluck('name')->values()->all();
                            if (empty($viewNames) && !empty($allNames)) {
                                $viewNames = [$allNames[0]];
                            }
                            $checkedCount = count(array_intersect($allNames, $selectedPerms));
                            $isFull = count($allNames) > 0 && $checkedCount === count($allNames);
                            $isViewOnly = !$isFull && $checkedCount > 0 && empty(array_diff(array_intersect($allNames, $selectedPerms), $viewNames));
                            $isCustom = !$isFull && !$isViewOnly && $checkedCount > 0;
                            $modId = 'mod_' . \Illuminate\Support\Str::slug($moduleName ?: 'general', '_');
                        @endphp
                        <div class="module-perm-card" data-module="{{ $modId }}"
                             style="border: 1px solid {{ $checkedCount > 0 ? '#93c5fd' : '#e2e8f0' }}; background: {{ $checkedCount > 0 ? '#f8fbff' : '#fff' }}; border-radius: 6px; padding: 10px 12px;">
                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap;">
                                <div style="font-size: 11px; font-weight: 600; color: #1e293b;">
                                    {{ $moduleName ?: 'General' }}
                                    <span class="mod-custom-badge" style="display: {{ $isCustom ? 'inline-block' : 'none' }}; font-size: 9px; font-weight: 500; color: #405189; background: #e0e7ff; padding: 1px 6px; border-radius: 10px; margin-left: 4px;">Custom</span>
                                </div>

                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <label style="display: inline-flex; align-items: center; gap: 4px; font-size: 10px; font-weight: 500; color: #334155; cursor: pointer;">
                                        <input type="checkbox" class="mod-full-cb"
                                               {{ $isFull ? 'checked' : '' }}
                                               onchange="setModuleMode('{{ $modId }}', 'full', this.checked)"
                                               style="cursor: pointer; accent-color: #405189;">
                                        Full Control
                                    </label>
                                    @if(count($allNames) > 1)
                                    <label style="display: inline-flex; align-items: center; gap: 4px; font-size: 10px; font-weight: 500; color: #475569; cursor: pointer;">
                                        <input type="checkbox" class="mod-view-cb"
                                               {{ $isViewOnly ? 'checked' : '' }}
                                               onchange="setModuleMode('{{ $modId }}', 'view', this.checked)"
                                               style="cursor: pointer; accent-color: #0ab39c;">
                                        View Only
                                    </label>
                                    <button type="button" onclick="toggleModuleDetails('{{ $modId }}')"
                                            style="background: none; border: none; font-size: 9px; color: #64748b; cursor: pointer; padding: 0; text-decoration: underline;">
                                        Details
                                    </button>
                                    @endif
                                </div>
                            </div>

                            {{-- Underlying dynamic Spatie permission checkboxes --}}
                            <div class="mod-details" id="{{ $modId }}_details" style="display: none; margin-top: 8px; padding-top: 8px; border-top: 1px dashed #e2e8f0; gap: 6px; flex-wrap: wrap;">
                                @foreach($perms as $perm)
                                    @php $isViewPerm = in_array($perm->name, $viewNames, true); @endphp
                                    <label style="display: inline-flex; align-items: center; gap: 4px; padding: 3px 7px; border: 1px solid #e2e8f0; border-radius: 4px; font-size: 9px; color: #334155; background: #fff; cursor: pointer;">
                                        <input type="checkbox" name="permissions[]" value="{{ $perm->name }}"
                                               class="module-checkbox {{ $isViewPerm ? 'is-view-perm' : '' }}"
                                               {{ in_array($perm->name, $selectedPerms) ? 'checked' : '' }}
                                               onchange="syncModuleCardState('{{ $modId }}')">
                                        <span>{{ $perm->name }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
                @else
                <div style="font-size: 11px; color: #94a3b8; text-align: center; padding: 10px;">No permissions available. Please create permissions first.</div>
                @endif
            </div>
        </div>

        {{-- Account Status --}}
        <div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; margin-bottom: 16px;">
            <div style="padding: 10px 14px; border-bottom: 1px solid #e2e8f0; font-size: 11px; font-weight: 600; color: #405189;">
                <i class="fa fa-toggle-on" style="margin-right: 4px;"></i> Account Status
            </div>
            <div style="padding: 14px; display: flex; gap: 16px;">
                <label style="display: flex; align-items: center; gap: 6px; cursor: pointer; font-size: 11px;">
                    <input type="radio" name="company_status" value="active" {{ old('company_status', $company?->status ?? 'active') === 'active' ? 'checked' : '' }}>
                    <span style="color: #065f46; font-weight: 600;"><i class="fa fa-check-circle" style="margin-right: 2px;"></i> Active</span>
                </label>
                <label style="display: flex; align-items: center; gap: 6px; cursor: pointer; font-size: 11px;">
                    <input type="radio" name="company_status" value="inactive" {{ old('company_status', $company?->status) === 'inactive' ? 'checked' : '' }}>
                    <span style="color: #991b1b; font-weight: 600;"><i class="fa fa-ban" style="margin-right: 2px;"></i> Inactive</span>
                </label>
            </div>
        </div>

        {{-- Submit --}}
        <div style="display: flex; gap: 8px;">
            <button type="submit" style="height: 34px; padding: 0 20px; font-size: 11px; font-weight: 600; border: none; border-radius: 4px; background: #0ab39c; color: #fff; cursor: pointer; display: flex; align-items: center; gap: 6px;"
                onmouseover="this.style.background='#099c88'" onmouseout="this.style.background='#0ab39c'">
                <i class="fa fa-{{ $company ? 'save' : 'plus-circle' }}"></i>
                {{ $company ? 'Update Company' : 'Create Company' }}
            </button>
            <a href="{{ route('super-admin.companies.index') }}" style="height: 34px; padding: 0 16px; font-size: 11px; border: 1px solid #cbd5e1; border-radius: 4px; background: #fff; color: #475569; cursor: pointer; display: inline-flex; align-items: center; text-decoration: none;">Cancel</a>
        </div>
    </form>
</div>

@push('scripts')
<script>
function setModuleMode(modId, mode, isChecked) {
    const card = document.querySelector('.module-perm-card[data-module="' + modId + '"]');
    if (!card) return;
    const allCbs = card.querySelectorAll('.module-checkbox');
    if (mode === 'full') {
        allCbs.forEach(cb => { cb.checked = isChecked; });
    } else if (mode === 'view') {
        allCbs.forEach(cb => {
            cb.checked = isChecked ? cb.classList.contains('is-view-perm') : false;
        });
    }
    syncModuleCardState(modId);
}

function syncModuleCardState(modId) {
    const card = document.querySelector('.module-perm-card[data-module="' + modId + '"]');
    if (!card) return;
    const allCbs = Array.from(card.querySelectorAll('.module-checkbox'));
    const checked = allCbs.filter(cb => cb.checked);
    const fullCb = card.querySelector('.mod-full-cb');
    const viewCb = card.querySelector('.mod-view-cb');
    const customBadge = card.querySelector('.mod-custom-badge');

    const isFull = allCbs.length > 0 && checked.length === allCbs.length;
    const isViewOnly = !isFull && checked.length > 0 && checked.every(cb => cb.classList.contains('is-view-perm'));
    const isCustom = !isFull && !isViewOnly && checked.length > 0;

    if (fullCb) fullCb.checked = isFull;
    if (viewCb) viewCb.checked = isViewOnly;
    if (customBadge) customBadge.style.display = isCustom ? 'inline-block' : 'none';

    card.style.borderColor = checked.length > 0 ? '#93c5fd' : '#e2e8f0';
    card.style.background = checked.length > 0 ? '#f8fbff' : '#fff';
}

function toggleModuleDetails(modId) {
    const el = document.getElementById(modId + '_details');
    if (!el) return;
    el.style.display = el.style.display === 'none' ? 'flex' : 'none';
}

function toggleAllModules(el) {
    document.querySelectorAll('.module-perm-card').forEach(function(card) {
        setModuleMode(card.dataset.module, 'full', el.checked);
    });
}
</script>
@endpush
@endsection
