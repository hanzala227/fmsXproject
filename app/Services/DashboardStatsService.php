<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Carbon\Carbon;
use App\Models\Company;
use App\Models\User;
use App\Models\Ticket;
use App\Models\SuperAdminAuditLog;
use App\Models\CarrierApiConfig;

class DashboardStatsService
{
    /**
     * Return the stats array used by the Super-Admin dashboard.
     * If a date (YYYY-MM-DD) is provided, the snapshot is taken as-of that date.
     */
    public function getStats(?string $selectedDate = null): array
    {
        $asOfDate = null;
        if (!empty($selectedDate)) {
            try {
                $asOfDate = Carbon::parse($selectedDate)->endOfDay();
            } catch (\Throwable $e) {
                $selectedDate = null;
                $asOfDate = null;
            }
        }

        $applyAsOf = function ($query, $dateCol = 'created_at') use ($asOfDate) {
            if ($asOfDate) {
                $query->where($dateCol, '<=', $asOfDate);
            }
            return $query;
        };

        // Dynamic 6-Month Trend Data anchored to selected date or current time
        $anchorDate = $asOfDate ? $asOfDate->copy() : Carbon::now();
        $months = [];
        $companyGrowthData = [];
        $oceanVolumeData = [];
        $airVolumeData = [];
        $truckVolumeData = [];

        for ($i = 5; $i >= 0; $i--) {
            $monthDate = $anchorDate->copy()->subMonths($i);
            $start = $monthDate->copy()->startOfMonth();
            $end = $monthDate->copy()->endOfMonth();
            if ($asOfDate && $end->gt($asOfDate)) {
                $end = $asOfDate->copy();
            }
            $label = $monthDate->format('M');
            $months[] = $label;

            if ($start->gt($end)) {
                $companyGrowthData[] = 0;
                $oceanVolumeData[] = 0;
                $airVolumeData[] = 0;
                $truckVolumeData[] = 0;
            } else {
                $companyGrowthData[] = Schema::hasTable('companies')
                    ? Company::whereBetween('created_at', [$start, $end])->count()
                    : 0;

                $oceanCount = (Schema::hasTable('ocean_imports') ? DB::table('ocean_imports')->whereBetween('created_at', [$start, $end])->count() : 0)
                            + (Schema::hasTable('ocean_exports') ? DB::table('ocean_exports')->whereBetween('created_at', [$start, $end])->count() : 0);
                $oceanVolumeData[] = $oceanCount;

                $airCount = (Schema::hasTable('air_imports') ? DB::table('air_imports')->whereBetween('created_at', [$start, $end])->count() : 0)
                          + (Schema::hasTable('air_exports') ? DB::table('air_exports')->whereBetween('created_at', [$start, $end])->count() : 0);
                $airVolumeData[] = $airCount;

                $truckCount = Schema::hasTable('truck_shipments')
                    ? DB::table('truck_shipments')->whereBetween('created_at', [$start, $end])->count()
                    : 0;
                $truckVolumeData[] = $truckCount;
            }
        }

        // Operational Counts as of selected date
        $oceanImports = Schema::hasTable('ocean_imports') ? $applyAsOf(DB::table('ocean_imports'))->count() : 0;
        $oceanExports = Schema::hasTable('ocean_exports') ? $applyAsOf(DB::table('ocean_exports'))->count() : 0;
        $oceanShipments = $oceanImports + $oceanExports;
        $oceanContainers = (Schema::hasTable('ocean_import_containers') ? $applyAsOf(DB::table('ocean_import_containers'))->count() : 0)
                         + (Schema::hasTable('ocean_export_containers') ? $applyAsOf(DB::table('ocean_export_containers'))->count() : 0);
        $oceanHbls = (Schema::hasTable('ocean_import_hbls') ? $applyAsOf(DB::table('ocean_import_hbls'))->count() : 0)
                   + (Schema::hasTable('ocean_export_hbls') ? $applyAsOf(DB::table('ocean_export_hbls'))->count() : 0);

        $airImports = Schema::hasTable('air_imports') ? $applyAsOf(DB::table('air_imports'))->count() : 0;
        $airExports = Schema::hasTable('air_exports') ? $applyAsOf(DB::table('air_exports'))->count() : 0;
        $airShipments = $airImports + $airExports;
        $airHawbs = (Schema::hasTable('air_import_hbls') ? $applyAsOf(DB::table('air_import_hbls'))->count() : 0)
                  + (Schema::hasTable('air_export_hbls') ? $applyAsOf(DB::table('air_export_hbls'))->count() : 0);

        $truckShipments = Schema::hasTable('truck_shipments') ? $applyAsOf(DB::table('truck_shipments'))->count() : 0;
        $totalMovements = $oceanShipments + $airShipments + $truckShipments;

        $activeCarrierApis = Schema::hasTable('carrier_api_configs')
            ? CarrierApiConfig::where('is_active', true)->where('carrier_code', 'shipmentbeat')->count()
            : 0;

        $invoicedSum = Schema::hasTable('invoices')
            ? (float) $applyAsOf(DB::table('invoices')->where('status', '!=', 'cancelled'))->sum('total_amount')
            : 0;

        // Base subscription revenue per active tenant as of selected date
        $activeTenantsCount = Schema::hasTable('companies')
            ? $applyAsOf(Company::where('subscription_status', 'active'))->count()
            : 0;

        $monthlyRevenue = 0.0;
        if (Schema::hasTable('companies') && Schema::hasTable('module_packages')) {
            $revenueQuery = DB::table('companies')
                ->join('module_packages', 'companies.plan_id', '=', 'module_packages.id')
                ->where('companies.subscription_status', 'active');
            if ($asOfDate) {
                $revenueQuery->where('companies.created_at', '<=', $asOfDate);
            }
            $monthlyRevenue = (float) $revenueQuery->sum('module_packages.price');
        }

        if ($monthlyRevenue <= 0 && $activeTenantsCount > 0) {
            $monthlyRevenue = $activeTenantsCount * 250;
        }

        // Currency & Exchange Rate conversion scoped to logged-in user
        $user = auth()->user();
        $userCurrencyCode = $user ? $user->getSetting('base_currency', 'USD') : 'USD';
        $userCurrency = Schema::hasTable('currencies')
            ? (\App\Models\Currency::where('code', $userCurrencyCode)->first() ?? \App\Models\Currency::where('code', 'USD')->first())
            : null;

        $exchangeRate = (float) ($userCurrency->exchange_rate ?? 1.0);
        $currencySymbol = $userCurrency->symbol ?? '$';
        if ($exchangeRate <= 0) $exchangeRate = 1.0;

        $convertedMonthlyRevenue = $monthlyRevenue * $exchangeRate;
        $convertedInvoicedSum = $invoicedSum * $exchangeRate;

        // Recent freight operations (live cross-table feed)
        $recentOcean = collect();
        if (Schema::hasTable('ocean_imports') && Schema::hasTable('companies')) {
            $q = DB::table('ocean_imports')
                ->leftJoin('companies', 'ocean_imports.company_id', '=', 'companies.id')
                ->select(
                    'ocean_imports.id',
                    'ocean_imports.mbl_no as ref_no',
                    'ocean_imports.ship_mode',
                    'ocean_imports.created_at',
                    'companies.name as company_name',
                    DB::raw('"Ocean Import" as mode'),
                    DB::raw('"#0284c7" as mode_color'),
                    DB::raw('"fa-ship" as mode_icon')
                )->orderByDesc('ocean_imports.created_at');
            $recentOcean = $applyAsOf($q, 'ocean_imports.created_at')->take(3)->get();
        }

        $recentAir = collect();
        if (Schema::hasTable('air_imports') && Schema::hasTable('companies')) {
            $q = DB::table('air_imports')
                ->leftJoin('companies', 'air_imports.company_id', '=', 'companies.id')
                ->select(
                    'air_imports.id',
                    'air_imports.mawb_no as ref_no',
                    'air_imports.ship_mode',
                    'air_imports.created_at',
                    'companies.name as company_name',
                    DB::raw('"Air Import" as mode'),
                    DB::raw('"#6366f1" as mode_color'),
                    DB::raw('"fa-plane" as mode_icon')
                )->orderByDesc('air_imports.created_at');
            $recentAir = $applyAsOf($q, 'air_imports.created_at')->take(3)->get();
        }

        $recentTruck = collect();
        if (Schema::hasTable('truck_shipments') && Schema::hasTable('companies')) {
            $q = DB::table('truck_shipments')
                ->leftJoin('companies', 'truck_shipments.company_id', '=', 'companies.id')
                ->select(
                    'truck_shipments.id',
                    'truck_shipments.mbl_no as ref_no',
                    'truck_shipments.ship_type as ship_mode',
                    'truck_shipments.created_at',
                    'companies.name as company_name',
                    DB::raw('"Land Transport" as mode'),
                    DB::raw('"#f59e0b" as mode_color'),
                    DB::raw('"fa-truck" as mode_icon')
                )->orderByDesc('truck_shipments.created_at');
            $recentTruck = $applyAsOf($q, 'truck_shipments.created_at')->take(2)->get();
        }

        $recentShipments = collect($recentOcean)->concat(collect($recentAir))->concat(collect($recentTruck))->sortByDesc('created_at')->take(5)->values();

        // Open bugs and support tickets as of date
        $openBugsCount = Schema::hasTable('tickets') ? $applyAsOf(Ticket::where('status', 'Open'))->count() : 0;
        $openSupportTicketsCount = Schema::hasTable('tickets') ? $applyAsOf(Ticket::whereIn('status', ['Open', 'In Progress']))->count() : 0;
        $openTicketsList = Schema::hasTable('tickets')
            ? $applyAsOf(Ticket::with(['company', 'user'])->where('status', 'Open')->latest())->take(4)->get()
            : collect();

        $totalCompanies = Schema::hasTable('companies') ? $applyAsOf(Company::query())->count() : 0;
        $trialCompanies = Schema::hasTable('companies') ? $applyAsOf(Company::where('subscription_status', 'trial'))->count() : 0;
        $suspendedCompanies = Schema::hasTable('companies') ? $applyAsOf(Company::where(function ($q) {
            $q->where('status', 'inactive')->orWhere('subscription_status', 'suspended');
        }))->count() : 0;
        $totalUsers = Schema::hasTable('users') ? $applyAsOf(User::where('role', '!=', 'SuperAdmin'))->count() : 0;

        $recentCompanies = Schema::hasTable('companies') ? $applyAsOf(Company::withCount('users')->latest())->take(5)->get() : collect();
        $recentLogs = Schema::hasTable('super_admin_audit_logs') ? $applyAsOf(SuperAdminAuditLog::with('user')->latest('created_at'), 'created_at')->take(5)->get() : collect();

        return [
            'total_companies' => $totalCompanies,
            'active_companies' => $activeTenantsCount,
            'trial_companies' => $trialCompanies,
            'suspended_companies' => $suspendedCompanies,
            'total_users' => $totalUsers,
            'open_bugs' => $openBugsCount,
            'support_tickets' => $openSupportTicketsCount,
            'active_migrations' => Schema::hasTable('migration_projects') ? $applyAsOf(DB::table('migration_projects')->where('status', 'in_progress'))->count() : 0,
            'monthly_revenue' => $convertedMonthlyRevenue,
            'platform_invoiced_volume' => $convertedInvoicedSum,
            'currency_code' => $userCurrencyCode,
            'currency_symbol' => $currencySymbol,
            
            // Freight Pulse
            'ocean_shipments' => $oceanShipments,
            'ocean_containers' => $oceanContainers,
            'ocean_hbls' => $oceanHbls,
            'air_shipments' => $airShipments,
            'air_hawbs' => $airHawbs,
            'truck_shipments' => $truckShipments,
            'total_freight_movements' => $totalMovements,
            'active_carrier_apis' => $activeCarrierApis,

            'recent_companies' => $recentCompanies,
            'recent_logs' => $recentLogs,
            'recent_shipments' => $recentShipments,
            'open_tickets_list' => $openTicketsList,
            
            // Real charts
            'monthly_growth' => [
                'labels' => $months,
                'data' => $companyGrowthData,
            ],
            'freight_trends' => [
                'labels' => $months,
                'ocean' => $oceanVolumeData,
                'air' => $airVolumeData,
                'truck' => $truckVolumeData,
            ],
            'selected_date' => $selectedDate,
        ];
    }
}
