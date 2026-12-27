<?php

namespace App\Http\Controllers;

use App\Models\AirExport;
use App\Models\AirImport;
use App\Models\Charge;
use App\Models\OceanExport;
use App\Models\OceanImport;
use App\Models\Quotation;
use App\Models\TradePartner;
use App\Models\ShipmentStatusLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index()
    {
        $data = $this->calculateDashboardData();
        return view('dashboard', $data);
    }

    /**
     * AJAX: Return chart data as JSON for a given period range
     */
    public function chartData(Request $request)
    {
        $type   = $request->input('type', 'balance');
        $period = (int) $request->input('period', 6);

        if ($period < 1)  $period = 6;
        if ($period > 36) $period = 36;

        if ($type === 'forecast') {
            return response()->json($this->calculateSalesForecast($period));
        }

        return response()->json($this->calculateBalanceChart($period));
    }

    protected function calculateDashboardData()
    {
        return [
            'kpis'                 => $this->calculateKpis(),
            'todos'                => $this->calculateTodos(),
            'balanceChart'         => $this->calculateBalanceChart(),
            'forecastChart'        => $this->calculateSalesForecast(),
            'shipmentDistribution' => $this->calculateShipmentDistribution(),
            'tasks'                => $this->calculateTasks(),
        ];
    }

    // ─────────────────────────────────────────────────────────
    //  KPI CARDS
    // ─────────────────────────────────────────────────────────

    protected function calculateKpis()
    {
        $companyId = $this->getCompanyId(false);
        $arTotal = 0; $apTotal = 0;
        $oceanImportCount = 0; $oceanExportCount = 0; $airImportCount = 0; $airExportCount = 0;
        $allClientIds = collect();
        $activeIds = collect();
        $activeLastYearIds = collect();

        try {
            // Use reportable Invoice table sums in USD (excluding cancelled/voided), scoped to tenant
            $invQuery = \App\Models\Invoice::reportable();
            if ($companyId) {
                $invQuery->where('company_id', $companyId);
            }
            $invAr = (float) (clone $invQuery)->where('type', 'AR')->sum('total_amount_usd');
            $invAp = (float) (clone $invQuery)->where('type', 'AP')->sum('total_amount_usd');
            $arTotal = $invAr;
            $apTotal = $invAp;
        } catch (\Exception $e) {}

        try { $oceanImportCount = $this->scopeTenant(OceanImport::query(), $companyId)->count(); } catch (\Exception $e) {}
        try { $oceanExportCount = $this->scopeTenant(OceanExport::query(), $companyId)->count(); } catch (\Exception $e) {}
        try { $airImportCount   = $this->scopeTenant(AirImport::query(), $companyId)->count(); }   catch (\Exception $e) {}
        try { $airExportCount   = $this->scopeTenant(AirExport::query(), $companyId)->count(); }   catch (\Exception $e) {}

        $totalVolume = $oceanImportCount + $oceanExportCount + $airImportCount + $airExportCount;

        try {
            $allClientIds = $this->scopeTenant(TradePartner::query(), $companyId)
                ->whereIn(DB::raw('UPPER(type)'), ['CS', 'CLIENT', 'CUSTOMER'])
                ->pluck('id');
        } catch (\Exception $e) {}

        $sixMonthsAgo    = now()->subMonths(6);
        $twelveMonthsAgo = now()->subMonths(12);

        if ($allClientIds->isNotEmpty()) {
            $activeIds         = $this->getActiveCustomerIds($companyId, $allClientIds, $sixMonthsAgo);
            $activeLastYearIds = $this->getActiveCustomerIds($companyId, $allClientIds, $twelveMonthsAgo);
        }

        // Active / Deactivated customer counts use the same rule as the Customer List filter:
        // Active = not soft-deleted AND status is not INACTIVE.
        // Deactivated = soft-deleted OR status is INACTIVE.
        $activeCustomers = 0;
        $deactivatedCustomers = 0;
        try {
            $activeCustomers = $this->scopeTenant(TradePartner::query(), $companyId)
                ->where(function ($q) {
                    $q->whereNull('status')
                      ->orWhereRaw('UPPER(status) != ?', ['INACTIVE']);
                })
                ->count();
        } catch (\Exception $e) {}
        try {
            $deactivatedCustomers = $this->scopeTenant(TradePartner::withTrashed(), $companyId)
                ->where(function ($q) {
                    $q->whereNotNull('deleted_at')
                      ->orWhereRaw('UPPER(status) = ?', ['INACTIVE']);
                })
                ->count();
        } catch (\Exception $e) {}

        $lostCustomers   = $allClientIds->diff($activeLastYearIds)->count();
        $totalProfit     = $arTotal - $apTotal;

        $prevArTotal = 0; $prevApTotal = 0; $prevVolume = 0;
        try {
            $prevArTotal = (float) $this->scopeTenant(Charge::query(), $companyId)->where('type', 'AR')->where('created_at', '<', now()->subMonth())->sum('amount');
            $prevApTotal = (float) $this->scopeTenant(Charge::query(), $companyId)->where('type', 'AP')->where('created_at', '<', now()->subMonth())->sum('amount');
            if ($prevArTotal == 0 && $prevApTotal == 0) {
                $invPrior = \App\Models\Invoice::query();
                if ($companyId) {
                    $invPrior->where('company_id', $companyId);
                }
                $prevArTotal = (float) (clone $invPrior)->where('type', 'AR')->where('created_at', '<', now()->subMonth())->sum('total_amount');
                $prevApTotal = (float) (clone $invPrior)->where('type', 'AP')->where('created_at', '<', now()->subMonth())->sum('total_amount');
            }
        } catch (\Exception $e) {}
        $prevProfit = $prevArTotal - $prevApTotal;

        try {
            $prevVolume = $this->scopeTenant(OceanImport::query(), $companyId)->where('created_at', '<', now()->subMonths(6))->count()
                + $this->scopeTenant(OceanExport::query(), $companyId)->where('created_at', '<', now()->subMonths(6))->count()
                + $this->scopeTenant(AirImport::query(), $companyId)->where('created_at', '<', now()->subMonths(6))->count()
                + $this->scopeTenant(AirExport::query(), $companyId)->where('created_at', '<', now()->subMonths(6))->count();
        } catch (\Exception $e) {}

        $profitChangePercent = $prevProfit > 0 ? round((($totalProfit - $prevProfit) / $prevProfit) * 100, 1) : 0;
        $volumeChangePercent = $prevVolume > 0 ? round((($totalVolume - $prevVolume) / $prevVolume) * 100, 1) : 0;

        return compact('totalProfit', 'totalVolume', 'activeCustomers', 'lostCustomers',
            'deactivatedCustomers', 'profitChangePercent', 'volumeChangePercent', 'prevProfit', 'prevVolume');
    }

    // ─────────────────────────────────────────────────────────
    //  TO-DO LIST
    // ─────────────────────────────────────────────────────────

    protected function calculateTodos()
    {
        $companyId = $this->getCompanyId(false);
        $todos = [];
        $seenBookings = [];

        try {
            $logs = $this->scopeTenant(ShipmentStatusLog::query(), $companyId)
                ->with('shipment')
                ->where('created_at', '>=', now()->subDays(60))
                ->latest()
                ->take(100)
                ->get();

            foreach ($logs as $log) {
                $shipment = $log->shipment;
                if (!$shipment) continue;

                $fileNo = $shipment->file_no ?? $shipment->booking_no ?? $shipment->mawb_no ?? 'N/A';
                $bookingKey = class_basename($log->shipment_type) . '_' . $shipment->id;

                // Prevent duplicate rows for the same booking
                if (isset($seenBookings[$bookingKey]) || (isset($seenBookings[$fileNo]) && $fileNo !== 'N/A')) {
                    continue;
                }
                $seenBookings[$bookingKey] = true;
                if ($fileNo !== 'N/A') {
                    $seenBookings[$fileNo] = true;
                }

                $mblNo  = $shipment->mbl_no ?? $shipment->mawb_no ?? '--';
                $pod    = $shipment->portOfDischarge?->name 
                    ?? $shipment->podPort?->name 
                    ?? $shipment->dstPort?->name 
                    ?? $shipment->destinationPort?->name 
                    ?? '--';
                $eta    = $shipment->eta ?? $shipment->created_at;
                $statusName = $log->status_name ?? $log->status_code ?? 'Update';

                $hblNo = '--';
                if (isset($shipment->hbls) && $shipment->hbls instanceof \Illuminate\Support\Collection && $shipment->hbls->isNotEmpty()) {
                    $latestHbl = $shipment->hbls->sortByDesc(fn($h) => $h->updated_at ?? $h->created_at ?? $h->id)->first();
                    $hblNo = $latestHbl ? ($latestHbl->hbl_no ?? $latestHbl->hawb_no ?? '--') : '--';
                }

                $consignee = $shipment->consignee?->name 
                    ?? $shipment->dmConsignee?->name 
                    ?? $shipment->customer?->name 
                    ?? $shipment->dmCustomer?->name 
                    ?? '--';

                $badgeClass = 'bg-pre-alert';
                if (stripos($statusName, 'arrival') !== false) {
                    $badgeClass = 'bg-arrival';
                } elseif (stripos($statusName, 'invoice') !== false) {
                    $badgeClass = 'bg-invoice';
                } elseif (stripos($statusName, 'block') !== false) {
                    $badgeClass = 'bg-blocked';
                } elseif (stripos($statusName, 'update') !== false) {
                    $badgeClass = 'bg-updated';
                } elseif (stripos($statusName, 'create') !== false) {
                    $badgeClass = 'bg-created';
                }

                $editUrl = '';
                if ($shipment instanceof \App\Models\OceanImport) {
                    $editUrl = route('ocean-import.edit', $shipment->id);
                } elseif ($shipment instanceof \App\Models\OceanExport) {
                    $editUrl = route('ocean-export.edit', $shipment->id);
                } elseif ($shipment instanceof \App\Models\AirImport) {
                    $editUrl = route('air-import.edit', $shipment->id);
                } elseif ($shipment instanceof \App\Models\AirExport) {
                    $editUrl = route('air-export.edit', $shipment->id);
                } elseif ($shipment instanceof \App\Models\AirBooking) {
                    $editUrl = route('air-bookings.edit', $shipment->id);
                } elseif ($shipment instanceof \App\Models\OceanBooking) {
                    $editUrl = route('ocean-bookings.edit', $shipment->id);
                }

                $todos[] = [
                    'id'            => $shipment->id,
                    'task'          => $statusName,
                    'file_no'       => $fileNo,
                    'eta'           => $eta instanceof \Carbon\Carbon ? $eta->format('m-d-Y') : (is_string($eta) ? substr($eta, 0, 10) : '--'),
                    'mbl'           => $mblNo,
                    'hbl'           => $hblNo,
                    'pod'           => $pod,
                    'consignee'     => $consignee,
                    'status'        => $statusName,
                    'badgeClass'    => $badgeClass,
                    'shipment_type' => class_basename($log->shipment_type),
                    'edit_url'      => $editUrl,
                ];

                if (count($todos) >= 10) {
                    break;
                }
            }
        } catch (\Exception $e) {}

        // If fewer than 10, backfill with recent shipments from modules scoped to tenant
        if (count($todos) < 10) {
            try {
                $shipmentConfigs = [
                    ['model' => \App\Models\OceanImport::class, 'type' => 'OceanImport', 'task' => 'Pre-alert', 'route' => 'ocean-import.edit', 'relations' => ['portOfDischarge', 'dmConsignee', 'hbls']],
                    ['model' => \App\Models\OceanExport::class, 'type' => 'OceanExport', 'task' => 'Pre-alert', 'route' => 'ocean-export.edit', 'relations' => ['portOfDischarge', 'dmConsignee', 'hbls']],
                    ['model' => \App\Models\AirImport::class,   'type' => 'AirImport',   'task' => 'Pre-alert', 'route' => 'air-import.edit',   'relations' => ['dstPort', 'dmConsignee', 'hbls']],
                    ['model' => \App\Models\AirExport::class,   'type' => 'AirExport',   'task' => 'Pre-alert', 'route' => 'air-export.edit',   'relations' => ['dstPort', 'consignee', 'dmConsignee', 'hbls']],
                ];

                foreach ($shipmentConfigs as $cfg) {
                    if (count($todos) >= 10) break;

                    $recent = $this->scopeTenant($cfg['model']::query(), $companyId)
                        ->with($cfg['relations'])
                        ->latest()
                        ->take(5)
                        ->get();

                    foreach ($recent as $s) {
                        $fileNo = $s->file_no ?? $s->booking_no ?? $s->mawb_no ?? 'N/A';
                        $bookingKey = $cfg['type'] . '_' . $s->id;

                        if (isset($seenBookings[$bookingKey]) || (isset($seenBookings[$fileNo]) && $fileNo !== 'N/A')) {
                            continue;
                        }
                        $seenBookings[$bookingKey] = true;
                        if ($fileNo !== 'N/A') $seenBookings[$fileNo] = true;

                        $pod = $s->portOfDischarge?->name ?? $s->dstPort?->name ?? $s->podPort?->name ?? '--';
                        $eta = $s->eta ? ($s->eta instanceof \Carbon\Carbon ? $s->eta->format('m-d-Y') : substr($s->eta, 0, 10)) : '--';
                        $hblNo = '--';
                        if (isset($s->hbls) && $s->hbls instanceof \Illuminate\Support\Collection && $s->hbls->isNotEmpty()) {
                            $latestHbl = $s->hbls->sortByDesc(fn($h) => $h->updated_at ?? $h->created_at ?? $h->id)->first();
                            $hblNo = $latestHbl ? ($latestHbl->hbl_no ?? $latestHbl->hawb_no ?? '--') : '--';
                        }
                        $consignee = $s->consignee?->name ?? $s->dmConsignee?->name ?? $s->customer?->name ?? $s->dmCustomer?->name ?? '--';

                        $todos[] = [
                            'id'            => $s->id,
                            'task'          => $cfg['task'],
                            'file_no'       => $fileNo,
                            'eta'           => $eta,
                            'mbl'           => $s->mbl_no ?? $s->mawb_no ?? '--',
                            'hbl'           => $hblNo,
                            'pod'           => $pod,
                            'consignee'     => $consignee,
                            'status'        => 'Pending',
                            'badgeClass'    => 'bg-pre-alert',
                            'shipment_type' => $cfg['type'],
                            'edit_url'      => route($cfg['route'], $s->id),
                        ];

                        if (count($todos) >= 10) break;
                    }
                }
            } catch (\Exception $e) {}
        }

        return $todos;
    }

    protected function calculateShipmentDistribution()
    {
        $companyId = $this->getCompanyId(false);
        $oceanImportCount = 0; $oceanExportCount = 0; $airImportCount = 0; $airExportCount = 0;
        try { $oceanImportCount = $this->scopeTenant(OceanImport::query(), $companyId)->count(); } catch (\Exception $e) {}
        try { $oceanExportCount = $this->scopeTenant(OceanExport::query(), $companyId)->count(); } catch (\Exception $e) {}
        try { $airImportCount   = $this->scopeTenant(AirImport::query(), $companyId)->count(); }   catch (\Exception $e) {}
        try { $airExportCount   = $this->scopeTenant(AirExport::query(), $companyId)->count(); }   catch (\Exception $e) {}

        return [
            'labels' => ['Ocean Import', 'Ocean Export', 'Air Import', 'Air Export'],
            'series' => [$oceanImportCount, $oceanExportCount, $airImportCount, $airExportCount]
        ];
    }

    // ─────────────────────────────────────────────────────────
    //  BALANCE OVERVIEW CHART  (period = months to show)
    // ─────────────────────────────────────────────────────────

    protected function calculateBalanceChart($period = 6)
    {
        $companyId = $this->getCompanyId(false);
        $months          = [];
        $revenueData     = [];
        $expenseData     = [];
        $rawRevenueTotal = 0;
        $rawExpenseTotal = 0;

        for ($i = $period - 1; $i >= 0; $i--) {
            $date = now()->subMonths($i);
            $months[] = $date->format('M Y');

            $revenue = 0;
            $expense = 0;

            try {
                $revenue = (float) $this->scopeTenant(Charge::query(), $companyId)
                    ->where('type', 'AR')
                    ->whereYear('created_at', $date->year)
                    ->whereMonth('created_at', $date->month)
                    ->sum('amount');

                $expense = (float) $this->scopeTenant(Charge::query(), $companyId)
                    ->where('type', 'AP')
                    ->whereYear('created_at', $date->year)
                    ->whereMonth('created_at', $date->month)
                    ->sum('amount');

                if ($revenue == 0 && $expense == 0) {
                    $invQ = \App\Models\Invoice::reportable();
                    if ($companyId) {
                        $invQ->where('company_id', $companyId);
                    }
                    $revenue = (float) (clone $invQ)->where('type', 'AR')
                        ->whereYear('created_at', $date->year)
                        ->whereMonth('created_at', $date->month)
                        ->sum('total_amount_usd');

                    $expense = (float) (clone $invQ)->where('type', 'AP')
                        ->whereYear('created_at', $date->year)
                        ->whereMonth('created_at', $date->month)
                        ->sum('total_amount_usd');
                }
            } catch (\Exception $e) {}

            $rawRevenueTotal += $revenue;
            $rawExpenseTotal += $expense;
            $revenueData[] = round($revenue / 1000, 2);
            $expenseData[] = round($expense / 1000, 2);
        }

        $profitRatio = $rawRevenueTotal > 0
            ? round((($rawRevenueTotal - $rawExpenseTotal) / $rawRevenueTotal) * 100, 1)
            : 0;

        return compact('months', 'revenueData', 'expenseData', 'rawRevenueTotal', 'rawExpenseTotal', 'profitRatio')
            + ['totalRevenue' => $rawRevenueTotal, 'totalExpenses' => $rawExpenseTotal];
    }

    // ─────────────────────────────────────────────────────────
    //  SALES FORECAST CHART  (period = months to look back)
    // ─────────────────────────────────────────────────────────

    protected function calculateSalesForecast($period = 12)
    {
        $companyId = $this->getCompanyId(false);
        $goal = 0; $pendingForecast = 0; $revenue = 0;

        try {
            $sinceDate = now()->subMonths($period);
            $quoteQuery = $this->scopeTenant(Quotation::query(), $companyId)->where('created_at', '>=', $sinceDate);

            $goal = (float) (clone $quoteQuery)->sum('total_amount');
            if ($goal == 0) {
                $goal = (float) (clone $quoteQuery)->sum('amount');
            }

            $pendingForecast = (float) (clone $quoteQuery)
                ->whereNotIn('status', ['approved', 'won', 'closed'])->sum('total_amount');
            if ($pendingForecast == 0) {
                $pendingForecast = (float) (clone $quoteQuery)
                    ->whereNotIn('status', ['approved', 'won', 'closed'])->sum('amount');
            }

            $revenue = (float) (clone $quoteQuery)
                ->whereIn('status', ['approved', 'won'])->sum('total_amount');
            if ($revenue == 0) {
                $revenue = (float) (clone $quoteQuery)
                    ->whereIn('status', ['approved', 'won'])->sum('amount');
            }
        } catch (\Exception $e) {}

        return compact('goal', 'pendingForecast', 'revenue') + ['categories' => ['Total Forecasted Value']];
    }

    // ─────────────────────────────────────────────────────────
    //  TASKS STATUS TABLE
    // ─────────────────────────────────────────────────────────

    protected function calculateTasks()
    {
        $companyId = $this->getCompanyId(false);
        $tasks = [];

        try {
            $quotations = $this->scopeTenant(Quotation::query(), $companyId)
                ->with(['customer', 'salesPerson', 'op'])
                ->latest()
                ->take(10)
                ->get();

            foreach ($quotations as $q) {
                // OP Representative (Ticket 03)
                $opUser = $q->op ?? $q->salesPerson;
                $opRepName = $opUser?->name ?? 'Unassigned';
                $opRepInitial = $opUser ? substr($opUser->name, 0, 1) : '?';

                // Find connected HBL / HAWB / Shipment (Ticket 02 & 04)
                $hblCandidates = collect();
                $connectedShipment = null;

                if (!empty($q->quote_no)) {
                    if ($h = $this->scopeTenant(\App\Models\OceanExportHbl::query(), $companyId)->where('quotation_no', $q->quote_no)->latest('updated_at')->first()) {
                        if ($h->hbl_no) $hblCandidates->push(['model' => $h, 'no' => $h->hbl_no, 'type' => 'OE_HBL', 'time' => $h->updated_at ?? $h->created_at ?? $h->id]);
                    }
                    if ($h = $this->scopeTenant(\App\Models\AirExportHbl::query(), $companyId)->where('quotation_no', $q->quote_no)->latest('updated_at')->first()) {
                        if ($h->hawb_no) $hblCandidates->push(['model' => $h, 'no' => $h->hawb_no, 'type' => 'AE_HAWB', 'time' => $h->updated_at ?? $h->created_at ?? $h->id]);
                    }
                    if ($h = $this->scopeTenant(\App\Models\OceanImportHbl::query(), $companyId)->where('quotation_no', $q->quote_no)->latest('updated_at')->first()) {
                        if ($h->hbl_no) $hblCandidates->push(['model' => $h, 'no' => $h->hbl_no, 'type' => 'OI_HBL', 'time' => $h->updated_at ?? $h->created_at ?? $h->id]);
                    }
                    if ($h = $this->scopeTenant(\App\Models\AirImportHbl::query(), $companyId)->where('quotation_id', $q->id)->latest('updated_at')->first()) {
                        if ($h->hawb_no) $hblCandidates->push(['model' => $h, 'no' => $h->hawb_no, 'type' => 'AI_HAWB', 'time' => $h->updated_at ?? $h->created_at ?? $h->id]);
                    }
                }

                if (!empty($q->booking_no)) {
                    if ($oe = $this->scopeTenant(\App\Models\OceanExport::query(), $companyId)->where('booking_no', $q->booking_no)->with('hbls')->first()) {
                        $connectedShipment = $oe;
                        if ($oe->hbls && $oe->hbls->isNotEmpty()) {
                            $latest = $oe->hbls->sortByDesc(fn($x) => $x->updated_at ?? $x->created_at ?? $x->id)->first();
                            if ($latest && $latest->hbl_no) {
                                $hblCandidates->push(['model' => $latest, 'no' => $latest->hbl_no, 'type' => 'OE_HBL', 'time' => $latest->updated_at ?? $latest->created_at ?? $latest->id]);
                            }
                        }
                    }

                    if (!$connectedShipment && ($ae = $this->scopeTenant(\App\Models\AirExport::query(), $companyId)->where('booking_no', $q->booking_no)->with('hbls')->first())) {
                        $connectedShipment = $ae;
                        if ($ae->hbls && $ae->hbls->isNotEmpty()) {
                            $latest = $ae->hbls->sortByDesc(fn($x) => $x->updated_at ?? $x->created_at ?? $x->id)->first();
                            if ($latest && $latest->hawb_no) {
                                $hblCandidates->push(['model' => $latest, 'no' => $latest->hawb_no, 'type' => 'AE_HAWB', 'time' => $latest->updated_at ?? $latest->created_at ?? $latest->id]);
                            }
                        }
                    }

                    $aeHbl = $this->scopeTenant(\App\Models\AirExportHbl::query(), $companyId)->where('booking_no', $q->booking_no)->latest('updated_at')->first();
                    if ($aeHbl && $aeHbl->hawb_no) {
                        $hblCandidates->push(['model' => $aeHbl, 'no' => $aeHbl->hawb_no, 'type' => 'AE_HAWB', 'time' => $aeHbl->updated_at ?? $aeHbl->created_at ?? $aeHbl->id]);
                    }
                }

                $bestHbl = $hblCandidates->sortByDesc('time')->first();
                $hblHawbNo = $bestHbl ? $bestHbl['no'] : '--';

                // Status: the real record wins over a guess (Ticket 04)
                $qStatusLower = strtolower(trim((string) ($q->status ?? 'draft')));

                $closedStatusLabels = [
                    'cancelled' => 'Cancelled',
                    'canceled'  => 'Cancelled',
                    'lost'      => 'Lost',
                    'rejected'  => 'Rejected',
                    'expired'   => 'Expired',
                    'ghosted'   => 'Ghosted',
                ];

                // Latest status log entry, but skip the generic ones.
                $logStatusName = null;
                if ($connectedShipment) {
                    $log = $this->scopeTenant(ShipmentStatusLog::query(), $companyId)
                        ->where('shipment_type', get_class($connectedShipment))
                        ->where('shipment_id', $connectedShipment->id)
                        ->orderByDesc('event_time')
                        ->orderByDesc('id')
                        ->first();

                    $genericNames = ['created', 'updated', 'shipment created', 'shipment modified', 'status updated'];
                    if ($log && !empty($log->status_name) && !in_array(strtolower(trim($log->status_name)), $genericNames, true)) {
                        $logStatusName = trim($log->status_name);
                    }
                }

                if (isset($closedStatusLabels[$qStatusLower])) {
                    $milestoneStatus = $closedStatusLabels[$qStatusLower];
                    $milestoneBadge  = in_array($qStatusLower, ['expired', 'ghosted'], true)
                        ? 'badge-subtle-secondary'
                        : 'badge-subtle-danger';
                } elseif ($logStatusName !== null) {
                    $milestoneStatus = $logStatusName;
                    $milestoneBadge  = $this->statusBadge($logStatusName);
                } elseif ($connectedShipment && (!empty($connectedShipment->ams_no) || !empty($connectedShipment->isf_no))) {
                    $milestoneStatus = 'AMS Submitted';
                    $milestoneBadge  = 'badge-subtle-success';
                } elseif ($bestHbl) {
                    $milestoneStatus = str_contains((string) ($bestHbl['type'] ?? ''), 'HAWB') ? 'HAWB Created' : 'HBL Created';
                    $milestoneBadge  = 'badge-subtle-info';
                } elseif (!empty($q->booking_no)) {
                    $milestoneStatus = 'Booking Created';
                    $milestoneBadge  = 'badge-subtle-warning';
                } elseif (in_array($qStatusLower, ['approved', 'won', 'closed'], true)) {
                    $milestoneStatus = 'Quotation Approved';
                    $milestoneBadge  = 'badge-subtle-success';
                } elseif (in_array($qStatusLower, ['sent', 'negotiation', 'pending'], true)) {
                    $milestoneStatus = 'Quotation Sent';
                    $milestoneBadge  = 'badge-subtle-warning';
                } else {
                    $milestoneStatus = 'Draft Created';
                    $milestoneBadge  = 'badge-subtle-secondary';
                }

                // Submitted Date (Ticket 05)
                $rawSubmitted = $q->create_date ?? $q->quote_date ?? $q->created_at;
                $submittedDate = '--';
                if ($rawSubmitted) {
                    try {
                        $submittedDate = $rawSubmitted instanceof \Carbon\Carbon 
                            ? $rawSubmitted->format('M d, Y') 
                            : \Carbon\Carbon::parse($rawSubmitted)->format('M d, Y');
                    } catch (\Exception $e) {
                        $submittedDate = substr((string)$rawSubmitted, 0, 10);
                    }
                }

                $tasks[] = [
                    'name'              => $q->customer?->name
                        ?? $q->customer?->company
                        ?? ($q->quote_no ? 'Quote ' . $q->quote_no : 'Quote #' . $q->id),
                    'last_contacted'    => $q->updated_at ? $q->updated_at->format('M d, Y') : '--',
                    'op_rep_name'       => $opRepName,
                    'op_rep_initial'    => $opRepInitial,
                    'hbl_hawb'          => $hblHawbNo,
                    'status'            => $milestoneStatus,
                    'badgeClass'        => $milestoneBadge,
                    'submitted_date'    => $submittedDate,
                    'edit_url'          => route('sales.quotations.edit', $q->id),
                ];
            }
        } catch (\Exception $e) {}

        return $tasks;
    }

    /**
     * Badge class for a free-text status name.
     */
    protected function statusBadge(string $name): string
    {
        $n = strtolower($name);

        foreach (['cancel', 'lost', 'reject', 'block', 'fail'] as $word) {
            if (str_contains($n, $word)) return 'badge-subtle-danger';
        }
        foreach (['approv', 'won', 'deliver', 'arriv', 'complet', 'paid'] as $word) {
            if (str_contains($n, $word)) return 'badge-subtle-success';
        }
        foreach (['created', 'submit', 'sent'] as $word) {
            if (str_contains($n, $word)) return 'badge-subtle-info';
        }
        foreach (['expire', 'ghost', 'draft'] as $word) {
            if (str_contains($n, $word)) return 'badge-subtle-secondary';
        }

        return 'badge-subtle-warning';
    }

    /**
     * Collect distinct active customer IDs across both Master and House shipments since a cutoff date.
     */
    private function getActiveCustomerIds($companyId, Collection $allClientIds, $since): Collection
    {
        $ids = collect();
        $sources = [
            ['table' => 'ocean_imports',     'col' => 'dm_customer_id'],
            ['table' => 'ocean_exports',     'col' => 'dm_customer_id'],
            ['table' => 'air_imports',       'col' => 'dm_customer_id'],
            ['table' => 'air_exports',       'col' => 'dm_customer_id'],
            ['table' => 'ocean_import_hbls', 'col' => 'customer_id'],
            ['table' => 'ocean_export_hbls', 'col' => 'customer_id'],
            ['table' => 'air_import_hbls',   'col' => 'customer_id'],
            ['table' => 'air_export_hbls',   'col' => 'customer_id'],
        ];

        foreach ($sources as $src) {
            try {
                $q = DB::table($src['table'])
                    ->whereNull('deleted_at')
                    ->where('created_at', '>=', $since)
                    ->whereIn($src['col'], $allClientIds);

                if ($companyId) {
                    $q->where('company_id', $companyId);
                }

                $ids = $ids->merge($q->pluck($src['col']));
            } catch (\Exception $e) {}
        }

        return $ids->unique()->filter();
    }
}
