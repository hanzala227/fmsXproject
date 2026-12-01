<x-layout>
    <div style="padding: 24px; max-width: 1200px; margin: 0 auto;">

        {{-- Page Header --}}
        <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 24px; flex-wrap: wrap; gap: 16px;">
            <div style="display: flex; align-items: center; gap: 12px;">
                <div style="width: 42px; height: 42px; border-radius: 10px; background: linear-gradient(135deg, #405189 0%, #2f3e6d 100%); display: flex; align-items: center; justify-content: center; color: #fff; box-shadow: 0 4px 10px rgba(64, 81, 137, 0.25);">
                    <i class="fa fa-sliders" style="font-size: 20px;"></i>
                </div>
                <div>
                    <h1 style="font-size: 20px; font-weight: 700; color: #0f172a; margin: 0; letter-spacing: -0.02em;">
                        General Configuration & System Preferences
                    </h1>
                    <p style="font-size: 13px; color: #64748b; margin: 3px 0 0;">
                        Manage operating timezone, localized currency, company branding, and system defaults.
                    </p>
                </div>
            </div>

            <div style="display: flex; align-items: center; gap: 10px;">
                <button type="submit" form="general-settings-form"
                        style="height: 38px; padding: 0 20px; background: #0ab39c; color: #fff; border: none; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; box-shadow: 0 2px 4px rgba(10, 179, 156, 0.3); transition: background 0.15s ease;"
                        onmouseover="this.style.background='#089784'" onmouseout="this.style.background='#0ab39c'">
                    <i class="fa fa-save"></i> SAVE CONFIGURATION
                </button>
            </div>
        </div>

        {{-- Feedback Notifications --}}
        @if(session('success'))
        <div style="background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; display: flex; align-items: center; gap: 10px; font-size: 13px;">
            <i class="fa fa-check-circle" style="font-size: 16px; color: #059669;"></i>
            <span>{{ session('success') }}</span>
        </div>
        @endif

        @if($errors->any())
        <div style="background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; font-size: 13px;">
            <div style="font-weight: 700; margin-bottom: 6px; display: flex; align-items: center; gap: 8px;">
                <i class="fa fa-exclamation-triangle"></i> Please correct the following errors:
            </div>
            <ul style="margin: 0 0 0 20px; padding: 0;">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
        @endif

        <form id="general-settings-form" method="POST" action="{{ route('settings.general.update') }}" enctype="multipart/form-data">
            @csrf

            <div style="display: grid; grid-template-columns: 1fr; gap: 24px;">

                {{-- Card 1: Regional & Timezone Configuration --}}
                <div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.02);">
                    <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 20px; border-bottom: 1px solid #f1f5f9; padding-bottom: 14px;">
                        <div style="width: 32px; height: 32px; border-radius: 8px; background: #eff6ff; color: #2563eb; display: flex; align-items: center; justify-content: center;">
                            <i class="fa fa-globe" style="font-size: 16px;"></i>
                        </div>
                        <div>
                            <h2 style="font-size: 15px; font-weight: 700; color: #1e293b; margin: 0;">Regional &amp; Timezone Preferences</h2>
                            <p style="font-size: 12px; color: #64748b; margin: 2px 0 0;">Defines how dates, timestamps, and currency amounts are displayed across all freight modules.</p>
                        </div>
                    </div>

                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px;">
                        {{-- Timezone Dropdown (Critical Client Requirement) --}}
                        <div>
                            <label for="timezone" style="display: block; font-size: 12px; font-weight: 700; color: #334155; text-transform: uppercase; margin-bottom: 6px; letter-spacing: 0.3px;">
                                System Timezone <span style="color: #ef4444;">*</span>
                            </label>
                            <select id="timezone" name="timezone" required
                                    style="width: 100%; height: 40px; padding: 0 12px; font-size: 13px; border: 1px solid #cbd5e1; border-radius: 6px; background: #fff; color: #1e293b; outline: none; cursor: pointer; transition: border-color 0.15s ease;"
                                    onfocus="this.style.borderColor='#405189'" onblur="this.style.borderColor='#cbd5e1'">
                                @foreach($timezones as $tzKey => $tzLabel)
                                    <option value="{{ $tzKey }}" {{ $currentTimezone === $tzKey ? 'selected' : '' }}>
                                        {{ $tzLabel }}
                                    </option>
                                @endforeach
                            </select>
                            <span style="font-size: 11px; color: #64748b; margin-top: 4px; display: block;">
                                All shipment creation timestamps, document sequence logs, and status updates align with this timezone.
                            </span>
                        </div>

                        {{-- Base Operating Currency --}}
                        <div>
                            <label for="base_currency" style="display: block; font-size: 12px; font-weight: 700; color: #334155; text-transform: uppercase; margin-bottom: 6px; letter-spacing: 0.3px;">
                                Base Operating Currency
                            </label>
                            <select id="base_currency" name="base_currency"
                                    style="width: 100%; height: 40px; padding: 0 12px; font-size: 13px; border: 1px solid #cbd5e1; border-radius: 6px; background: #fff; color: #1e293b; outline: none; cursor: pointer; transition: border-color 0.15s ease;"
                                    onfocus="this.style.borderColor='#405189'" onblur="this.style.borderColor='#cbd5e1'">
                                @foreach($currencies as $curr)
                                    <option value="{{ $curr->code }}" {{ $baseCurrency === $curr->code ? 'selected' : '' }}>
                                        {{ $curr->code }} - {{ $curr->name ?? $curr->code }} ({{ $curr->symbol }})
                                    </option>
                                @endforeach
                            </select>
                            <span style="font-size: 11px; color: #64748b; margin-top: 4px; display: block;">
                                Standard currency used for primary financial statements (Balance Sheet, General Ledger).
                            </span>
                        </div>

                        {{-- Date Format --}}
                        <div>
                            <label for="date_format" style="display: block; font-size: 12px; font-weight: 700; color: #334155; text-transform: uppercase; margin-bottom: 6px; letter-spacing: 0.3px;">
                                Standard Date Format
                            </label>
                            <select id="date_format" name="date_format"
                                    style="width: 100%; height: 40px; padding: 0 12px; font-size: 13px; border: 1px solid #cbd5e1; border-radius: 6px; background: #fff; color: #1e293b; outline: none; cursor: pointer; transition: border-color 0.15s ease;"
                                    onfocus="this.style.borderColor='#405189'" onblur="this.style.borderColor='#cbd5e1'">
                                <option value="Y-m-d" {{ $dateFormat === 'Y-m-d' ? 'selected' : '' }}>YYYY-MM-DD (e.g. {{ date('Y-m-d') }})</option>
                                <option value="d/m/Y" {{ $dateFormat === 'd/m/Y' ? 'selected' : '' }}>DD/MM/YYYY (e.g. {{ date('d/m/Y') }})</option>
                                <option value="m/d/Y" {{ $dateFormat === 'm/d/Y' ? 'selected' : '' }}>MM/DD/YYYY (e.g. {{ date('m/d/Y') }})</option>
                                <option value="d-M-Y" {{ $dateFormat === 'd-M-Y' ? 'selected' : '' }}>DD-Mon-YYYY (e.g. {{ date('d-M-Y') }})</option>
                            </select>
                            <span style="font-size: 11px; color: #64748b; margin-top: 4px; display: block;">
                                Preferred date presentation style in shipment lists and data tables.
                            </span>
                        </div>
                    </div>
                </div>

                {{-- Card 2: Company Legal Profile & Contacts --}}
                <div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.02);">
                    <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 20px; border-bottom: 1px solid #f1f5f9; padding-bottom: 14px;">
                        <div style="width: 32px; height: 32px; border-radius: 8px; background: #fdf2f8; color: #db2777; display: flex; align-items: center; justify-content: center;">
                            <i class="fa fa-building" style="font-size: 16px;"></i>
                        </div>
                        <div>
                            <h2 style="font-size: 15px; font-weight: 700; color: #1e293b; margin: 0;">Company Profile &amp; Document Header</h2>
                            <p style="font-size: 12px; color: #64748b; margin: 2px 0 0;">Information that appears on generated Invoices, Debit Notes, Credit Notes, and Statements.</p>
                        </div>
                    </div>

                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 20px;">
                        <div>
                            <label for="name" style="display: block; font-size: 12px; font-weight: 700; color: #334155; text-transform: uppercase; margin-bottom: 6px;">
                                Company Name <span style="color: #ef4444;">*</span>
                            </label>
                            <input type="text" id="name" name="name" value="{{ old('name', $company->name ?? '') }}" required
                                   style="width: 100%; height: 40px; padding: 0 12px; font-size: 13px; border: 1px solid #cbd5e1; border-radius: 6px; outline: none; background: #fff;"
                                   onfocus="this.style.borderColor='#405189'" onblur="this.style.borderColor='#cbd5e1'">
                        </div>

                        <div>
                            <label for="legal_name" style="display: block; font-size: 12px; font-weight: 700; color: #334155; text-transform: uppercase; margin-bottom: 6px;">
                                Legal Entity Name
                            </label>
                            <input type="text" id="legal_name" name="legal_name" value="{{ old('legal_name', $company->legal_name ?? '') }}"
                                   style="width: 100%; height: 40px; padding: 0 12px; font-size: 13px; border: 1px solid #cbd5e1; border-radius: 6px; outline: none; background: #fff;"
                                   onfocus="this.style.borderColor='#405189'" onblur="this.style.borderColor='#cbd5e1'">
                        </div>

                        <div>
                            <label for="email" style="display: block; font-size: 12px; font-weight: 700; color: #334155; text-transform: uppercase; margin-bottom: 6px;">
                                Official Contact Email
                            </label>
                            <input type="email" id="email" name="email" value="{{ old('email', $company->email ?? '') }}"
                                   style="width: 100%; height: 40px; padding: 0 12px; font-size: 13px; border: 1px solid #cbd5e1; border-radius: 6px; outline: none; background: #fff;"
                                   onfocus="this.style.borderColor='#405189'" onblur="this.style.borderColor='#cbd5e1'">
                        </div>

                        <div>
                            <label for="phone" style="display: block; font-size: 12px; font-weight: 700; color: #334155; text-transform: uppercase; margin-bottom: 6px;">
                                Official Telephone / Support
                            </label>
                            <input type="text" id="phone" name="phone" value="{{ old('phone', $company->phone ?? '') }}"
                                   style="width: 100%; height: 40px; padding: 0 12px; font-size: 13px; border: 1px solid #cbd5e1; border-radius: 6px; outline: none; background: #fff;"
                                   onfocus="this.style.borderColor='#405189'" onblur="this.style.borderColor='#cbd5e1'">
                        </div>

                        <div>
                            <label for="country" style="display: block; font-size: 12px; font-weight: 700; color: #334155; text-transform: uppercase; margin-bottom: 6px;">
                                Operating Country
                            </label>
                            <input type="text" id="country" name="country" value="{{ old('country', $company->country ?? '') }}"
                                   style="width: 100%; height: 40px; padding: 0 12px; font-size: 13px; border: 1px solid #cbd5e1; border-radius: 6px; outline: none; background: #fff;"
                                   onfocus="this.style.borderColor='#405189'" onblur="this.style.borderColor='#cbd5e1'">
                        </div>

                        <div style="grid-column: 1 / -1;">
                            <label for="address" style="display: block; font-size: 12px; font-weight: 700; color: #334155; text-transform: uppercase; margin-bottom: 6px;">
                                Registered Business Address
                            </label>
                            <textarea id="address" name="address" rows="2"
                                      style="width: 100%; padding: 8px 12px; font-size: 13px; border: 1px solid #cbd5e1; border-radius: 6px; outline: none; background: #fff; resize: vertical;"
                                      onfocus="this.style.borderColor='#405189'" onblur="this.style.borderColor='#cbd5e1'">{{ old('address', $company->address ?? '') }}</textarea>
                        </div>
                    </div>
                </div>

                {{-- Card 3: Company Logo & Print Branding --}}
                <div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.02);">
                    <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 20px; border-bottom: 1px solid #f1f5f9; padding-bottom: 14px;">
                        <div style="width: 32px; height: 32px; border-radius: 8px; background: #fef3c7; color: #d97706; display: flex; align-items: center; justify-content: center;">
                            <i class="fa fa-picture-o" style="font-size: 16px;"></i>
                        </div>
                        <div>
                            <h2 style="font-size: 15px; font-weight: 700; color: #1e293b; margin: 0;">Company Logo &amp; Printout Branding</h2>
                            <p style="font-size: 12px; color: #64748b; margin: 2px 0 0;">Upload your high-resolution logo to replace plain text headers on PDF invoices and money receipts.</p>
                        </div>
                    </div>

                    <div style="display: flex; align-items: center; gap: 24px; flex-wrap: wrap;">
                        <div style="width: 140px; height: 70px; border: 1px dashed #cbd5e1; border-radius: 8px; display: flex; align-items: center; justify-content: center; background: #f8fafc; overflow: hidden;">
                            @if(!empty($company?->logo))
                                <img src="{{ asset('storage/' . $company->logo) }}" alt="Logo" style="max-width: 100%; max-height: 100%; object-fit: contain;">
                            @else
                                <span style="font-size: 11px; font-weight: 700; color: #94a3b8; text-transform: uppercase;">{{ $company?->name ?? 'NO LOGO' }}</span>
                            @endif
                        </div>

                        <div style="flex: 1; min-width: 250px;">
                            <label for="logo" style="display: block; font-size: 12px; font-weight: 700; color: #334155; text-transform: uppercase; margin-bottom: 6px;">
                                Upload High-Resolution Logo
                            </label>
                            <input type="file" id="logo" name="logo" accept="image/*"
                                   style="font-size: 12px; color: #475569;">
                            <span style="font-size: 11px; color: #64748b; margin-top: 4px; display: block;">
                                Recommended: PNG or SVG with transparent background, at least 300x120px. Max 2MB.
                            </span>
                        </div>
                    </div>
                </div>

                {{-- Action Bottom Bar --}}
                <div style="display: flex; justify-content: flex-end; align-items: center; gap: 12px; padding: 12px 0;">
                    <button type="submit"
                            style="height: 42px; padding: 0 24px; background: #0ab39c; color: #fff; border: none; border-radius: 6px; font-size: 13px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; box-shadow: 0 2px 4px rgba(10, 179, 156, 0.3); transition: background 0.15s ease;"
                            onmouseover="this.style.background='#089784'" onmouseout="this.style.background='#0ab39c'">
                        <i class="fa fa-save"></i> SAVE CONFIGURATION
                    </button>
                </div>

            </div>
        </form>

    </div>
</x-layout>
