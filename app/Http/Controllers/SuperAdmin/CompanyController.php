<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\CompanyModule;
use App\Models\SuperAdminAuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class CompanyController extends Controller
{
    /**
     * Company list with search, filter, pagination.
     */
    public function index(Request $request)
    {
        $query = Company::with(['users' => function ($q) {
            $q->orderBy('id');
        }, 'modules']);

        // Search
        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('code', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhereHas('users', function ($q2) use ($search) {
                      $q2->where('name', 'like', "%{$search}%")
                         ->orWhere('email', 'like', "%{$search}%");
                  });
            });
        }

        // Status filter: handle both subscription_status and company status
        if ($status = $request->input('status')) {
            $statusLower = strtolower($status);
            if (in_array($statusLower, ['trial', 'suspended', 'expired', 'cancelled'])) {
                $query->where('subscription_status', $statusLower);
            } else {
                $query->where('status', $statusLower);
            }
        }

        $companies = $query->latest()->paginate(15)->withQueryString();

        // Calculate freight shipments count per company
        $companyIds = $companies->pluck('id')->toArray();
        $oceanCounts = DB::table('ocean_imports')->whereIn('company_id', $companyIds)
            ->select('company_id', DB::raw('count(*) as cnt'))->groupBy('company_id')->pluck('cnt', 'company_id');
        $oceanExpCounts = DB::table('ocean_exports')->whereIn('company_id', $companyIds)
            ->select('company_id', DB::raw('count(*) as cnt'))->groupBy('company_id')->pluck('cnt', 'company_id');
        $airCounts = DB::table('air_imports')->whereIn('company_id', $companyIds)
            ->select('company_id', DB::raw('count(*) as cnt'))->groupBy('company_id')->pluck('cnt', 'company_id');
        $airExpCounts = DB::table('air_exports')->whereIn('company_id', $companyIds)
            ->select('company_id', DB::raw('count(*) as cnt'))->groupBy('company_id')->pluck('cnt', 'company_id');
        $truckCounts = DB::table('truck_shipments')->whereIn('company_id', $companyIds)
            ->select('company_id', DB::raw('count(*) as cnt'))->groupBy('company_id')->pluck('cnt', 'company_id');

        foreach ($companies as $c) {
            $c->ocean_count = ($oceanCounts[$c->id] ?? 0) + ($oceanExpCounts[$c->id] ?? 0);
            $c->air_count = ($airCounts[$c->id] ?? 0) + ($airExpCounts[$c->id] ?? 0);
            $c->truck_count = $truckCounts[$c->id] ?? 0;
            $c->total_shipments = $c->ocean_count + $c->air_count + $c->truck_count;
        }

        $tabCounts = [
            '' => Company::count(),
            'active' => Company::where('status', 'active')->count(),
            'trial' => Company::where('subscription_status', 'trial')->count(),
            'suspended' => Company::where('status', 'inactive')->orWhere('subscription_status', 'suspended')->count(),
            'expired' => Company::where('subscription_status', 'expired')->count(),
            'inactive' => Company::where('status', 'inactive')->count(),
        ];

        // For AJAX partial reload
        if ($request->ajax()) {
            return view('super-admin.companies.partials.table-rows', compact('companies'));
        }

        return view('super-admin.companies.index', compact('companies', 'tabCounts'));
    }

    /**
     * Show create form.
     */
    public function create()
    {
        $permissionsGrouped = \Spatie\Permission\Models\Permission::where('name', 'not like', 'superadmin.%')
            ->orderBy('module_name')
            ->get()
            ->groupBy('module_name');
        $timezones = \App\Services\TimezoneService::getTimezones();
        return view('super-admin.companies.form', [
            'company' => null,
            'adminUser' => null,
            'permissionsGrouped' => $permissionsGrouped,
            'companyPermissions' => [],
            'timezones' => $timezones,
        ]);
    }

    /**
     * Store new company + admin user + modules.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'company_name' => 'required|string|max:255',
            'legal_name' => 'nullable|string|max:255',
            'company_code' => 'nullable|string|max:50',
            'country' => 'nullable|string|max:100',
            'company_email' => 'nullable|email|max:255',
            'company_phone' => 'nullable|string|max:50',
            'company_address' => 'nullable|string|max:1000',
            'admin_name' => 'required|string|max:255',
            'admin_email' => 'required|email|max:255|unique:users,email',
            'admin_password' => ['required', 'confirmed', Password::min(8)],
            'company_status' => 'required|in:active,inactive',
            'subscription_status' => 'required|in:active,trial,suspended,expired,cancelled',
            'storage_limit' => 'required|integer|min:1',
            'user_limit' => 'required|integer|min:1',
            'default_language' => 'nullable|string|max:10',
            'timezone' => 'nullable|string|max:50',
            'permissions' => 'nullable|array',
            'permissions.*' => 'string|max:255',
        ]);

        DB::transaction(function () use ($validated, $request) {
            // Create company
            $company = Company::create([
                'name' => $validated['company_name'],
                'legal_name' => $validated['legal_name'] ?? null,
                'code' => $validated['company_code'] ?? null,
                'country' => $validated['country'] ?? null,
                'email' => $validated['company_email'] ?? null,
                'phone' => $validated['company_phone'] ?? null,
                'address' => $validated['company_address'] ?? null,
                'status' => $validated['company_status'],
                'subscription_status' => $validated['subscription_status'],
                'storage_limit' => $validated['storage_limit'],
                'user_limit' => $validated['user_limit'],
                'default_language' => $validated['default_language'] ?? 'en',
                'timezone' => $validated['timezone'] ?? 'UTC',
            ]);

            // Create admin user for the company
            $nameParts = explode(' ', $validated['admin_name'], 2);
            $user = User::create([
                'company_id' => $company->id,
                'name' => $validated['admin_name'],
                'first_name' => $nameParts[0],
                'last_name' => $nameParts[1] ?? '',
                'email' => $validated['admin_email'],
                'password' => Hash::make($validated['admin_password']),
                'role' => 'Admin',
                'status' => $validated['company_status'] === 'active' ? 'Enable' : 'Disable',
                'email_verified_at' => now(),
            ]);

            // Assign permissions to the admin user
            if (!empty($validated['permissions'])) {
                $user->syncPermissions($validated['permissions']);
            }

            // Auto-provision tenant operational workspace (HQ Office, GL Chart, FIATA Billing Codes, Currency Rates)
            app(\App\Services\TenantProvisioningService::class)->provisionTenant($company, $user);

            // Audit log
            SuperAdminAuditLog::log('company_created', 'company', $company->id, [
                'company_name' => $company->name,
                'admin_email' => $validated['admin_email'],
                'permissions' => $validated['permissions'] ?? [],
            ]);
        });

        return redirect()->route('super-admin.companies.index')
            ->with('success', 'Company created successfully.');
    }

    /**
     * Show edit form.
     */
    public function edit(Company $company)
    {
        $adminUser = $company->users()->orderBy('id')->first();
        $permissionsGrouped = \Spatie\Permission\Models\Permission::where('name', 'not like', 'superadmin.%')
            ->orderBy('module_name')
            ->get()
            ->groupBy('module_name');
        
        $companyPermissions = [];
        if ($adminUser) {
            $companyPermissions = $adminUser->permissions->pluck('name')->toArray();
        }
        $timezones = \App\Services\TimezoneService::getTimezones();

        return view('super-admin.companies.form', compact('company', 'adminUser', 'permissionsGrouped', 'companyPermissions', 'timezones'));
    }

    /**
     * Update company + admin user + modules.
     */
    public function update(Request $request, Company $company)
    {
        $validated = $request->validate([
            'company_name' => 'required|string|max:255',
            'legal_name' => 'nullable|string|max:255',
            'company_code' => 'nullable|string|max:50',
            'country' => 'nullable|string|max:100',
            'company_email' => 'nullable|email|max:255',
            'company_phone' => 'nullable|string|max:50',
            'company_address' => 'nullable|string|max:1000',
            'admin_name' => 'required|string|max:255',
            'admin_email' => 'required|email|max:255|unique:users,email,' . ($company->users()->orderBy('id')->first()?->id ?? 0),
            'company_status' => 'required|in:active,inactive',
            'subscription_status' => 'required|in:active,trial,suspended,expired,cancelled',
            'storage_limit' => 'required|integer|min:1',
            'user_limit' => 'required|integer|min:1',
            'default_language' => 'nullable|string|max:10',
            'timezone' => 'nullable|string|max:50',
            'permissions' => 'nullable|array',
            'permissions.*' => 'string|max:255',
        ]);

        $adminUser = $company->users()->orderBy('id')->first();

        DB::transaction(function () use ($validated, $company, $adminUser, $request) {
            $oldPermissions = $adminUser ? $adminUser->permissions->pluck('name')->toArray() : [];
            $oldStatus = $company->status;

            // Update company
            $company->update([
                'name' => $validated['company_name'],
                'legal_name' => $validated['legal_name'] ?? null,
                'code' => $validated['company_code'] ?? null,
                'country' => $validated['country'] ?? null,
                'email' => $validated['company_email'] ?? null,
                'phone' => $validated['company_phone'] ?? null,
                'address' => $validated['company_address'] ?? null,
                'status' => $validated['company_status'],
                'subscription_status' => $validated['subscription_status'],
                'storage_limit' => $validated['storage_limit'],
                'user_limit' => $validated['user_limit'],
                'default_language' => $validated['default_language'] ?? 'en',
                'timezone' => $validated['timezone'] ?? 'UTC',
            ]);

            // Update admin user
            $adminUser = $company->users()->orderBy('id')->first();
            if ($adminUser) {
                $nameParts = explode(' ', $validated['admin_name'], 2);
                $adminUser->update([
                    'name' => $validated['admin_name'],
                    'first_name' => $nameParts[0],
                    'last_name' => $nameParts[1] ?? '',
                    'email' => $validated['admin_email'],
                    'status' => $validated['company_status'] === 'active' ? 'Enable' : 'Disable',
                ]);
                
                // Sync permissions
                if (isset($validated['permissions'])) {
                    $adminUser->syncPermissions($validated['permissions']);
                } else {
                    $adminUser->syncPermissions([]);
                }
            }

            // Audit logs
            SuperAdminAuditLog::log('company_updated', 'company', $company->id, [
                'company_name' => $company->name,
            ]);

            if ($oldStatus !== $validated['company_status']) {
                SuperAdminAuditLog::log('status_changed', 'company', $company->id, [
                    'from' => $oldStatus,
                    'to' => $validated['company_status'],
                ]);
            }

            if ($adminUser) {
                $newPermissions = $validated['permissions'] ?? [];
                if (array_diff($oldPermissions, $newPermissions) || array_diff($newPermissions, $oldPermissions)) {
                    SuperAdminAuditLog::log('permissions_updated', 'company', $company->id, [
                        'old_permissions' => $oldPermissions,
                        'new_permissions' => $newPermissions,
                    ]);
                }
            }
        });

        return redirect()->route('super-admin.companies.index')
            ->with('success', 'Company updated successfully.');
    }

    /**
     * Show company details.
     */
    public function show(Company $company)
    {
        $company->load(['users' => function($q) {
            $q->orderBy('created_at', 'desc');
        }, 'modules', 'branches']);
        
        $adminUser = $company->users->firstWhere('role', 'Admin') ?? $company->users->first();
        $recentActivity = SuperAdminAuditLog::where('target_type', 'company')
                                            ->where('target_id', $company->id)
                                            ->with('user')
                                            ->latest()
                                            ->take(10)
                                            ->get();

        return view('super-admin.companies.show', compact('company', 'adminUser', 'recentActivity'));
    }

    /**
     * Toggle company status (AJAX).
     */
    public function toggleStatus(Request $request, Company $company)
    {
        $newStatus = $company->status === 'active' ? 'inactive' : 'active';
        $company->update(['status' => $newStatus]);

        // Also toggle the admin user status
        $company->users()->update([
            'status' => $newStatus === 'active' ? 'Enable' : 'Disable',
        ]);

        SuperAdminAuditLog::log('status_changed', 'company', $company->id, [
            'from' => $company->getOriginal('status') ?? ($newStatus === 'active' ? 'inactive' : 'active'),
            'to' => $newStatus,
        ]);

        if ($request->ajax()) {
            return response()->json([
                'success' => true,
                'status' => $newStatus,
                'message' => 'Company ' . ($newStatus === 'active' ? 'activated' : 'deactivated') . ' successfully.',
            ]);
        }

        return back()->with('success', 'Company status updated.');
    }

    /**
     * Reset admin user password.
     */
    public function resetPassword(Request $request, Company $company)
    {
        $validated = $request->validate([
            'new_password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $adminUser = $company->users()->orderBy('id')->first();
        if (!$adminUser) {
            return back()->with('error', 'No admin user found for this company.');
        }

        $adminUser->update([
            'password' => Hash::make($validated['new_password']),
        ]);

        SuperAdminAuditLog::log('password_reset', 'user', $adminUser->id, [
            'company_name' => $company->name,
            'user_email' => $adminUser->email,
        ]);

        if ($request->ajax()) {
            return response()->json(['success' => true, 'message' => 'Password reset successfully.']);
        }

        return back()->with('success', 'Password reset successfully.');
    }

    /**
     * Top-up / Recharge company Frexo AI credits.
     */
    public function rechargeAiCredits(Request $request, Company $company, \App\Services\FrexoAiCreditService $creditService)
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:1',
            'note' => 'nullable|string|max:500',
            'type' => 'nullable|in:RECHARGE,ADMIN_ADJUSTMENT,REFUND',
        ]);

        $tx = $creditService->rechargeCredits(
            $company,
            (float) $validated['amount'],
            auth()->id(),
            $validated['note'] ?: 'SuperAdmin credit top-up',
            $validated['type'] ?? 'RECHARGE'
        );

        SuperAdminAuditLog::log('ai_credits_recharged', 'company', $company->id, [
            'amount' => $validated['amount'],
            'balance_after' => $tx->balance_after,
            'note' => $validated['note'] ?? null,
        ]);

        if ($request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => sprintf('Successfully added %.2f credits. New balance: %.2f', $validated['amount'], $tx->balance_after),
                'new_balance' => $tx->balance_after,
            ]);
        }

        return back()->with('success', sprintf('Successfully added %.2f Frexo AI credits to %s. New balance: %.2f', $validated['amount'], $company->name, $tx->balance_after));
    }

    /**
     * Toggle unlimited AI credits for company.
     */
    public function toggleAiUnlimited(Request $request, Company $company)
    {
        $company->update([
            'frexo_ai_unlimited' => !$company->frexo_ai_unlimited,
        ]);

        SuperAdminAuditLog::log('ai_unlimited_toggled', 'company', $company->id, [
            'frexo_ai_unlimited' => $company->frexo_ai_unlimited,
        ]);

        $mode = $company->frexo_ai_unlimited ? 'Unlimited' : 'Standard Metered';

        if ($request->ajax()) {
            return response()->json([
                'success' => true,
                'unlimited' => $company->frexo_ai_unlimited,
                'message' => "Frexo AI billing mode updated to {$mode}.",
            ]);
        }

        return back()->with('success', "Frexo AI billing mode updated to {$mode} for {$company->name}.");
    }

    /**
     * Audit log listing with dedicated User, Company, and System activity streams.
     */
    public function auditLog(Request $request)
    {
        $tab = $request->input('tab', 'all');
        $query = SuperAdminAuditLog::with('user')->latest('created_at');

        if ($tab === 'user') {
            $query->whereIn('target_type', ['user', 'role', 'permission']);
        } elseif ($tab === 'company') {
            $query->whereIn('target_type', ['company', 'branch', 'tenant']);
        } elseif ($tab === 'system') {
            $query->whereIn('target_type', ['system', 'SystemConfig', 'ticket', 'carrier', 'api', 'cache']);
        }

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('action', 'like', "%{$search}%")
                  ->orWhere('target_type', 'like', "%{$search}%")
                  ->orWhere('ip_address', 'like', "%{$search}%")
                  ->orWhereHas('user', function ($q2) use ($search) {
                      $q2->where('name', 'like', "%{$search}%")
                         ->orWhere('email', 'like', "%{$search}%");
                  });
            });
        }

        if ($action = $request->input('action')) {
            $query->where('action', $action);
        }

        if ($startDate = $request->input('start_date')) {
            $query->whereDate('created_at', '>=', $startDate);
        }
        if ($endDate = $request->input('end_date')) {
            $query->whereDate('created_at', '<=', $endDate);
        }

        // CSV Export handling for compliance
        if ($request->input('export') === 'csv') {
            return $this->exportAuditLogCsv($query->get(), $tab);
        }

        $logs = $query->paginate(20)->withQueryString();

        $counts = [
            'all' => SuperAdminAuditLog::count(),
            'user' => SuperAdminAuditLog::whereIn('target_type', ['user', 'role', 'permission'])->count(),
            'company' => SuperAdminAuditLog::whereIn('target_type', ['company', 'branch', 'tenant'])->count(),
            'system' => SuperAdminAuditLog::whereIn('target_type', ['system', 'SystemConfig', 'ticket', 'carrier', 'api', 'cache'])->count(),
        ];

        $actions = SuperAdminAuditLog::select('action')->distinct()->pluck('action');

        return view('super-admin.audit-log', compact('logs', 'counts', 'tab', 'actions'));
    }

    /**
     * Export filtered audit logs to CSV for compliance
     */
    protected function exportAuditLogCsv($logs, $stream = 'all')
    {
        $fileName = 'freightx-audit-logs-' . $stream . '-' . date('Y-m-d-His') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"$fileName\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $callback = function () use ($logs, $stream) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['FreightX SaaS Enterprise - Security & Audit Trail']);
            fputcsv($handle, ['Export Timestamp', now()->toIso8601String()]);
            fputcsv($handle, ['Stream', strtoupper($stream) . ' ACTIVITY LOGS']);
            fputcsv($handle, ['Total Records', $logs->count()]);
            fputcsv($handle, []);

            fputcsv($handle, ['Log ID', 'Timestamp', 'Operator / User', 'User Email', 'Category', 'Action Taken', 'Target ID', 'IP Address', 'Details']);

            foreach ($logs as $log) {
                $detailsStr = '';
                if ($log->details && is_array($log->details)) {
                    $parts = [];
                    foreach ($log->details as $k => $v) {
                        $parts[] = "$k: " . (is_array($v) ? json_encode($v) : $v);
                    }
                    $detailsStr = implode(' | ', $parts);
                }

                fputcsv($handle, [
                    $log->id,
                    $log->created_at ? $log->created_at->format('Y-m-d H:i:s') : 'N/A',
                    $log->user ? $log->user->name : 'System Process',
                    $log->user ? $log->user->email : 'N/A',
                    strtoupper($log->target_type ?? 'SYSTEM'),
                    $log->action,
                    $log->target_id ?? 'N/A',
                    $log->ip_address ?? '127.0.0.1',
                    $detailsStr,
                ]);
            }

            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Export companies to CSV with freight operations metrics.
     */
    public function exportCsv()
    {
        $companies = Company::with(['users', 'modules'])->get();

        $companyIds = $companies->pluck('id')->toArray();
        $oceanCounts = DB::table('ocean_imports')->whereIn('company_id', $companyIds)
            ->select('company_id', DB::raw('count(*) as cnt'))->groupBy('company_id')->pluck('cnt', 'company_id');
        $oceanExpCounts = DB::table('ocean_exports')->whereIn('company_id', $companyIds)
            ->select('company_id', DB::raw('count(*) as cnt'))->groupBy('company_id')->pluck('cnt', 'company_id');
        $airCounts = DB::table('air_imports')->whereIn('company_id', $companyIds)
            ->select('company_id', DB::raw('count(*) as cnt'))->groupBy('company_id')->pluck('cnt', 'company_id');
        $airExpCounts = DB::table('air_exports')->whereIn('company_id', $companyIds)
            ->select('company_id', DB::raw('count(*) as cnt'))->groupBy('company_id')->pluck('cnt', 'company_id');
        $truckCounts = DB::table('truck_shipments')->whereIn('company_id', $companyIds)
            ->select('company_id', DB::raw('count(*) as cnt'))->groupBy('company_id')->pluck('cnt', 'company_id');

        $csv = "Company,Code,Country,Subdomain,Admin,Email,Phone,Status,Subscription,Users Count,Ocean Shipments,Air Shipments,Truck Shipments,Total Freight Jobs,Modules,Created\n";
        foreach ($companies as $c) {
            $admin = $c->users->first();
            $modules = $c->modules->pluck('module_key')->implode('; ');
            $ocean = ($oceanCounts[$c->id] ?? 0) + ($oceanExpCounts[$c->id] ?? 0);
            $air = ($airCounts[$c->id] ?? 0) + ($airExpCounts[$c->id] ?? 0);
            $truck = $truckCounts[$c->id] ?? 0;
            $tot = $ocean + $air + $truck;

            $csv .= implode(',', [
                '"' . str_replace('"', '""', $c->name) . '"',
                '"' . ($c->code ?? '') . '"',
                '"' . ($c->country ?? 'Global') . '"',
                '"' . ($c->subdomain ?? 'app') . '"',
                '"' . ($admin?->name ?? '') . '"',
                '"' . ($admin?->email ?? '') . '"',
                '"' . ($c->phone ?? '') . '"',
                $c->status,
                $c->subscription_status ?? 'trial',
                $c->users->count(),
                $ocean,
                $air,
                $truck,
                $tot,
                '"' . $modules . '"',
                $c->created_at?->format('Y-m-d') ?? '',
            ]) . "\n";
        }

        return response($csv, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="freight-companies-' . date('Y-m-d') . '.csv"',
        ]);
    }
}
