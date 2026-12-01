<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Currency;
use App\Services\TimezoneService;
use Illuminate\Http\Request;

class GeneralSettingsController extends Controller
{
    /**
     * Display the General Settings & Configuration form.
     */
    public function index()
    {
        $user = auth()->user();
        if (!$user->isAdmin() && !$user->isSuperAdmin()) {
            abort(403, 'Unauthorized: Only Company Administrators can access company settings.');
        }

        $company = $user->company;
        if ($user->isSuperAdmin() && request()->filled('company_id')) {
            $company = Company::find(request('company_id'));
        }

        if (!$company && !$user->isSuperAdmin()) {
            abort(400, 'No company associated with your account.');
        }

        $timezones = TimezoneService::getTimezones();
        $currencies = Currency::all();
        
        $currentTimezone = $company?->timezone 
            ?: ($user?->getSetting('timezone') ?: config('app.timezone', 'UTC'));

        $baseCurrency = $user?->getSetting('base_currency', 'USD');
        $dateFormat = $user?->getSetting('date_format', 'Y-m-d');

        return view('settings.general', compact(
            'company',
            'timezones',
            'currencies',
            'currentTimezone',
            'baseCurrency',
            'dateFormat'
        ));
    }

    /**
     * Update the general configuration and timezone.
     */
    public function update(Request $request)
    {
        $user = auth()->user();
        if (!$user->isAdmin() && !$user->isSuperAdmin()) {
            abort(403, 'Unauthorized: Only Company Administrators can modify company settings.');
        }

        $company = $user->company;
        if ($user->isSuperAdmin() && $request->filled('company_id')) {
            $company = Company::find($request->company_id);
        }

        if (!$company) {
            abort(400, 'No company associated with your account.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'legal_name' => 'nullable|string|max:255',
            'timezone' => 'required|string|max:50',
            'base_currency' => 'nullable|string|max:10',
            'date_format' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:50',
            'address' => 'nullable|string|max:500',
            'country' => 'nullable|string|max:100',
            'logo' => 'nullable|image|max:2048',
        ]);

        $company->name = $validated['name'];
        if (!empty($validated['legal_name'])) {
            $company->legal_name = $validated['legal_name'];
        }
        $company->timezone = $validated['timezone'];
        $company->email = $validated['email'] ?? $company->email;
        $company->phone = $validated['phone'] ?? $company->phone;
        $company->address = $validated['address'] ?? $company->address;
        $company->country = $validated['country'] ?? $company->country;

        if ($request->hasFile('logo')) {
            $path = $request->file('logo')->store('company-logos', 'public');
            $company->logo = $path;
        }

        $company->save();

        // Persist to user settings
        if ($user) {
            $user->setSetting('timezone', $validated['timezone']);
            if (!empty($validated['base_currency'])) {
                $user->setSetting('base_currency', $validated['base_currency']);
            }
            if (!empty($validated['date_format'])) {
                $user->setSetting('date_format', $validated['date_format']);
            }
        }

        return redirect()->route('settings.general')->with('success', 'General configuration and timezone updated successfully.');
    }
}
