<?php

namespace App\Http\Controllers;

use App\Models\Quotation;
use App\Models\Charge;
use App\Models\Office;
use App\Models\User;
use App\Models\Port;
use App\Models\Vessel;
use App\Models\ActivityLog;
use App\Models\TradePartner;
use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class ReportController extends Controller
{
    public function volumeProfitChart(Request $request)
    {
        $offices = Office::forCurrentTenant()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']);
        $salesPersons = User::when(auth()->user()?->company_id, fn($q, $c) => $q->where('company_id', $c))->orderBy('name')->get(['id', 'name']);
        $shippingTypes = ['Ocean Export', 'Ocean Import', 'Air Export', 'Air Import', 'Trucking', 'Misc', 'Warehouse'];
        
        $volumeUnits = [
            ['value' => 'cbm', 'label' => 'CBM'],
            ['value' => 'cft', 'label' => 'CFT'],
            ['value' => 'teu', 'label' => 'TEU'],
            ['value' => 'bl', 'label' => 'B/L Count'],
        ];

        $chartTypes = [
            ['value' => 'month', 'label' => 'Month'],
            ['value' => 'office', 'label' => 'Office'],
            ['value' => 'sales', 'label' => 'Sales Person'],
            ['value' => 'shipping_type', 'label' => 'Shipping Type'],
        ];

        $barSegments = [
            ['value' => 'shipping_type', 'label' => 'Shipping Type'],
            ['value' => 'office', 'label' => 'Office'],
            ['value' => 'status', 'label' => 'Status'],
        ];

        $statuses = ['All', 'Open', 'Blocked'];

        return view('report.volume-profit-chart', compact('offices', 'salesPersons', 'shippingTypes', 'volumeUnits', 'chartTypes', 'barSegments', 'statuses'));
    }

    public function volumeProfitChartData(Request $request)
    {
        $source = $request->input('source', 'realized');
        $dateFrom = $request->input(
            'date_from',
            Carbon::now()->startOfYear()->subYear()->format('Y-m-d')
        );

        $dateTo = $request->input(
            'date_to',
            Carbon::now()->endOfMonth()->format('Y-m-d')
        );

        $shippingTypes = (array) $request->input('shipping_types', []);
        $officeId = $request->input('office_id');
        $salesPersonId = $request->input('sales_person_id');
        $volumeUnit = strtolower($request->input('volume_unit', 'cbm'));
        $periodType = $request->input('period_type', 'post_date');
        $chartType = $request->input('chart_type', 'month');
        $barSegment = $request->input('bar_segment', 'shipping_type');
        $statusFilter = strtolower($request->input('status_filter', 'all'));
        $companyId = $this->getCompanyId(true);

        /*
        |--------------------------------------------------------------------------
        | REALIZED INVOICES ENGINE (Primary Production Mode)
        |--------------------------------------------------------------------------
        */
        if ($source === 'realized') {
            $invoiceQuery = \App\Models\Invoice::where('company_id', $companyId)
                ->whereNotIn('status', ['Cancelled', 'Rejected']);

            if ($dateFrom && $dateTo) {
                $invoiceQuery->whereBetween('invoice_date', [$dateFrom, $dateTo]);
            }

            if ($officeId) {
                $invoiceQuery->where('office_id', $officeId);
            }

            if ($statusFilter === 'open') {
                $invoiceQuery->whereIn('status', ['Draft', 'Sent', 'Pending', 'Posted', 'Partial']);
            } elseif ($statusFilter === 'blocked') {
                $invoiceQuery->whereIn('status', ['Cancelled', 'Rejected', 'Overdue']);
            }

            $invoices = $invoiceQuery->with([
                'currency',
                'billTo',
                'office',
                'issuer',
                'invoiceable' => function (\Illuminate\Database\Eloquent\Relations\MorphTo $morphTo) {
                    $morphTo->morphWith([
                        \App\Models\OceanExport::class => ['pol', 'pod', 'containers', 'salesPerson'],
                        \App\Models\OceanImport::class => ['pol', 'pod', 'containers', 'salesPerson'],
                        \App\Models\AirExport::class => ['pol', 'pod', 'salesPerson'],
                        \App\Models\AirImport::class => ['pol', 'pod', 'salesPerson'],
                        \App\Models\TruckShipment::class => ['pol', 'pod', 'salesPerson'],
                    ]);
                }
            ])->get();

            if (!empty($shippingTypes)) {
                $invoices = $invoices->filter(function ($inv) use ($shippingTypes) {
                    $type = match($inv->invoiceable_type) {
                        'App\Models\OceanExport', 'OceanExport' => 'Ocean Export',
                        'App\Models\OceanImport', 'OceanImport' => 'Ocean Import',
                        'App\Models\AirExport', 'AirExport' => 'Air Export',
                        'App\Models\AirImport', 'AirImport' => 'Air Import',
                        'App\Models\TruckShipment', 'TruckShipment' => 'Trucking',
                        default => 'General Freight',
                    };
                    return in_array($type, $shippingTypes);
                });
            }

            if ($salesPersonId) {
                $invoices = $invoices->filter(function ($inv) use ($salesPersonId) {
                    $emp = $inv->invoiceable?->salesPerson ?: ($inv->issuer ?: null);
                    $sp = $emp?->id ?? $inv->issued_by;
                    return (string)$sp === (string)$salesPersonId;
                });
            }

            $totalAr = 0;
            $totalAp = 0;
            $totalVolume = 0;
            $totalWeight = 0;
            $seenShipments = [];

            foreach ($invoices as $inv) {
                $rate = (float)($inv->exchange_rate ?: ($inv->currency?->exchange_rate ?: 1));
                if ($rate <= 0) $rate = 1;
                $amt = (float)($inv->total_amount_usd ?: ($inv->total_amount / $rate));

                $docType = strtoupper((string) ($inv->document_type ?? 'INV'));
                if ($inv->type === 'AR') {
                    $totalAr += ($docType === 'CN') ? -$amt : $amt;
                } else {
                    $totalAp += in_array($docType, ['CN', 'DN'], true) ? -$amt : $amt;
                }

                $s = $inv->invoiceable;
                if ($s) {
                    $sKey = get_class($s) . '_' . $s->id;
                    if (!isset($seenShipments[$sKey])) {
                        $seenShipments[$sKey] = true;
                        if ($volumeUnit === 'cft') {
                            $totalVolume += (float)($s->volume_cft ?? (($s->volume_cbm ?? 0) * 35.3147));
                        } elseif ($volumeUnit === 'teu') {
                            $totalVolume += (float)($s->teu ?? ($s->containers?->count() ?? 0));
                        } elseif ($volumeUnit === 'bl') {
                            $totalVolume += 1;
                        } else {
                            $v = (float)($s->volume_cbm ?? ($s->containers?->sum('cbm') ?? 0));
                            if ($v == 0 && ($s->gross_weight ?? 0) > 0) {
                                $v = round((float)$s->gross_weight / 166.67, 2);
                            }
                            $totalVolume += $v;
                        }
                        $totalWeight += (float)($s->gross_weight ?? ($s->weight_kg ?? ($s->containers?->sum('weight_kg') ?? 0)));
                    }
                }
            }

            $grossProfit = $totalAr - $totalAp;
            $shipmentCount = $invoices->count();
            $profitPerUnit = $totalVolume > 0 ? $grossProfit / $totalVolume : 0;

            $periodStart = Carbon::parse($dateFrom)->startOfDay();
            $periodEnd = Carbon::parse($dateTo)->endOfDay();
            $totalDays = max(1, $periodStart->diffInDays($periodEnd) + 1);
            $totalWeeks = max(1, $totalDays / 7);
            $totalMonths = max(1, $periodStart->copy()->startOfMonth()->diffInMonths($periodEnd->copy()->startOfMonth()) + 1);
            $totalYears = max(1, $totalDays / 365.25);

            $dailyAverage = $grossProfit / $totalDays;
            $weeklyAverage = $grossProfit / $totalWeeks;
            $monthlyAverage = $grossProfit / $totalMonths;
            $yearlyAverage = $grossProfit / $totalYears;

            $monthlyData = collect();
            $start = Carbon::parse($dateFrom)->startOfMonth();
            $end = Carbon::parse($dateTo)->startOfMonth();
            $current = $start->copy();

            while ($current->lte($end)) {
                $monthKey = $current->format('Y-m');
                $monthLabel = $current->format('M Y');

                $monthInvs = $invoices->filter(function ($inv) use ($monthKey) {
                    $raw = $inv->invoice_date ?? $inv->created_at;
                    return $raw && Carbon::parse($raw)->format('Y-m') === $monthKey;
                });

                $mAr = 0;
                $mAp = 0;
                $mVol = 0;
                $mSeen = [];

                foreach ($monthInvs as $inv) {
                    $rate = (float)($inv->exchange_rate ?: ($inv->currency?->exchange_rate ?: 1));
                    if ($rate <= 0) $rate = 1;
                    $amt = (float)($inv->total_amount_usd ?: ($inv->total_amount / $rate));

                    $docType = strtoupper((string) ($inv->document_type ?? 'INV'));
                    if ($inv->type === 'AR') {
                        $mAr += ($docType === 'CN') ? -$amt : $amt;
                    } else {
                        $mAp += in_array($docType, ['CN', 'DN'], true) ? -$amt : $amt;
                    }

                    $s = $inv->invoiceable;
                    if ($s) {
                        $sKey = get_class($s) . '_' . $s->id;
                        if (!isset($mSeen[$sKey])) {
                            $mSeen[$sKey] = true;
                            if ($volumeUnit === 'cft') {
                                $mVol += (float)($s->volume_cft ?? (($s->volume_cbm ?? 0) * 35.3147));
                            } elseif ($volumeUnit === 'teu') {
                                $mVol += (float)($s->teu ?? ($s->containers?->count() ?? 0));
                            } elseif ($volumeUnit === 'bl') {
                                $mVol += 1;
                            } else {
                                $v = (float)($s->volume_cbm ?? ($s->containers?->sum('cbm') ?? 0));
                                if ($v == 0 && ($s->gross_weight ?? 0) > 0) {
                                    $v = round((float)$s->gross_weight / 166.67, 2);
                                }
                                $mVol += $v;
                            }
                        }
                    }
                }

                $monthlyData->push([
                    'month' => $monthLabel,
                    'revenue' => round($mAr, 2),
                    'cost' => round($mAp, 2),
                    'profit' => round($mAr - $mAp, 2),
                    'volume' => round($mVol, 2),
                    'count' => $monthInvs->count(),
                ]);

                $current->addMonth();
            }

            $byShippingType = $invoices->groupBy(function ($inv) {
                return match($inv->invoiceable_type) {
                    'App\Models\OceanExport', 'OceanExport' => 'Ocean Export',
                    'App\Models\OceanImport', 'OceanImport' => 'Ocean Import',
                    'App\Models\AirExport', 'AirExport' => 'Air Export',
                    'App\Models\AirImport', 'AirImport' => 'Air Import',
                    'App\Models\TruckShipment', 'TruckShipment' => 'Trucking',
                    default => 'General Freight',
                };
            })->map(function ($invs, $type) {
                $ar = 0;
                $ap = 0;
                foreach ($invs as $inv) {
                    $rate = (float)($inv->exchange_rate ?: ($inv->currency?->exchange_rate ?: 1));
                    if ($rate <= 0) $rate = 1;
                    $amt = (float)($inv->total_amount_usd ?: ($inv->total_amount / $rate));
                    if ($inv->type === 'AR') $ar += $amt;
                    else $ap += $amt;
                }
                return [
                    'label' => $type,
                    'revenue' => round($ar, 2),
                    'cost' => round($ap, 2),
                    'profit' => round($ar - $ap, 2),
                    'count' => $invs->count(),
                ];
            })->values();

            $byOffice = $invoices->groupBy(function ($inv) {
                return $inv->office ? ($inv->office->code ?: $inv->office->name) : 'Main Office';
            })->map(function ($invs, $key) {
                $ar = 0;
                $ap = 0;
                foreach ($invs as $inv) {
                    $rate = (float)($inv->exchange_rate ?: ($inv->currency?->exchange_rate ?: 1));
                    if ($rate <= 0) $rate = 1;
                    $amt = (float)($inv->total_amount_usd ?: ($inv->total_amount / $rate));
                    if ($inv->type === 'AR') $ar += $amt;
                    else $ap += $amt;
                }
                return [
                    'label' => $key,
                    'revenue' => round($ar, 2),
                    'cost' => round($ap, 2),
                    'profit' => round($ar - $ap, 2),
                    'count' => $invs->count(),
                ];
            })->values();

            $byStatus = $invoices->groupBy(function ($inv) {
                return $inv->status ?: 'Draft';
            })->map(function ($invs, $status) {
                return [
                    'label' => $status,
                    'count' => $invs->count(),
                ];
            })->values();

            $topLanes = $invoices->filter(fn($inv) => $inv->invoiceable !== null)
                ->groupBy(function ($inv) {
                    $s = $inv->invoiceable;
                    $pol = $s->pol?->name ?? $s->portOfLoading?->name ?? $s->departureAirport?->name ?? $s->departure_airport?->name ?? 'POL';
                    $pod = $s->pod?->name ?? $s->portOfDischarge?->name ?? $s->destinationAirport?->name ?? $s->destination_airport?->name ?? 'POD';
                    return $pol . ' → ' . $pod;
                })->map(function ($invs, $lane) use ($volumeUnit) {
                    $ar = 0;
                    $ap = 0;
                    $vol = 0;
                    $seen = [];
                    foreach ($invs as $inv) {
                        $rate = (float)($inv->exchange_rate ?: ($inv->currency?->exchange_rate ?: 1));
                        if ($rate <= 0) $rate = 1;
                        $amt = (float)($inv->total_amount_usd ?: ($inv->total_amount / $rate));
                        if ($inv->type === 'AR') $ar += $amt;
                        else $ap += $amt;

                        $s = $inv->invoiceable;
                        if ($s && !isset($seen[$s->id])) {
                            $seen[$s->id] = true;
                            if ($volumeUnit === 'cft') {
                                $vol += (float)($s->volume_cft ?? (($s->volume_cbm ?? 0) * 35.3147));
                            } elseif ($volumeUnit === 'teu') {
                                $vol += (float)($s->teu ?? ($s->containers?->count() ?? 0));
                            } elseif ($volumeUnit === 'bl') {
                                $vol += 1;
                            } else {
                                $v = (float)($s->volume_cbm ?? ($s->containers?->sum('cbm') ?? 0));
                                if ($v == 0 && ($s->gross_weight ?? 0) > 0) {
                                    $v = round((float)$s->gross_weight / 166.67, 2);
                                }
                                $vol += $v;
                            }
                        }
                    }
                    return [
                        'label' => $lane,
                        'profit' => round($ar - $ap, 2),
                        'volume' => round($vol, 2),
                        'count' => $invs->count(),
                    ];
                })->values()->sortByDesc('profit')->take(10)->values();

            return response()->json([
                'summary' => [
                    'gross_profit' => round($grossProfit, 2),
                    'daily_average' => round($dailyAverage, 2),
                    'weekly_average' => round($weeklyAverage, 2),
                    'monthly_average' => round($monthlyAverage, 2),
                    'yearly_average' => round($yearlyAverage, 2),
                    'total_volume' => round($totalVolume, 2),
                    'profit_per_unit' => round($profitPerUnit, 2),
                    'shipment_count' => $shipmentCount,
                    'total_revenue' => round($totalAr, 2),
                    'total_cost' => round($totalAp, 2),
                    'total_weight_kg' => round($totalWeight, 2),
                ],
                'monthly' => $monthlyData,
                'by_shipping_type' => $byShippingType,
                'by_office' => $byOffice,
                'by_status' => $byStatus,
                'top_lanes' => $topLanes,
                'volume_unit' => strtoupper($volumeUnit),
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Base Quotation Query (Pipeline Mode Fallback)
        |--------------------------------------------------------------------------
        */

        $query = Quotation::where('company_id', $companyId)
            ->with([
                'items.currency',
                'customer',
                'office',
                'salesPerson',
                'pol',
                'pod'
            ])
            ->whereNull('deleted_at');

        $dateCol = match ($periodType) {
            'etd' => 'departure',
            'eta' => 'destination',
            'post_date' => 'quote_date',
            default => 'created_at',
        };

        if ($dateFrom && $dateTo) {
            $query->whereRaw(
                "COALESCE({$dateCol}, created_at) BETWEEN ? AND ?",
                [
                    $dateFrom . ' 00:00:00',
                    $dateTo . ' 23:59:59'
                ]
            );
        }

        if (!empty($shippingTypes)) {
            $query->whereIn('shipping_type', $shippingTypes);
        }

        if ($officeId) {
            $query->where('office_id', $officeId);
        }

        if ($salesPersonId) {
            $query->where('sales_person_id', $salesPersonId);
        }

        if ($statusFilter === 'open') {
            $query->whereIn('status', [
                'Draft',
                'Sent',
                'Pending'
            ]);
        } elseif ($statusFilter === 'blocked') {
            $query->whereIn('status', [
                'Lost',
                'Expired',
                'Cancelled',
                'Ghosted'
            ]);
        }

        $quotations = $query->get();

        $totalAr = 0;
        $totalAp = 0;
        $totalVolume = 0;
        $totalWeight = 0;

        $shipmentCount = $quotations->count();

        foreach ($quotations as $q) {
            foreach ($q->items as $item) {
                $rate = ($item->currency && $item->currency->exchange_rate > 0) ? (float) $item->currency->exchange_rate : 1;
                $amount = (float) ($item->total_amount ?? 0) / $rate;

                if ($item->type === 'AR') {
                    $totalAr += $amount;
                }

                if ($item->type === 'AP') {
                    $totalAp += $amount;
                }
            }

            if ($volumeUnit === 'cft') {
                $totalVolume += (float) ($q->volume_cft ?? 0);
            } elseif ($volumeUnit === 'bl') {
                $totalVolume += 1;
            } elseif ($volumeUnit === 'teu') {
                $totalVolume += (float) ($q->teu ?? 0);
            } else {
                $totalVolume += (float) ($q->volume_cbm ?? 0);
            }

            $totalWeight += (float) ($q->weight_kg ?? 0);
        }

        $grossProfit = $totalAr - $totalAp;

        $profitPerUnit = $totalVolume > 0
            ? $grossProfit / $totalVolume
            : 0;

        $periodStart = Carbon::parse($dateFrom)->startOfDay();
        $periodEnd = Carbon::parse($dateTo)->endOfDay();

        $totalDays = $periodStart->diffInDays($periodEnd) + 1;
        $totalWeeks = $totalDays / 7;
        $totalMonths = $periodStart
            ->copy()
            ->startOfMonth()
            ->diffInMonths(
                $periodEnd->copy()->startOfMonth()
            ) + 1;

        $totalYears = $totalDays / 365.25;

        $dailyAverage = $totalDays > 0
            ? $grossProfit / $totalDays
            : 0;

        $weeklyAverage = $totalWeeks > 0
            ? $grossProfit / $totalWeeks
            : 0;

        $monthlyAverage = $totalMonths > 0
            ? $grossProfit / $totalMonths
            : 0;

        $yearlyAverage = $totalYears > 0
            ? $grossProfit / $totalYears
            : 0;

        $monthlyData = collect();

        $start = Carbon::parse($dateFrom)->startOfMonth();
        $end = Carbon::parse($dateTo)->startOfMonth();

        $current = $start->copy();

        while ($current->lte($end)) {
            $monthLabel = $current->format('M Y');

            $monthQ = $quotations->filter(function ($q) use (
                $current,
                $dateCol
            ) {
                $rawVal = $q->$dateCol ?? $q->created_at;

                if (!$rawVal) {
                    return false;
                }

                return Carbon::parse($rawVal)->format('Y-m')
                    === $current->format('Y-m');
            });

            $monthAr = 0;
            $monthAp = 0;
            $monthVol = 0;

            foreach ($monthQ as $q) {
                foreach ($q->items as $item) {
                    $rate = ($item->currency && $item->currency->exchange_rate > 0) ? (float) $item->currency->exchange_rate : 1;
                    $amount = (float) ($item->total_amount ?? 0) / $rate;

                    if ($item->type === 'AR') {
                        $monthAr += $amount;
                    }

                    if ($item->type === 'AP') {
                        $monthAp += $amount;
                    }
                }

                if ($volumeUnit === 'cft') {
                    $monthVol += (float) (
                        $q->volume_cft ?? 0
                    );
                } elseif ($volumeUnit === 'bl') {
                    $monthVol += 1;
                } elseif ($volumeUnit === 'teu') {
                    $monthVol += (float) (
                        $q->teu ?? 0
                    );
                } else {
                    $monthVol += (float) (
                        $q->volume_cbm ?? 0
                    );
                }
            }

            $monthProfit = $monthAr - $monthAp;

            $monthlyData->push([
                'month' => $monthLabel,
                'revenue' => round(
                    $monthAr,
                    2
                ),
                'cost' => round(
                    $monthAp,
                    2
                ),
                'profit' => round(
                    $monthProfit,
                    2
                ),
                'volume' => round(
                    $monthVol,
                    2
                ),
                'count' => $monthQ->count(),
            ]);

            $current->addMonth();
        }

        $byShippingType = $quotations
            ->groupBy(function ($q) {
                return $q->shipping_type
                    ?: 'Unspecified';
            })
            ->map(function ($qs) {
                $ar = 0;
                $ap = 0;

                foreach ($qs as $q) {
                    foreach ($q->items as $item) {
                        $rate = ($item->currency && $item->currency->exchange_rate > 0) ? (float) $item->currency->exchange_rate : 1;
                        $amount = (float) ($item->total_amount ?? 0) / $rate;

                        if ($item->type === 'AR') {
                            $ar += $amount;
                        }

                        if ($item->type === 'AP') {
                            $ap += $amount;
                        }
                    }
                }

                return [
                    'label' => $qs->first()->shipping_type
                        ?: 'Unspecified',
                    'revenue' => round(
                        $ar,
                        2
                    ),
                    'cost' => round(
                        $ap,
                        2
                    ),
                    'profit' => round(
                        $ar - $ap,
                        2
                    ),
                    'count' => $qs->count(),
                ];
            })
            ->values();

        $byOffice = $quotations
            ->groupBy(function ($q) {
                return $q->office
                    ? $q->office->code
                    : 'N/A';
            })
            ->map(function ($qs, $key) {
                $ar = 0;
                $ap = 0;

                foreach ($qs as $q) {
                    foreach ($q->items as $item) {
                        $rate = ($item->currency && $item->currency->exchange_rate > 0) ? (float) $item->currency->exchange_rate : 1;
                        $amount = (float) ($item->total_amount ?? 0) / $rate;

                        if ($item->type === 'AR') {
                            $ar += $amount;
                        }

                        if ($item->type === 'AP') {
                            $ap += $amount;
                        }
                    }
                }

                return [
                    'label' => $key,
                    'profit' => round(
                        $ar - $ap,
                        2
                    ),
                    'count' => $qs->count(),
                ];
            })
            ->values();

        $byStatus = $quotations
            ->groupBy('status')
            ->map(function ($qs, $status) {
                return [
                    'label' => $status ?: 'Unknown',
                    'count' => $qs->count(),
                ];
            })
            ->values();

        $topLanes = $quotations
            ->groupBy(function ($q) {
                $pol = $q->pol
                    ? $q->pol->name
                    : 'N/A';

                $pod = $q->pod
                    ? $q->pod->name
                    : 'N/A';

                return $pol . ' → ' . $pod;
            })
            ->map(function ($qs) {
                $ar = 0;
                $ap = 0;
                $vol = 0;

                foreach ($qs as $q) {
                    foreach ($q->items as $item) {
                        $rate = ($item->currency && $item->currency->exchange_rate > 0) ? (float) $item->currency->exchange_rate : 1;
                        $amount = (float) ($item->total_amount ?? 0) / $rate;

                        if ($item->type === 'AR') {
                            $ar += $amount;
                        }

                        if ($item->type === 'AP') {
                            $ap += $amount;
                        }
                    }

                    $vol += (float) (
                        $q->volume_cbm ?? 0
                    );
                }

                $pol = $qs->first()->pol
                    ? $qs->first()->pol->name
                    : 'N/A';

                $pod = $qs->first()->pod
                    ? $qs->first()->pod->name
                    : 'N/A';

                return [
                    'label' => $pol . ' → ' . $pod,
                    'profit' => round(
                        $ar - $ap,
                        2
                    ),
                    'volume' => round(
                        $vol,
                        2
                    ),
                    'count' => $qs->count(),
                ];
            })
            ->values()
            ->sortByDesc('profit')
            ->take(10)
            ->values();

        return response()->json([
            'summary' => [
                'gross_profit' => round(
                    $grossProfit,
                    2
                ),
                'daily_average' => round(
                    $dailyAverage,
                    2
                ),
                'weekly_average' => round(
                    $weeklyAverage,
                    2
                ),
                'monthly_average' => round(
                    $monthlyAverage,
                    2
                ),
                'yearly_average' => round(
                    $yearlyAverage,
                    2
                ),
                'total_volume' => round(
                    $totalVolume,
                    2
                ),
                'profit_per_unit' => round(
                    $profitPerUnit,
                    2
                ),
                'shipment_count' => $shipmentCount,
                'total_revenue' => round(
                    $totalAr,
                    2
                ),
                'total_cost' => round(
                    $totalAp,
                    2
                ),
                'total_weight_kg' => round(
                    $totalWeight,
                    2
                ),
            ],
            'monthly' => $monthlyData,
            'by_shipping_type' => $byShippingType,
            'by_office' => $byOffice,
            'by_status' => $byStatus,
            'top_lanes' => $topLanes,
            'volume_unit' => $volumeUnit === 'cft'
                ? 'CFT'
                : 'CBM',
        ]);
    }

   
    public function volumeProfit(Request $request)
    {
        $offices = Office::forCurrentTenant()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']);
        $salesPersons = User::when(auth()->user()?->company_id, fn($q, $c) => $q->where('company_id', $c))->orderBy('name')->get(['id', 'name']);
        $shippingTypes = ['Ocean Export', 'Ocean Import', 'Air Export', 'Air Import', 'Trucking', 'Misc', 'Warehouse'];

        return view('report.volume-profit', compact('offices', 'salesPersons', 'shippingTypes'));
    }

    public function volumeProfitData(Request $request)
    {
        $companyId = $this->getCompanyId(true);
        $source = $request->input('source', 'realized');
        $dateFrom = $request->input('date_from', Carbon::now()->startOfYear()->subYear()->format('Y-m-d'));
        $dateTo = $request->input('date_to', Carbon::now()->endOfMonth()->format('Y-m-d'));
        $shippingTypes = $request->input('shipping_types', []);
        $officeId = $request->input('office_id');
        $salesPersonId = $request->input('sales_person_id');
        $periodType = $request->input('period_type', 'post_date');
        $profitFilter = $request->input('profit_filter', 'all');
        $search = $request->input('search', '');
        $sortBy = $request->input('sort_by', 'revenue');
        $sortDir = $request->input('sort_dir', 'desc');
        $page = (int) $request->input('page', 1);
        $perPage = (int) $request->input('per_page', 25);

        if ($source === 'realized') {
            $invoiceQuery = \App\Models\Invoice::where('company_id', $companyId)
                ->whereNotIn('status', ['Cancelled', 'Rejected']);

            if ($dateFrom && $dateTo) {
                $invoiceQuery->whereBetween('invoice_date', [$dateFrom, $dateTo]);
            }
            if ($officeId) {
                $invoiceQuery->where('office_id', $officeId);
            }

            $invoices = $invoiceQuery->with([
                'currency',
                'billTo',
                'office',
                'issuer',
                'invoiceable' => function (\Illuminate\Database\Eloquent\Relations\MorphTo $morphTo) {
                    $morphTo->morphWith([
                        \App\Models\OceanExport::class => ['containers', 'salesPerson'],
                        \App\Models\OceanImport::class => ['containers', 'salesPerson'],
                        \App\Models\AirExport::class => ['salesPerson'],
                        \App\Models\AirImport::class => ['containers', 'salesPerson'],
                        \App\Models\TruckShipment::class => ['containers', 'salesPerson'],
                    ]);
                },
            ])->get();

            if ($salesPersonId) {
                $invoices = $invoices->filter(function ($inv) use ($salesPersonId) {
                    $emp = $inv->invoiceable?->salesPerson ?: ($inv->issuer ?: null);
                    $sp = $emp?->id ?? $inv->issued_by;
                    return (string)$sp === (string)$salesPersonId;
                });
            }

            $shipmentsWithAr = [];
            foreach ($invoices as $inv) {
                if ($inv->type === 'AR' && $inv->invoiceable) {
                    $shipmentsWithAr[get_class($inv->invoiceable) . '_' . $inv->invoiceable_id] = true;
                }
            }

            $grouped = $invoices->groupBy(function ($inv) {
                $type = match($inv->invoiceable_type) {
                    'App\Models\OceanExport', 'OceanExport' => 'Ocean Export',
                    'App\Models\OceanImport', 'OceanImport' => 'Ocean Import',
                    'App\Models\AirExport', 'AirExport' => 'Air Export',
                    'App\Models\AirImport', 'AirImport' => 'Air Import',
                    'App\Models\TruckShipment', 'TruckShipment' => 'Trucking',
                    default => 'General Freight',
                };
                $partner = $inv->billTo?->name ?: ($inv->payable_to ?: 'Counterparty');
                return $type . '||' . $partner;
            })->map(function ($invs, $key) use ($shippingTypes, $shipmentsWithAr) {
                $parts = explode('||', $key);
                $type = $parts[0];
                $partner = $parts[1];

                if (!empty($shippingTypes) && !in_array($type, $shippingTypes)) {
                    return null;
                }

                $ar = 0;
                $ap = 0;
                $vol = 0;
                $weight = 0;
                $seenShipments = [];

                foreach ($invs as $inv) {
                    $rate = (float)($inv->exchange_rate ?: ($inv->currency?->exchange_rate ?: 1));
                    if ($rate <= 0) $rate = 1;
                    $amt = (float)($inv->total_amount_usd ?: ($inv->total_amount / $rate));
                    $docType = strtoupper((string) ($inv->document_type ?? 'INV'));

                    if ($inv->type === 'AR') {
                        $ar += ($docType === 'CN') ? -$amt : $amt;
                    } elseif ($inv->type === 'AP') {
                        $ap += in_array($docType, ['CN', 'DN'], true) ? -$amt : $amt;
                    }

                    $s = $inv->invoiceable;
                    if ($s) {
                        $sKey = get_class($s) . '_' . $s->id;
                        if (!isset($seenShipments[$sKey])) {
                            if ($inv->type === 'AR' || !isset($shipmentsWithAr[$sKey])) {
                                $seenShipments[$sKey] = true;
                                $v = (float)($s->volume_cbm ?? ($s->containers?->sum('cbm') ?? 0));
                                if ($v == 0 && ($s->gross_weight ?? 0) > 0) {
                                    $v = round((float)$s->gross_weight / 166.67, 2);
                                }
                                $vol += $v;
                                $weight += (float)($s->gross_weight ?? ($s->weight_kg ?? ($s->containers?->sum('weight_kg') ?? 0)));
                            }
                        }
                    }
                }

                return [
                    'shipping_type' => $type,
                    'partner' => $partner,
                    'revenue' => round($ar, 2),
                    'cost' => round($ap, 2),
                    'profit' => round($ar - $ap, 2),
                    'volume_cbm' => round($vol, 2),
                    'weight_kg' => round($weight, 2),
                    'count' => $invs->count(),
                ];
            })->filter()->values();
        } else {
            // Pipeline mode: quotations strictly tenant scoped
            $query = Quotation::where('company_id', $companyId)
                ->with(['items.currency', 'customer', 'office', 'salesPerson', 'pol', 'pod'])
                ->whereNull('deleted_at');

            $dateCol = match($periodType) {
                'etd' => 'departure',
                'eta' => 'destination',
                'post_date' => 'quote_date',
                default => 'created_at',
            };

            if ($dateFrom && $dateTo) {
                $query->whereRaw("COALESCE({$dateCol}, created_at) BETWEEN ? AND ?", [
                    $dateFrom . ' 00:00:00',
                    $dateTo . ' 23:59:59'
                ]);
            }

            if (!empty($shippingTypes)) {
                $query->whereIn('shipping_type', $shippingTypes);
            }
            if ($officeId) {
                $query->where('office_id', $officeId);
            }
            if ($salesPersonId) {
                $query->where('sales_person_id', $salesPersonId);
            }

            $quotations = $query->get();

            $grouped = $quotations->groupBy(function ($q) {
                $type = $q->shipping_type ?: 'Unspecified';
                $partner = $q->customer ? $q->customer->name : 'N/A';
                return $type . '||' . $partner;
            })->map(function ($qs, $key) {
                $parts = explode('||', $key);
                $ar = 0;
                $ap = 0;
                $vol = 0;
                $weight = 0;
                foreach ($qs as $q) {
                    foreach ($q->items as $item) {
                        $rate = ($item->currency && $item->currency->exchange_rate > 0) ? (float) $item->currency->exchange_rate : 1;
                        $amount = (float) ($item->total_amount ?? 0) / $rate;
                        if ($item->type === 'AR') $ar += $amount;
                        elseif ($item->type === 'AP') $ap += $amount;
                    }
                    $v = (float) ($q->volume_cbm ?? 0);
                    if ($v == 0 && ($q->weight_kg ?? 0) > 0) {
                        $v = round((float)$q->weight_kg / 166.67, 2);
                    }
                    $vol += $v;
                    $weight += (float) ($q->weight_kg ?? 0);
                }
                $profit = $ar - $ap;
                return [
                    'shipping_type' => $parts[0],
                    'partner' => $parts[1],
                    'revenue' => round($ar, 2),
                    'cost' => round($ap, 2),
                    'profit' => round($profit, 2),
                    'volume_cbm' => round($vol, 2),
                    'weight_kg' => round($weight, 2),
                    'count' => $qs->count(),
                ];
            })->values();
        }

        if ($profitFilter === 'profit') {
            $grouped = $grouped->filter(fn($r) => $r['profit'] > 0);
        } elseif ($profitFilter === 'loss') {
            $grouped = $grouped->filter(fn($r) => $r['profit'] < 0);
        } elseif ($profitFilter === 'breakeven') {
            $grouped = $grouped->filter(fn($r) => $r['profit'] == 0);
        }

        if ($search) {
            $s = strtolower($search);
            $grouped = $grouped->filter(fn($r) =>
                str_contains(strtolower($r['shipping_type']), $s) ||
                str_contains(strtolower($r['partner']), $s)
            );
        }

        $totalAr = round($grouped->sum('revenue'), 2);
        $totalAp = round($grouped->sum('cost'), 2);
        $totalVol = round($grouped->sum('volume_cbm'), 2);
        $totalWeight = round($grouped->sum('weight_kg'), 2);

        $desc = ($sortDir === 'desc');
        $sorted = match($sortBy) {
            'shipping_type' => $grouped->sortBy('shipping_type', SORT_REGULAR, $desc),
            'partner' => $grouped->sortBy('partner', SORT_REGULAR, $desc),
            'cost' => $grouped->sortBy('cost', SORT_REGULAR, $desc),
            'profit' => $grouped->sortBy('profit', SORT_REGULAR, $desc),
            'volume' => $grouped->sortBy('volume_cbm', SORT_REGULAR, $desc),
            'count' => $grouped->sortBy('count', SORT_REGULAR, $desc),
            default => $grouped->sortBy('revenue', SORT_REGULAR, $desc),
        };

        $total = $sorted->count();
        $paginated = $sorted->slice(($page - 1) * $perPage, $perPage)->values();

        return response()->json([
            'summary' => [
                'total_revenue' => round($totalAr, 2),
                'total_cost' => round($totalAp, 2),
                'gross_profit' => round($totalAr - $totalAp, 2),
                'margin' => $totalAr > 0 ? round((($totalAr - $totalAp) / $totalAr) * 100, 1) : 0,
                'total_volume' => round($totalVol, 2),
                'total_weight_kg' => round($totalWeight, 2),
                'shipment_count' => $grouped->sum('count'),
                'row_count' => $total,
            ],
            'rows' => $paginated,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => (int) ceil($total / $perPage),
            ],
        ]);
    }

    public function advancedReport(Request $request)
    {
        $offices = Office::forCurrentTenant()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']);
        $currencies = \App\Models\Currency::orderBy('code')->get(['id', 'code', 'name']);
        $shippingTypes = ['Ocean Export', 'Ocean Import', 'Air Export', 'Air Import', 'Trucking', 'Warehouse'];

        return view('report.advanced', compact('offices', 'currencies', 'shippingTypes'));
    }

    /**
     * Map a polymorphic invoiceable_type to a human-readable shipping type label.
     */
    private function resolveInvoiceShippingType(?string $invoiceableType): string
    {
        return match ($invoiceableType) {
            'App\Models\OceanExport', 'OceanExport' => 'Ocean Export',
            'App\Models\OceanImport', 'OceanImport' => 'Ocean Import',
            'App\Models\AirExport', 'AirExport' => 'Air Export',
            'App\Models\AirImport', 'AirImport' => 'Air Import',
            'App\Models\TruckShipment', 'TruckShipment' => 'Trucking',
            default => 'General Freight',
        };
    }

    /**
     * Extract normalized USD AR/AP financials and CBM volume from an Invoice.
     */
    private function extractInvoiceFinancials($inv): array
    {
        $rate = (float) ($inv->exchange_rate ?: ($inv->currency?->exchange_rate ?: 1));
        if ($rate <= 0) {
            $rate = 1;
        }
        $amt = (float) ($inv->total_amount_usd ?: ($inv->total_amount / $rate));
        $docType = strtoupper((string) ($inv->document_type ?? 'INV'));
        $ar = $inv->type === 'AR' ? (($docType === 'CN') ? -$amt : $amt) : 0.0;
        $ap = $inv->type === 'AP' ? (in_array($docType, ['CN', 'DN'], true) ? -$amt : $amt) : 0.0;

        $vol = 0.0;
        $s = $inv->invoiceable;
        if ($s) {
            $vol = (float) ($s->volume_cbm ?? ($s->containers?->sum('cbm') ?? 0));
            if ($vol == 0 && ($s->gross_weight ?? 0) > 0) {
                $vol = round((float) $s->gross_weight / 166.67, 2);
            }
        }

        return ['ar' => $ar, 'ap' => $ap, 'vol' => $vol];
    }

    public function advancedReportData(Request $request)
    {
        $source = $request->input('source', 'realized');
        $dateFrom = $request->input('date_from', Carbon::now()->startOfYear()->subYear()->format('Y-m-d'));
        $dateTo = $request->input('date_to', Carbon::now()->endOfMonth()->format('Y-m-d'));
        $shippingTypes = (array) $request->input('shipping_types', []);
        $officeId = $request->input('office_id');
        $currencyId = $request->input('currency_id');
        $includeInternal = $request->input('include_internal', false);

        $companyId = $this->getCompanyId(true);

        if ($source === 'realized') {
            $invoiceQuery = \App\Models\Invoice::where('company_id', $companyId)
                ->whereNotIn('status', ['Cancelled', 'Rejected']);

            if ($dateFrom && $dateTo) {
                $invoiceQuery->whereBetween('invoice_date', [$dateFrom, $dateTo]);
            }
            if ($officeId) {
                $invoiceQuery->where('office_id', $officeId);
            }

            $invoices = $invoiceQuery->with([
                'currency',
                'billTo',
                'office',
                'issuer',
                'invoiceable' => function (\Illuminate\Database\Eloquent\Relations\MorphTo $morphTo) {
                    $morphTo->morphWith([
                        \App\Models\OceanExport::class => ['containers', 'salesPerson'],
                        \App\Models\OceanImport::class => ['containers', 'salesPerson'],
                        \App\Models\AirExport::class => ['salesPerson'],
                        \App\Models\AirImport::class => ['containers', 'salesPerson'],
                        \App\Models\TruckShipment::class => ['containers', 'salesPerson'],
                    ]);
                },
            ])->get();

            if (!empty($shippingTypes)) {
                $invoices = $invoices->filter(
                    fn($inv) => in_array($this->resolveInvoiceShippingType($inv->invoiceable_type), $shippingTypes)
                );
            }

            $totalAr = 0.0;
            $totalAp = 0.0;
            $totalVolume = 0.0;
            $seenShipments = [];

            foreach ($invoices as $inv) {
                $fin = $this->extractInvoiceFinancials($inv);
                $totalAr += $fin['ar'];
                $totalAp += $fin['ap'];

                $s = $inv->invoiceable;
                if ($s) {
                    $sKey = get_class($s) . '_' . $s->id;
                    if (!isset($seenShipments[$sKey])) {
                        $seenShipments[$sKey] = true;
                        $totalVolume += $fin['vol'];
                    }
                }
            }

            $totalCount = $invoices->count();
            $grossProfit = $totalAr - $totalAp;
            $margin = $totalAr > 0 ? round(($grossProfit / $totalAr) * 100, 1) : 0;

            $aggregateGroup = function ($invs) {
                $ar = 0.0;
                $ap = 0.0;
                $vol = 0.0;
                $seen = [];
                foreach ($invs as $inv) {
                    $fin = $this->extractInvoiceFinancials($inv);
                    $ar += $fin['ar'];
                    $ap += $fin['ap'];
                    $s = $inv->invoiceable;
                    if ($s) {
                        $sKey = get_class($s) . '_' . $s->id;
                        if (!isset($seen[$sKey])) {
                            $seen[$sKey] = true;
                            $vol += $fin['vol'];
                        }
                    }
                }
                $profit = $ar - $ap;
                $m = $ar > 0 ? round(($profit / $ar) * 100, 1) : 0;
                return ['ar' => $ar, 'ap' => $ap, 'profit' => $profit, 'margin' => $m, 'vol' => $vol];
            };

            $byShippingType = $invoices->groupBy(fn($inv) => $this->resolveInvoiceShippingType($inv->invoiceable_type))
                ->map(function ($invs, $type) use ($aggregateGroup) {
                    $agg = $aggregateGroup($invs);
                    return [
                        'shipping_type' => $type,
                        'revenue' => round($agg['ar'], 2),
                        'cost' => round($agg['ap'], 2),
                        'profit' => round($agg['profit'], 2),
                        'margin' => $agg['margin'],
                        'volume' => round($agg['vol'], 2),
                        'count' => $invs->count(),
                    ];
                })->values();

            $byOffice = $invoices->groupBy(fn($inv) => $inv->office ? ($inv->office->code ?: $inv->office->name) : 'Main Office')
                ->map(function ($invs, $key) use ($aggregateGroup) {
                    $agg = $aggregateGroup($invs);
                    return [
                        'office' => $key,
                        'revenue' => round($agg['ar'], 2),
                        'cost' => round($agg['ap'], 2),
                        'profit' => round($agg['profit'], 2),
                        'volume' => round($agg['vol'], 2),
                        'count' => $invs->count(),
                    ];
                })->values();

            $byPartner = $invoices->groupBy(fn($inv) => $inv->billTo?->name ?: ($inv->payable_to ?: 'Counterparty'))
                ->map(function ($invs, $key) use ($aggregateGroup) {
                    $agg = $aggregateGroup($invs);
                    return [
                        'partner' => $key,
                        'revenue' => round($agg['ar'], 2),
                        'cost' => round($agg['ap'], 2),
                        'profit' => round($agg['profit'], 2),
                        'margin' => $agg['margin'],
                        'volume' => round($agg['vol'], 2),
                        'count' => $invs->count(),
                    ];
                })->values()->sortByDesc('revenue')->values();

            $bySalesPerson = $invoices->groupBy(
                fn($inv) => $inv->invoiceable?->salesPerson?->name ?? $inv->issuer?->name ?? 'Unassigned'
            )->map(function ($invs, $key) use ($aggregateGroup) {
                $agg = $aggregateGroup($invs);
                return [
                    'sales' => $key,
                    'revenue' => round($agg['ar'], 2),
                    'cost' => round($agg['ap'], 2),
                    'profit' => round($agg['profit'], 2),
                    'count' => $invs->count(),
                ];
            })->values()->sortByDesc('revenue')->values();
        } else {
            $quotations = Quotation::where('company_id', $companyId)
                ->with(['items.currency', 'customer', 'office', 'salesPerson', 'pol', 'pod', 'carrier'])
                ->whereNull('deleted_at');

            if ($dateFrom && $dateTo) {
                $quotations->whereRaw("COALESCE(quote_date, created_at) BETWEEN ? AND ?", [
                    $dateFrom . ' 00:00:00',
                    $dateTo . ' 23:59:59'
                ]);
            }

            $quotations = $quotations->get();

            if (!empty($shippingTypes)) {
                $quotations = $quotations->filter(fn($q) => in_array($q->shipping_type, $shippingTypes));
            }
            if ($officeId) {
                $quotations = $quotations->filter(fn($q) => $q->office_id == $officeId);
            }

            $totalAr = 0;
            $totalAp = 0;
            $totalVolume = 0;
            $totalCount = $quotations->count();

            foreach ($quotations as $q) {
                foreach ($q->items as $item) {
                    $rate = ($item->currency && $item->currency->exchange_rate > 0) ? (float) $item->currency->exchange_rate : 1;
                    $amount = (float) ($item->total_amount ?? 0) / $rate;
                    if ($item->type === 'AR') $totalAr += $amount;
                    elseif ($item->type === 'AP') $totalAp += $amount;
                }
                $totalVolume += (float) ($q->volume_cbm ?? 0);
            }

            $grossProfit = $totalAr - $totalAp;
            $margin = $totalAr > 0 ? round(($grossProfit / $totalAr) * 100, 1) : 0;

            $byShippingType = $quotations->groupBy(fn($q) => $q->shipping_type ?: 'Unspecified')
                ->map(function ($qs) {
                    $ar = 0; $ap = 0; $vol = 0;
                    foreach ($qs as $q) {
                        foreach ($q->items as $item) {
                            $rate = ($item->currency && $item->currency->exchange_rate > 0) ? (float) $item->currency->exchange_rate : 1;
                            $amount = (float) ($item->total_amount ?? 0) / $rate;
                            if ($item->type === 'AR') $ar += $amount;
                            elseif ($item->type === 'AP') $ap += $amount;
                        }
                        $vol += (float) ($q->volume_cbm ?? 0);
                    }
                    $profit = $ar - $ap;
                    $m = $ar > 0 ? round(($profit / $ar) * 100, 1) : 0;
                    return [
                        'shipping_type' => $qs->first()->shipping_type ?: 'Unspecified',
                        'revenue' => round($ar, 2),
                        'cost' => round($ap, 2),
                        'profit' => round($profit, 2),
                        'margin' => $m,
                        'volume' => round($vol, 2),
                        'count' => $qs->count(),
                    ];
                })->values();

            $byOffice = $quotations->groupBy(fn($q) => $q->office ? $q->office->code : 'N/A')
                ->map(function ($qs, $key) {
                    $ar = 0; $ap = 0; $vol = 0;
                    foreach ($qs as $q) {
                        foreach ($q->items as $item) {
                            $rate = ($item->currency && $item->currency->exchange_rate > 0) ? (float) $item->currency->exchange_rate : 1;
                            $amount = (float) ($item->total_amount ?? 0) / $rate;
                            if ($item->type === 'AR') $ar += $amount;
                            elseif ($item->type === 'AP') $ap += $amount;
                        }
                        $vol += (float) ($q->volume_cbm ?? 0);
                    }
                    return [
                        'office' => $key,
                        'revenue' => round($ar, 2),
                        'cost' => round($ap, 2),
                        'profit' => round($ar - $ap, 2),
                        'volume' => round($vol, 2),
                        'count' => $qs->count(),
                    ];
                })->values();

            $byPartner = $quotations->groupBy(fn($q) => $q->customer ? $q->customer->name : 'N/A')
                ->map(function ($qs, $key) {
                    $ar = 0; $ap = 0; $vol = 0;
                    foreach ($qs as $q) {
                        foreach ($q->items as $item) {
                            $rate = ($item->currency && $item->currency->exchange_rate > 0) ? (float) $item->currency->exchange_rate : 1;
                            $amount = (float) ($item->total_amount ?? 0) / $rate;
                            if ($item->type === 'AR') $ar += $amount;
                            elseif ($item->type === 'AP') $ap += $amount;
                        }
                        $vol += (float) ($q->volume_cbm ?? 0);
                    }
                    $profit = $ar - $ap;
                    $m = $ar > 0 ? round(($profit / $ar) * 100, 1) : 0;
                    return [
                        'partner' => $key,
                        'revenue' => round($ar, 2),
                        'cost' => round($ap, 2),
                        'profit' => round($profit, 2),
                        'margin' => $m,
                        'volume' => round($vol, 2),
                        'count' => $qs->count(),
                    ];
                })->values()->sortByDesc('revenue')->values();

            $bySalesPerson = $quotations->groupBy(fn($q) => $q->salesPerson ? $q->salesPerson->name : 'N/A')
                ->map(function ($qs, $key) {
                    $ar = 0; $ap = 0;
                    foreach ($qs as $q) {
                        foreach ($q->items as $item) {
                            $rate = ($item->currency && $item->currency->exchange_rate > 0) ? (float) $item->currency->exchange_rate : 1;
                            $amount = (float) ($item->total_amount ?? 0) / $rate;
                            if ($item->type === 'AR') $ar += $amount;
                            elseif ($item->type === 'AP') $ap += $amount;
                        }
                    }
                    return [
                        'sales' => $key,
                        'revenue' => round($ar, 2),
                        'cost' => round($ap, 2),
                        'profit' => round($ar - $ap, 2),
                        'count' => $qs->count(),
                    ];
                })->values()->sortByDesc('revenue')->values();
        }

        $periodStart = Carbon::parse($dateFrom)->startOfDay();
        $periodEnd = Carbon::parse($dateTo)->endOfDay();

        $totalDays = max(1, $periodStart->diffInDays($periodEnd) + 1);
        $totalWeeks = max(1, $totalDays / 7);
        $totalMonths = max(1, $periodStart->copy()->startOfMonth()->diffInMonths($periodEnd->copy()->startOfMonth()) + 1);
        $totalYears = max(1, $totalDays / 365.25);

        $dailyAverage = $grossProfit / $totalDays;
        $weeklyAverage = $grossProfit / $totalWeeks;
        $monthlyAverage = $grossProfit / $totalMonths;
        $yearlyAverage = $grossProfit / $totalYears;

        return response()->json([
            'summary' => [
                'total_revenue' => round($totalAr, 2),
                'total_cost' => round($totalAp, 2),
                'gross_profit' => round($grossProfit, 2),
                'margin' => $margin,
                'total_volume' => round($totalVolume, 2),
                'total_count' => $totalCount,
                'daily_average' => round($dailyAverage, 2),
                'weekly_average' => round($weeklyAverage, 2),
                'monthly_average' => round($monthlyAverage, 2),
                'yearly_average' => round($yearlyAverage, 2),
            ],
            'by_shipping_type' => $byShippingType,
            'by_office' => $byOffice,
            'by_partner' => $byPartner,
            'by_sales_person' => $bySalesPerson,
        ]);
    }

    public function employeePerformance(Request $request)
    {
        $offices = Office::forCurrentTenant()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']);
        $salesPersons = User::when(auth()->user()?->company_id, fn($q, $c) => $q->where('company_id', $c))->orderBy('name')->get(['id', 'name']);
        $shippingTypes = ['Ocean Export', 'Ocean Import', 'Air Export', 'Air Import', 'Trucking', 'Misc', 'General Freight', 'Warehouse'];

        return view('report.employee-performance', compact('offices', 'salesPersons', 'shippingTypes'));
    }

    public function employeePerformanceData(Request $request)
    {
        $source = $request->input('source', 'realized');
        $dateFrom = $request->input('date_from', Carbon::now()->subYears(2)->startOfYear()->format('Y-m-d'));
        $dateTo = $request->input('date_to', Carbon::now()->endOfMonth()->format('Y-m-d'));
        $shippingTypes = (array) $request->input('shipping_types', []);
        $shippingTypes = array_values(array_filter($shippingTypes));
        $officeId = $request->input('office_id');
        $salesPersonId = $request->input('sales_person_id');
        $periodType = $request->input('period_type', 'post_date');
        $search = $request->input('search', '');
        $sortBy = $request->input('sort_by', 'profit');
        $sortDir = $request->input('sort_dir', 'desc');

        $companyId = $this->getCompanyId(true);

        if ($source === 'realized') {
            $dateCol = match($periodType) {
                'due_date' => 'due_date',
                default => 'invoice_date',
            };

            $query = Invoice::where('company_id', $companyId)
                ->whereNotIn('status', ['Cancelled', 'Rejected'])
                ->with([
                    'currency', 'billTo', 'office', 'issuer',
                    'invoiceable' => function ($morphTo) {
                        $morphTo->morphWith([
                            \App\Models\OceanExport::class => ['containers', 'salesPerson'],
                            \App\Models\OceanImport::class => ['containers', 'salesPerson'],
                            \App\Models\AirExport::class => ['salesPerson'],
                            \App\Models\AirImport::class => ['salesPerson'],
                            \App\Models\TruckShipment::class => ['salesPerson'],
                        ]);
                    }
                ]);

            if ($dateFrom && $dateTo) {
                $query->whereBetween($dateCol, [$dateFrom, $dateTo]);
            }
            if ($officeId) {
                $query->where('office_id', $officeId);
            }

            $invoices = $query->get();

            // Track shipments with AR for volume deduplication
            $shipmentsWithAr = [];
            foreach ($invoices as $inv) {
                if ($inv->type === 'AR' && $inv->invoiceable) {
                    $sKey = get_class($inv->invoiceable) . '_' . $inv->invoiceable->id;
                    $shipmentsWithAr[$sKey] = true;
                }
            }

            // Group invoices by employee
            $grouped = $invoices->groupBy(function ($inv) {
                $emp = $inv->invoiceable?->salesPerson ?: ($inv->issuer ?: null);
                if ($emp) {
                    return $emp->id . '||' . $emp->name . '||' . ($emp->email ?: '');
                }
                return '0||Unassigned||unassigned@freightx.com';
            })->map(function ($invs, $key) use ($shippingTypes, $salesPersonId, $shipmentsWithAr) {
                $parts = explode('||', $key);
                $empId = (int) $parts[0];
                $empName = $parts[1];
                $empEmail = $parts[2] ?? '';

                if ($salesPersonId && $empId != $salesPersonId) {
                    return null;
                }

                $ar = 0;
                $ap = 0;
                $vol = 0;
                $statuses = [];
                $shippingBreakdown = [];
                $seenShipments = [];
                $matchingInvsCount = 0;
                $matchingArCount = 0;

                foreach ($invs as $inv) {
                    $s = $inv->invoiceable;
                    $st = 'General Freight';
                    if ($s) {
                        $base = class_basename($s);
                        $st = match($base) {
                            'OceanExport' => 'Ocean Export',
                            'OceanImport' => 'Ocean Import',
                            'AirExport' => 'Air Export',
                            'AirImport' => 'Air Import',
                            'TruckShipment' => 'Trucking',
                            default => 'General Freight',
                        };
                    }

                    if (!empty($shippingTypes) && !in_array($st, $shippingTypes)) {
                        continue;
                    }

                    $matchingInvsCount++;
                    $rate = (float)($inv->exchange_rate ?: ($inv->currency?->exchange_rate ?: 1));
                    if ($rate <= 0) $rate = 1;
                    $amt = (float)($inv->total_amount_usd ?: ($inv->total_amount / $rate));

                    if ($inv->type === 'AR') {
                        $ar += $amt;
                        $matchingArCount++;
                    } elseif ($inv->type === 'AP') {
                        $ap += $amt;
                    }

                    if ($s) {
                        $sKey = get_class($s) . '_' . $s->id;
                        if (!isset($seenShipments[$sKey])) {
                            if ($inv->type === 'AR' || !isset($shipmentsWithAr[$sKey])) {
                                $seenShipments[$sKey] = true;
                                $v = (float)($s->volume_cbm ?? ($s->containers?->sum('cbm') ?? 0));
                                if ($v == 0 && ($s->gross_weight ?? 0) > 0) {
                                    $v = round((float)$s->gross_weight / 166.67, 2);
                                }
                                $vol += $v;
                            }
                        }
                    }

                    $status = $inv->status ?: 'POSTED';
                    $statuses[$status] = ($statuses[$status] ?? 0) + 1;

                    if (!isset($shippingBreakdown[$st])) {
                        $shippingBreakdown[$st] = ['count' => 0, 'revenue' => 0, 'cost' => 0, 'profit' => 0];
                    }
                    $shippingBreakdown[$st]['count']++;
                    if ($inv->type === 'AR') {
                        $shippingBreakdown[$st]['revenue'] += $amt;
                        $shippingBreakdown[$st]['profit'] += $amt;
                    } else {
                        $shippingBreakdown[$st]['cost'] += $amt;
                        $shippingBreakdown[$st]['profit'] -= $amt;
                    }
                }

                if ($matchingInvsCount === 0) {
                    return null;
                }

                $profit = $ar - $ap;
                $margin = $ar != 0 ? round(($profit / abs($ar)) * 100, 1) : 0;
                $avgDealSize = $matchingArCount > 0 ? round($ar / $matchingArCount, 2) : ($matchingInvsCount > 0 ? round($ar / $matchingInvsCount, 2) : 0);

                return [
                    'employee_id' => $empId,
                    'employee_name' => $empName,
                    'email' => $empEmail,
                    'total_quotes' => $matchingInvsCount,
                    'revenue' => round($ar, 2),
                    'cost' => round($ap, 2),
                    'profit' => round($profit, 2),
                    'margin' => $margin,
                    'volume_cbm' => round($vol, 2),
                    'avg_deal_size' => $avgDealSize,
                    'win_rate' => 100.0,
                    'statuses' => $statuses,
                    'shipping_breakdown' => $shippingBreakdown,
                ];
            })->filter()->values();

            $byShippingTypeMap = [];
            foreach ($grouped as $row) {
                foreach ($row['shipping_breakdown'] as $stKey => $stData) {
                    if (!isset($byShippingTypeMap[$stKey])) {
                        $byShippingTypeMap[$stKey] = [
                            'label' => $stKey,
                            'revenue' => 0,
                            'cost' => 0,
                            'profit' => 0,
                            'count' => 0,
                        ];
                    }
                    $byShippingTypeMap[$stKey]['revenue'] += $stData['revenue'];
                    $byShippingTypeMap[$stKey]['cost'] += $stData['cost'];
                    $byShippingTypeMap[$stKey]['profit'] += $stData['profit'];
                    $byShippingTypeMap[$stKey]['count'] += $stData['count'];
                }
            }

            $byShippingType = collect($byShippingTypeMap)->map(function ($item) {
                return [
                    'label' => $item['label'],
                    'revenue' => round($item['revenue'], 2),
                    'cost' => round($item['cost'], 2),
                    'profit' => round($item['profit'], 2),
                    'count' => $item['count'],
                ];
            })->values();

        } else {
            // Pipeline mode: quotations strictly tenant scoped
            $dateCol = match($periodType) {
                'etd' => 'departure',
                'eta' => 'destination',
                'create_date' => 'create_date',
                'post_date' => 'quote_date',
                default => 'created_at',
            };

            $query = Quotation::where('company_id', $companyId)
                ->with(['items.currency', 'salesPerson', 'office', 'customer', 'pol', 'pod'])
                ->whereNull('deleted_at')
                ->whereNotNull('sales_person_id');

            if ($dateFrom && $dateTo) {
                $query->whereRaw("COALESCE({$dateCol}, created_at) BETWEEN ? AND ?", [
                    $dateFrom . ' 00:00:00',
                    $dateTo . ' 23:59:59'
                ]);
            }

            if (!empty($shippingTypes)) {
                $query->whereIn('shipping_type', $shippingTypes);
            }
            if ($officeId) {
                $query->where('office_id', $officeId);
            }
            if ($salesPersonId) {
                $query->where('sales_person_id', $salesPersonId);
            }

            $quotations = $query->get();

            $grouped = $quotations->groupBy('sales_person_id')->map(function ($qs, $userId) {
                $user = $qs->first()->salesPerson;
                $ar = 0;
                $ap = 0;
                $vol = 0;
                $statuses = [];
                $shippingBreakdown = [];

                foreach ($qs as $q) {
                    $qAr = 0;
                    $qAp = 0;
                    
                    $isValid = in_array(strtoupper($q->status), ['ACCEPTED', 'WON']);

                    foreach ($q->items as $item) {
                        $rate = ($item->currency && $item->currency->exchange_rate > 0) ? (float) $item->currency->exchange_rate : 1;
                        $amount = (float) $item->total_amount / $rate;
                        
                        if ($isValid) {
                            if ($item->type === 'AR') {
                                $qAr += $amount;
                                $ar += $amount;
                            } elseif ($item->type === 'AP') {
                                $qAp += $amount;
                                $ap += $amount;
                            }
                        }
                    }
                    
                    if ($isValid) {
                        $v = (float) ($q->volume_cbm ?? 0);
                        if ($v == 0 && ($q->weight_kg ?? 0) > 0) {
                            $v = round((float)$q->weight_kg / 166.67, 2);
                        }
                        $vol += $v;
                    }

                    $status = $q->status ?: 'Unknown';
                    $statuses[$status] = ($statuses[$status] ?? 0) + 1;
                    $st = $q->shipping_type ?: 'Unspecified';
                    
                    if (!isset($shippingBreakdown[$st])) {
                        $shippingBreakdown[$st] = ['count' => 0, 'revenue' => 0, 'cost' => 0, 'profit' => 0];
                    }
                    $shippingBreakdown[$st]['count']++;
                    $shippingBreakdown[$st]['revenue'] += $qAr;
                    $shippingBreakdown[$st]['cost'] += $qAp;
                    $shippingBreakdown[$st]['profit'] += ($qAr - $qAp);
                }

                $profit = $ar - $ap;
                $margin = $ar != 0 ? round(($profit / abs($ar)) * 100, 1) : 0;

                $wonCount = ($statuses['Won'] ?? 0) + ($statuses['ACCEPTED'] ?? 0) + ($statuses['Accepted'] ?? 0);
                $totalQuotes = $qs->count();
                $winRate = $totalQuotes > 0 ? round(($wonCount / $totalQuotes) * 100, 1) : 0;

                return [
                    'employee_id' => $userId,
                    'employee_name' => $user?->name ?? 'Unknown',
                    'email' => $user?->email ?? '',
                    'total_quotes' => $totalQuotes,
                    'revenue' => round($ar, 2),
                    'cost' => round($ap, 2),
                    'profit' => round($profit, 2),
                    'margin' => $margin,
                    'volume_cbm' => round($vol, 2),
                    'avg_deal_size' => $totalQuotes > 0 ? round($ar / $totalQuotes, 2) : 0,
                    'win_rate' => $winRate,
                    'statuses' => $statuses,
                    'shipping_breakdown' => $shippingBreakdown,
                ];
            })->values();

            $byShippingType = $quotations->groupBy(fn($q) => $q->shipping_type ?: 'Unspecified')->map(function ($qs, $key) {
                $ar = 0; $ap = 0;
                foreach ($qs as $q) {
                    $isValid = in_array(strtoupper($q->status), ['ACCEPTED', 'WON']);
                    if ($isValid) {
                        foreach ($q->items as $item) {
                            $rate = ($item->currency && $item->currency->exchange_rate > 0) ? (float) $item->currency->exchange_rate : 1;
                            $amount = (float) $item->total_amount / $rate;
                            if ($item->type === 'AR') $ar += $amount;
                            elseif ($item->type === 'AP') $ap += $amount;
                        }
                    }
                }
                return ['label' => $key, 'revenue' => round($ar, 2), 'cost' => round($ap, 2), 'profit' => round($ar - $ap, 2), 'count' => $qs->count()];
            })->values();
        }

        if ($search) {
            $s = strtolower($search);
            $grouped = $grouped->filter(fn($r) => str_contains(strtolower($r['employee_name']), $s));
        }

        $allAr = round($grouped->sum('revenue'), 2);
        $allAp = round($grouped->sum('cost'), 2);
        $allProfit = round($allAr - $allAp, 2);
        $allVol = round($grouped->sum('volume_cbm'), 2);

        $desc = ($sortDir === 'desc');
        $sorted = match($sortBy) {
            'employee' => $grouped->sortBy('employee_name', SORT_REGULAR, $desc),
            'quotes' => $grouped->sortBy('total_quotes', SORT_REGULAR, $desc),
            'revenue' => $grouped->sortBy('revenue', SORT_REGULAR, $desc),
            'cost' => $grouped->sortBy('cost', SORT_REGULAR, $desc),
            'margin' => $grouped->sortBy('margin', SORT_REGULAR, $desc),
            'volume' => $grouped->sortBy('volume_cbm', SORT_REGULAR, $desc),
            'win_rate' => $grouped->sortBy('win_rate', SORT_REGULAR, $desc),
            'avg_deal' => $grouped->sortBy('avg_deal_size', SORT_REGULAR, $desc),
            default => $grouped->sortBy('profit', SORT_REGULAR, $desc),
        };
        $sorted = $sorted->values();
        $topPerformer = $sorted->sortByDesc('profit')->first();

        return response()->json([
            'summary' => [
                'total_revenue' => $allAr,
                'total_cost' => $allAp,
                'gross_profit' => $allProfit,
                'margin' => $allAr > 0 ? round(($allProfit / $allAr) * 100, 1) : 0,
                'total_volume' => $allVol,
                'shipment_count' => (int) $grouped->sum('total_quotes'),
                'employee_count' => $sorted->count(),
                'top_performer' => $topPerformer ? $topPerformer['employee_name'] : 'N/A',
            ],
            'rows' => $sorted,
            'by_shipping_type' => $byShippingType,
        ]);
    }

    public function userLog(Request $request)
    {
        $companyId = $this->getCompanyId(true);
        $users = User::where('company_id', $companyId)->orderBy('name')->get();
        return view('report.user-log', compact('users'));
    }

    public function userLogData(Request $request)
    {
        $companyId = $this->getCompanyId(true);
        $dateFrom = $request->input('date_from', '2026-01-01');
        $dateTo = $request->input('date_to', Carbon::now()->format('Y-m-d'));
        $userId = $request->input('user_id');
        $sortBy = $request->input('sort_by', 'login');
        $sortDir = $request->input('sort_dir', 'desc');
        $page = (int) $request->input('page', 1);
        $perPage = (int) $request->input('per_page', 10);

        $rangeStart = Carbon::parse($dateFrom)->startOfDay();
        $rangeEnd = Carbon::parse($dateTo)->endOfDay();

        $userQuery = User::where('company_id', $companyId)->orderBy('name');
        if ($userId) {
            $userQuery->where('id', $userId);
        }
        $targetUsers = $userQuery->get();

        $logQuery = ActivityLog::where('company_id', $companyId)->whereIn('action', ['login', 'logout']);
        if ($userId) {
            $logQuery->where('user_id', $userId);
        }
        $allLogs = $logQuery->orderBy('user_id')->orderBy('created_at')->get()->groupBy('user_id');

        $sessions = [];

        foreach ($targetUsers as $user) {
            $userLogs = $allLogs->get($user->id, collect());
            $parts = explode(' ', $user->name, 2);
            $firstName = !empty($user->first_name) ? $user->first_name : ($parts[0] ?? $user->name);
            $lastName = !empty($user->last_name) ? $user->last_name : ($parts[1] ?? '');
            $office = !empty($user->office_name) ? $user->office_name : (!empty($user->office_code) ? $user->office_code : 'Head Office');

            $events = $userLogs->map(fn($log) => [
                'type' => $log->action,
                'time' => $log->created_at,
            ])->sortBy('time')->values();

            $logins = $events->filter(fn($e) => $e['type'] === 'login')->values();
            $consumedLogouts = [];

            foreach ($logins as $idx => $loginEvent) {
                $loginTime = $loginEvent['time'];
                $nextLogin = $logins->get($idx + 1);
                $nextLoginTime = is_array($nextLogin) ? ($nextLogin['time'] ?? null) : ($nextLogin->time ?? null);

                $pairedLogout = null;
                foreach ($events as $ev) {
                    if ($ev['type'] === 'logout' && $ev['time']->gt($loginTime) && !in_array($ev['time']->timestamp, $consumedLogouts)) {
                        if (!$nextLoginTime || $ev['time']->lt($nextLoginTime)) {
                            $pairedLogout = $ev;
                            $consumedLogouts[] = $ev['time']->timestamp;
                            break;
                        }
                    }
                }

                $logoutTime = $pairedLogout ? $pairedLogout['time'] : null;

                if ($logoutTime) {
                    $durationEnd = $logoutTime;
                    $durationDiff = $loginTime->diff($durationEnd);
                    $durationMins = (int) $durationDiff->totalMinutes;
                    $durationStr = $this->formatDuration($durationDiff);
                    $activeMins = $durationMins;
                    $activeStr = $durationStr;
                    $inactiveDiff = $nextLoginTime ? $logoutTime->diff($nextLoginTime) : null;
                    $inactiveMins = $inactiveDiff ? (int) $inactiveDiff->totalMinutes : 0;
                    $inactiveStr = $inactiveDiff ? $this->formatDuration($inactiveDiff) : '--';
                    $logoutDisplay = $logoutTime->format('m-d-Y H:i');
                } elseif ($nextLoginTime) {
                    $durationEnd = $nextLoginTime;
                    $durationDiff = $loginTime->diff($durationEnd);
                    $durationMins = (int) $durationDiff->totalMinutes;
                    $durationStr = $this->formatDuration($durationDiff);
                    $activeMins = $durationMins;
                    $activeStr = $durationStr;
                    $inactiveMins = 0;
                    $inactiveStr = '--';
                    $logoutDisplay = $nextLoginTime->format('m-d-Y H:i');
                } else {
                    // Ongoing active session right now
                    $durationEnd = Carbon::now();
                    $durationDiff = $loginTime->diff($durationEnd);
                    $durationMins = (int) $durationDiff->totalMinutes;
                    $durationStr = $this->formatDuration($durationDiff);
                    $activeMins = $durationMins;
                    $activeStr = $durationStr;
                    $inactiveMins = 0;
                    $inactiveStr = '--';
                    $logoutDisplay = 'Active Now';
                }

                if (!$loginTime->between($rangeStart, $rangeEnd)) {
                    continue;
                }

                $sessions[] = [
                    'user_id' => $user->id,
                    'user_code' => strtoupper(str_replace(' ', '_', $user->name)),
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'office' => $office,
                    'login' => $loginTime->format('m-d-Y H:i'),
                    'logout' => $logoutDisplay,
                    'duration' => $durationStr,
                    'duration_mins' => $durationMins,
                    'active' => $activeStr,
                    'active_mins' => $activeMins,
                    'inactive' => $inactiveStr,
                    'inactive_mins' => $inactiveMins,
                    'active_duration' => $activeStr,
                    '_login_ts' => $loginTime->timestamp,
                ];
            }
        }

        $sortFieldMap = [
            'user_code' => 'user_code',
            'first_name' => 'first_name',
            'last_name' => 'last_name',
            'office' => 'office',
            'login' => '_login_ts',
            'logout' => '_login_ts',
            'duration' => 'duration_mins',
            'active' => 'active_mins',
            'inactive' => 'inactive_mins',
            'active_duration' => 'active_mins',
        ];
        $sortKey = $sortFieldMap[$sortBy] ?? '_login_ts';
        $dir = $sortDir === 'asc' ? 1 : -1;
        usort($sessions, function ($a, $b) use ($sortKey, $dir) {
            $va = $a[$sortKey] ?? '';
            $vb = $b[$sortKey] ?? '';
            $cmp = is_numeric($va) && is_numeric($vb)
                ? $va <=> $vb
                : strcasecmp((string)$va, (string)$vb);
            return $cmp * $dir;
        });

        $total = count($sessions);
        $paginated = array_slice($sessions, ($page - 1) * $perPage, $perPage);

        $paginated = array_map(fn($s) => array_diff_key($s, [
            '_login_ts' => true, 'duration_mins' => true,
            'active_mins' => true, 'inactive_mins' => true,
        ]), $paginated);

        return response()->json([
            'rows' => $paginated,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => (int) ceil($total / $perPage),
            ],
        ]);
    }

    public function userLogPrint(Request $request)
    {
        // Reuse the same logic but without pagination
        $request->merge(['page' => 1, 'per_page' => 10000]);
        $resp = $this->userLogData($request);
        $data = json_decode($resp->getContent(), true);
        $rows = $data['rows'] ?? [];
        
        $dateFrom = $request->input('date_from', Carbon::now()->subDays(30)->format('Y-m-d'));
        $dateTo = $request->input('date_to', Carbon::now()->format('Y-m-d'));
        $userId = $request->input('user_id');
        
        $userName = 'All Users';
        if ($userId) {
            $user = User::where('company_id', $companyId)->find($userId);
            $userName = $user ? $user->name : 'All Users';
        }
        
        return view('report.user-log-print', [
            'rows' => $rows,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'userName' => $userName,
            'totalRecords' => count($rows)
        ]);
    }

    public function shipmentReportDownload(Request $request)
    {
        $reportType = $request->input('report_type', 'shipment');
        $isContainer = ($reportType === 'container');

        $request->merge(['sort_by' => 'post_date', 'sort_dir' => 'desc', 'page' => '1', 'per_page' => '10000']);
        $resp = $this->shipmentReportData($request);
        $data = json_decode($resp->getContent(), true);
        $rows = $data['rows'] ?? [];

        $officeNames = Office::forCurrentTenant()->pluck('name', 'id')->toArray();

        $filenamePrefix = $isContainer ? 'container-storage-report-' : 'shipment-report-';
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filenamePrefix . date('Y-m-d') . '.csv"',
        ];

        $callback = function () use ($rows, $isContainer) {
            $handle = fopen('php://output', 'w');

            if ($isContainer) {
                fputcsv($handle, ['Type', 'File No', 'MBL/MAWB', 'Container #', 'Ship Mode', 'Office', 'Post Date', 'ETD', 'ETA', 'POL', 'POD', 'Customer', 'Consignee', 'Pkg Qty', 'Weight (KG)', 'Volume (CBM)', 'Freight Term'], ',', '"', '\\');
                foreach ($rows as $r) {
                    fputcsv($handle, [
                        $r['type'] ?? '',
                        $r['file_no'] ?? '',
                        $r['mbl_no'] ?? '',
                        $r['container_info'] ?? '',
                        $r['ship_mode'] ?? '',
                        $r['office_name'] ?? '',
                        $r['post_date'] ?? '',
                        $r['etd'] ?? '',
                        $r['eta'] ?? '',
                        $r['pol_name'] ?? '',
                        $r['pod_name'] ?? '',
                        $r['customer'] ?? '',
                        $r['consignee'] ?? '',
                        $r['pkg_qty'] ?? '',
                        $r['weight'] ?? '',
                        $r['volume'] ?? '',
                        $r['freight_term'] ?? '',
                    ], ',', '"', '\\');
                }
            } else {
                fputcsv($handle, ['Type', 'File No', 'MBL/MAWB', 'Ship Mode', 'Office', 'Post Date', 'ETD', 'ETA', 'POL', 'POD', 'Vessel', 'Voyage', 'Customer', 'Consignee', 'Freight Term'], ',', '"', '\\');
                foreach ($rows as $r) {
                    fputcsv($handle, [
                        $r['type'] ?? '',
                        $r['file_no'] ?? '',
                        $r['mbl_no'] ?? '',
                        $r['ship_mode'] ?? '',
                        $r['office_name'] ?? '',
                        $r['post_date'] ?? '',
                        $r['etd'] ?? '',
                        $r['eta'] ?? '',
                        $r['pol_name'] ?? '',
                        $r['pod_name'] ?? '',
                        $r['vessel_name'] ?? '',
                        $r['voyage'] ?? '',
                        $r['customer'] ?? '',
                        $r['consignee'] ?? '',
                        $r['freight_term'] ?? '',
                    ], ',', '"', '\\');
                }
            }

            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }

    private function formatDuration($diff)
    {
        $hours = $diff->h + ($diff->d * 24);
        $minutes = $diff->i;
        return sprintf('%02d hours %02d mins', $hours, $minutes);
    }

    public function shipmentReport()
    {
        $companyId = $this->getCompanyId(false);
        $offices = Office::forCurrentTenant()->orderBy('name')->get();
        $partners = $this->scopeTenant(TradePartner::query(), $companyId)->orderBy('name')->select('id', 'name', 'type')->get();
        return view('report.shipment', compact('offices', 'partners'));
    }

    public function shipmentReportData(Request $request)
    {
        $search = $request->input('search', '');
        $shipType = $request->input('ship_type', '');
        $dateFrom = $request->input('date_from', '');
        $dateTo = $request->input('date_to', '');
        $dateField = $request->input('date_field', 'post_date');
        $officeId = $request->input('office_id', '');
        $tradePartnerId = $request->input('trade_partner_id', '');
        $sortBy = $request->input('sort_by', 'post_date');
        $sortDir = $request->input('sort_dir', 'desc');
        $page = (int) $request->input('page', 1);
        $perPage = (int) $request->input('per_page', 25);

        $user = auth()->user();
        if ($user && $user->isSuperAdmin()) {
            $companyId = (int) ($request->input('company_id') ?: session('active_tenant_id', 1));
        } else {
            if (!$user || empty($user->company_id)) {
                return response()->json([
                    'rows' => [],
                    'pagination' => [
                        'current_page' => 1,
                        'per_page' => $perPage,
                        'total' => 0,
                        'last_page' => 1,
                    ],
                ]);
            }
            $companyId = (int) $user->company_id;
        }

        // If trade partner filter is set, find matching shipment IDs via HBLs
        $tpShipIds = null;
        if ($tradePartnerId) {
            $tpShipIds = [
                'ocean_import' => DB::table('ocean_import_hbls')->where('company_id', $companyId)->where('customer_id', $tradePartnerId)->pluck('ocean_import_id')->toArray(),
                'ocean_export' => DB::table('ocean_export_hbls')->where('company_id', $companyId)->where('customer_id', $tradePartnerId)->pluck('ocean_export_id')->toArray(),
                'air_import' => DB::table('air_import_hbls')->where('company_id', $companyId)->where('customer_id', $tradePartnerId)->pluck('air_import_id')->toArray(),
                'air_export' => DB::table('air_export_hbls')->where('company_id', $companyId)->where('customer_id', $tradePartnerId)->pluck('air_export_id')->toArray(),
                'truck' => DB::table('truck_shipments')->where('company_id', $companyId)->where('customer_id', $tradePartnerId)->pluck('id')->toArray(),
            ];
        }

        $allRows = [];

        $loadOcean = empty($shipType) || $shipType === 'ocean_import';
        $loadExport = empty($shipType) || $shipType === 'ocean_export';
        $loadAirImp = empty($shipType) || $shipType === 'air_import';
        $loadAirExp = empty($shipType) || $shipType === 'air_export';
        $loadTruck = empty($shipType) || $shipType === 'truck';

        if ($loadOcean) {
            $q = DB::table('ocean_imports')->where('company_id', $companyId)->whereNull('deleted_at');
            if ($officeId) $q->where('office_id', $officeId);
            if ($tradePartnerId && isset($tpShipIds['ocean_import'])) {
                $q->whereIn('id', $tpShipIds['ocean_import'] ?: [0]);
            }
            if ($dateFrom && $dateTo) {
                $col = in_array($dateField, ['post_date','etd','eta']) ? $dateField : 'post_date';
                $q->whereBetween($col, [$dateFrom, $dateTo]);
            }
            foreach ($q->get() as $r) {
                $allRows[] = [
                    'id' => $r->id,
                    'type' => 'Ocean Import',
                    'type_key' => 'ocean_import',
                    'file_no' => $r->file_no,
                    'mbl_no' => $r->mbl_no,
                    'ship_mode' => $r->ship_mode,
                    'office_id' => $r->office_id,
                    'post_date' => $r->post_date,
                    'etd' => $r->etd,
                    'eta' => $r->eta,
                    'pol_id' => $r->pol_id,
                    'pod_id' => $r->pod_id,
                    'vessel_id' => $r->vessel_id,
                    'voyage' => $r->voyage,
                    'freight_term' => $r->freight_term,
                    'color' => $r->color,
                    'is_blocked' => $r->is_blocked,
                    'is_hold' => $r->is_hold,
                    'customer' => '',
                    'consignee' => '',
                    'container_info' => '',
                    'pkg_qty' => '',
                    'weight' => '',
                    'volume' => '',
                    '_customer_id' => $r->dm_customer_id ?? null,
                    '_consignee_id' => $r->dm_consignee_id ?? null,
                    'created_at' => $r->created_at,
                ];
            }
        }

        if ($loadExport) {
            $q = DB::table('ocean_exports')->where('company_id', $companyId)->whereNull('deleted_at');
            if ($officeId) $q->where('office_id', $officeId);
            if ($tradePartnerId && isset($tpShipIds['ocean_export'])) {
                $q->whereIn('id', $tpShipIds['ocean_export'] ?: [0]);
            }
            if ($dateFrom && $dateTo) {
                $col = in_array($dateField, ['post_date','etd','eta']) ? $dateField : 'post_date';
                $q->whereBetween($col, [$dateFrom, $dateTo]);
            }
            foreach ($q->get() as $r) {
                $allRows[] = [
                    'id' => $r->id,
                    'type' => 'Ocean Export',
                    'type_key' => 'ocean_export',
                    'file_no' => $r->file_no,
                    'mbl_no' => $r->mbl_no,
                    'ship_mode' => $r->ship_mode,
                    'office_id' => $r->office_id,
                    'post_date' => $r->post_date,
                    'etd' => $r->etd,
                    'eta' => $r->eta,
                    'pol_id' => $r->pol_id,
                    'pod_id' => $r->pod_id,
                    'vessel_id' => $r->vessel_id,
                    'voyage' => $r->voyage,
                    'freight_term' => $r->freight_term,
                    'color' => $r->color,
                    'is_blocked' => $r->is_blocked,
                    'is_hold' => 0,
                    'customer' => '',
                    'consignee' => '',
                    'container_info' => '',
                    'pkg_qty' => '',
                    'weight' => '',
                    'volume' => '',
                    '_customer_id' => $r->dm_customer_id ?? null,
                    '_consignee_id' => $r->dm_consignee_id ?? null,
                    'created_at' => $r->created_at,
                ];
            }
        }

        if ($loadAirImp) {
            $q = DB::table('air_imports')->where('company_id', $companyId)->whereNull('deleted_at');
            if ($officeId) $q->where('office_id', $officeId);
            if ($tradePartnerId && isset($tpShipIds['air_import'])) {
                $q->whereIn('id', $tpShipIds['air_import'] ?: [0]);
            }
            if ($dateFrom && $dateTo) {
                $col = in_array($dateField, ['post_date','etd','eta']) ? $dateField : 'post_date';
                $q->whereBetween($col, [$dateFrom, $dateTo]);
            }
            foreach ($q->get() as $r) {
                $allRows[] = [
                    'id' => $r->id,
                    'type' => 'Air Import',
                    'type_key' => 'air_import',
                    'file_no' => $r->file_no,
                    'mbl_no' => $r->mawb_no,
                    'ship_mode' => $r->ship_mode,
                    'office_id' => $r->office_id,
                    'post_date' => $r->post_date,
                    'etd' => $r->etd,
                    'eta' => $r->eta,
                    'pol_id' => $r->dep_port_id,
                    'pod_id' => $r->dst_port_id,
                    'vessel_id' => null,
                    'voyage' => $r->flight_no,
                    'freight_term' => $r->freight_term,
                    'color' => $r->color,
                    'is_blocked' => $r->is_blocked,
                    'is_hold' => 0,
                    'customer' => '',
                    'consignee' => '',
                    'container_info' => '',
                    'pkg_qty' => $r->pkg_qty,
                    'weight' => $r->gross_weight,
                    'volume' => $r->chargeable_weight,
                    '_customer_id' => $r->dm_customer_id ?? null,
                    '_consignee_id' => $r->dm_consignee_id ?? ($r->consignee_id ?? null),
                    'created_at' => $r->created_at,
                ];
            }
        }

        if ($loadAirExp) {
            $q = DB::table('air_exports')->where('company_id', $companyId)->whereNull('deleted_at');
            if ($officeId) $q->where('office_id', $officeId);
            if ($tradePartnerId && isset($tpShipIds['air_export'])) {
                $q->whereIn('id', $tpShipIds['air_export'] ?: [0]);
            }
            if ($dateFrom && $dateTo) {
                $col = in_array($dateField, ['post_date','etd','eta']) ? $dateField : 'post_date';
                $q->whereBetween($col, [$dateFrom, $dateTo]);
            }
            foreach ($q->get() as $r) {
                $allRows[] = [
                    'id' => $r->id,
                    'type' => 'Air Export',
                    'type_key' => 'air_export',
                    'file_no' => $r->file_no,
                    'mbl_no' => $r->mawb_no,
                    'ship_mode' => '',
                    'office_id' => $r->office_id,
                    'post_date' => $r->post_date,
                    'etd' => $r->etd,
                    'eta' => $r->eta,
                    'pol_id' => $r->dep_port_id,
                    'pod_id' => $r->dst_port_id,
                    'vessel_id' => null,
                    'voyage' => $r->flight_no,
                    'freight_term' => $r->freight_term,
                    'color' => $r->color,
                    'is_blocked' => $r->is_blocked,
                    'is_hold' => 0,
                    'customer' => '',
                    'consignee' => '',
                    'container_info' => '',
                    'pkg_qty' => $r->pkg_qty,
                    'weight' => $r->gross_weight,
                    'volume' => $r->chargeable_weight,
                    '_customer_id' => $r->dm_customer_id ?? null,
                    '_consignee_id' => $r->dm_consignee_id ?? ($r->consignee_id ?? null),
                    'created_at' => $r->created_at,
                ];
            }
        }

        if ($loadTruck) {
            $q = DB::table('truck_shipments')->where('company_id', $companyId)->whereNull('deleted_at');
            if ($officeId) $q->where('office_id', $officeId);
            if ($tradePartnerId && isset($tpShipIds['truck'])) {
                $q->whereIn('id', $tpShipIds['truck'] ?: [0]);
            }
            if ($dateFrom && $dateTo) {
                $col = in_array($dateField, ['post_date','etd','eta']) ? $dateField : 'post_date';
                $q->whereBetween($col, [$dateFrom, $dateTo]);
            }
            foreach ($q->get() as $r) {
                $allRows[] = [
                    'id' => $r->id,
                    'type' => 'Truck',
                    'type_key' => 'truck',
                    'file_no' => $r->file_no,
                    'mbl_no' => $r->mbl_no,
                    'ship_mode' => $r->ship_type,
                    'office_id' => $r->office_id,
                    'post_date' => $r->post_date,
                    'etd' => $r->etd,
                    'eta' => $r->eta,
                    'pol_id' => $r->pol_id,
                    'pod_id' => $r->pod_id,
                    'vessel_id' => null,
                    'voyage' => $r->vessel_flight_no,
                    'freight_term' => '',
                    'color' => $r->color,
                    'is_blocked' => $r->is_blocked,
                    'is_hold' => 0,
                    'customer' => '',
                    'consignee' => '',
                    'container_info' => '',
                    'pkg_qty' => $r->pkg_qty,
                    'weight' => $r->weight_kg,
                    'volume' => $r->volume_cbm,
                    '_customer_id' => $r->customer_id ?? null,
                    '_consignee_id' => $r->consignee_id ?? null,
                    'created_at' => $r->created_at,
                ];
            }
        }

        // Resolve related names
        $officeNames = Office::forCurrentTenant()->pluck('name', 'id')->toArray();
        $portNames = Port::pluck('name', 'id')->toArray();
        $vesselNames = Vessel::pluck('name', 'id')->toArray();

        // Load HBL customer/consignee and container metrics strictly scoped to tenant
        $oceanImportIds = array_column(array_filter($allRows, fn($r) => ($r['type_key'] ?? '') === 'ocean_import'), 'id');
        $oceanExportIds = array_column(array_filter($allRows, fn($r) => ($r['type_key'] ?? '') === 'ocean_export'), 'id');
        $airImportIds   = array_column(array_filter($allRows, fn($r) => ($r['type_key'] ?? '') === 'air_import'), 'id');
        $airExportIds   = array_column(array_filter($allRows, fn($r) => ($r['type_key'] ?? '') === 'air_export'), 'id');

        // Ocean Import Containers
        $importContainers = empty($oceanImportIds) ? collect() : DB::table('ocean_import_containers')
            ->whereIn('ocean_import_id', $oceanImportIds)
            ->where('company_id', $companyId)
            ->whereNull('deleted_at')
            ->select('ocean_import_id', 'container_no', 'pkg_qty', 'weight_kg', 'measure_cbm')
            ->get()->groupBy('ocean_import_id');

        // Ocean Export Containers
        $exportContainers = empty($oceanExportIds) ? collect() : DB::table('ocean_export_containers')
            ->whereIn('ocean_export_id', $oceanExportIds)
            ->where('company_id', $companyId)
            ->whereNull('deleted_at')
            ->select('ocean_export_id', 'container_no', 'pkg_qty', 'weight_kg', 'measure_cbm')
            ->get()->groupBy('ocean_export_id');

        // HBL customer/consignees across Ocean Import, Ocean Export, Air Import, Air Export
        $oceanImportHbls = empty($oceanImportIds) ? collect() : DB::table('ocean_import_hbls')
            ->whereIn('ocean_import_id', $oceanImportIds)
            ->where('company_id', $companyId)
            ->select('ocean_import_id', 'customer_id', 'consignee_id')
            ->get()->groupBy('ocean_import_id');

        $oceanExportHbls = empty($oceanExportIds) ? collect() : DB::table('ocean_export_hbls')
            ->whereIn('ocean_export_id', $oceanExportIds)
            ->where('company_id', $companyId)
            ->select('ocean_export_id', 'customer_id', 'consignee_id')
            ->get()->groupBy('ocean_export_id');

        $airImportHbls = empty($airImportIds) ? collect() : DB::table('air_import_hbls')
            ->whereIn('air_import_id', $airImportIds)
            ->where('company_id', $companyId)
            ->select('air_import_id', 'customer_id', 'consignee_id')
            ->get()->groupBy('air_import_id');

        $airExportHbls = empty($airExportIds) ? collect() : DB::table('air_export_hbls')
            ->whereIn('air_export_id', $airExportIds)
            ->where('company_id', $companyId)
            ->select('air_export_id', 'customer_id', 'consignee_id')
            ->get()->groupBy('air_export_id');

        // Resolve customer/consignee names
        $tpNames = TradePartner::pluck('name', 'id')->toArray();
        foreach ($allRows as &$row) {
            $row['office_name'] = $officeNames[$row['office_id']] ?? '';
            $row['pol_name'] = $portNames[$row['pol_id'] ?? ''] ?? '';
            $row['pod_name'] = $portNames[$row['pod_id'] ?? ''] ?? '';
            $row['vessel_name'] = $row['vessel_id'] ? ($vesselNames[$row['vessel_id']] ?? '') : '';

            $rowId = $row['id'];
            $typeKey = $row['type_key'];

            // Populate Container Info & Weights for Ocean
            if ($typeKey === 'ocean_import' && isset($importContainers[$rowId])) {
                $cnts = $importContainers[$rowId];
                $row['container_info'] = $cnts->pluck('container_no')->filter()->implode(', ');
                $row['pkg_qty'] = $cnts->sum('pkg_qty') ?: '';
                $row['weight'] = $cnts->sum('weight_kg') ?: '';
                $row['volume'] = $cnts->sum('measure_cbm') ?: '';
            } elseif ($typeKey === 'ocean_export' && isset($exportContainers[$rowId])) {
                $cnts = $exportContainers[$rowId];
                $row['container_info'] = $cnts->pluck('container_no')->filter()->implode(', ');
                $row['pkg_qty'] = $cnts->sum('pkg_qty') ?: '';
                $row['weight'] = $cnts->sum('weight_kg') ?: '';
                $row['volume'] = $cnts->sum('measure_cbm') ?: '';
            }

            // Customer & Consignee resolution
            $customerNames = [];
            $consigneeNames = [];

            $hblGroup = match($typeKey) {
                'ocean_import' => $oceanImportHbls[$rowId] ?? null,
                'ocean_export' => $oceanExportHbls[$rowId] ?? null,
                'air_import'   => $airImportHbls[$rowId] ?? null,
                'air_export'   => $airExportHbls[$rowId] ?? null,
                default        => null,
            };

            if ($hblGroup && $hblGroup->isNotEmpty()) {
                foreach ($hblGroup->pluck('customer_id')->filter() as $cid) {
                    if (isset($tpNames[$cid])) $customerNames[] = $tpNames[$cid];
                }
                foreach ($hblGroup->pluck('consignee_id')->filter() as $cid) {
                    if (isset($tpNames[$cid])) $consigneeNames[] = $tpNames[$cid];
                }
            }

            if (empty($customerNames) && !empty($row['_customer_id'])) {
                $cid = $row['_customer_id'];
                if (isset($tpNames[$cid])) $customerNames[] = $tpNames[$cid];
            }
            if (empty($consigneeNames) && !empty($row['_consignee_id'])) {
                $cid = $row['_consignee_id'];
                if (isset($tpNames[$cid])) $consigneeNames[] = $tpNames[$cid];
            }

            $row['customer'] = implode(', ', array_unique($customerNames));
            $row['consignee'] = implode(', ', array_unique($consigneeNames));
            unset($row['_customer_id'], $row['_consignee_id']);
        }
        unset($row);

        // Search
        if ($search) {
            $s = strtolower($search);
            $allRows = array_filter($allRows, function ($r) use ($s, $tpNames, $officeNames, $portNames) {
                return str_contains(strtolower($r['file_no'] ?? ''), $s)
                    || str_contains(strtolower($r['mbl_no'] ?? ''), $s)
                    || str_contains(strtolower($r['type'] ?? ''), $s)
                    || str_contains(strtolower($r['ship_mode'] ?? ''), $s)
                    || str_contains(strtolower($r['freight_term'] ?? ''), $s)
                    || str_contains(strtolower($r['voyage'] ?? ''), $s)
                    || str_contains(strtolower($r['customer'] ?? ''), $s)
                    || str_contains(strtolower($r['consignee'] ?? ''), $s)
                    || str_contains(strtolower($officeNames[$r['office_id']] ?? ''), $s)
                    || str_contains(strtolower($portNames[$r['pol_id'] ?? ''] ?? ''), $s)
                    || str_contains(strtolower($portNames[$r['pod_id'] ?? ''] ?? ''), $s);
            });
            $allRows = array_values($allRows);
        }

        $sortCol = $sortBy;
        usort($allRows, function ($a, $b) use ($sortCol, $sortDir) {
            $va = $a[$sortCol] ?? '';
            $vb = $b[$sortCol] ?? '';
            if (is_null($va)) $va = '';
            if (is_null($vb)) $vb = '';
            if (in_array($sortCol, ['pkg_qty', 'weight', 'volume'])) {
                $cmp = ((float) $va) <=> ((float) $vb);
            } else {
                $cmp = strcasecmp((string) $va, (string) $vb);
            }
            return $sortDir === 'asc' ? $cmp : -$cmp;
        });

        $total = count($allRows);
        $paginated = array_slice($allRows, ($page - 1) * $perPage, $perPage);

        return response()->json([
            'rows' => $paginated,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => (int) ceil($total / $perPage),
            ],
        ]);
    }

    public function containerStorage(Request $request)
    {
        return view('report.container-storage');
    }

    public function containerStoragePrint(Request $request)
    {
        $user = auth()->user();
        if ($user && $user->isSuperAdmin()) {
            $companyId = (int) ($request->input('company_id') ?: session('active_tenant_id', 1));
        } else {
            if (!$user || empty($user->company_id)) {
                abort(403, 'Unauthorized access: tenant company required.');
            }
            $companyId = (int) $user->company_id;
        }
        $dateFrom = $request->input('date_from', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $dateTo = $request->input('date_to', Carbon::now()->endOfMonth()->format('Y-m-d'));
        
        $rawDepts = $request->input('departments');
        if (is_array($rawDepts)) {
            $departments = $rawDepts;
        } elseif (is_string($rawDepts) && trim($rawDepts) !== '') {
            $decoded = json_decode($rawDepts, true);
            $departments = is_array($decoded) ? $decoded : array_filter(array_map('trim', explode(',', $rawDepts)));
        } else {
            $departments = ['Ocean Import', 'Ocean Export', 'Trucker', 'Misc'];
        }

        $officeId = $request->input('office_id');
        $partyType = $request->input('party_type', 'customer');
        $partyId = $request->input('party_id');
        $showWithoutStartDate = $request->input('show_without_start_date', false);

        $containers = [];
        $totalDays = 0;

        // Get party name with strict tenant scoping
        $party = $this->scopeTenant(TradePartner::query(), $companyId)->find($partyId);
        $partyName = $party ? $party->name : 'N/A';

        // Get office name
        $office = $officeId ? Office::forCurrentTenant()->find($officeId) : null;
        $officeName = $office ? $office->name : 'All Offices';

        // Department types display
        $departmentTypes = !empty($departments) ? implode(', ', $departments) : 'All Departments';

        // Query containers based on departments
        foreach ($departments as $dept) {
            $deptContainers = [];

            switch ($dept) {
                case 'Ocean Import':
                    $query = DB::table('ocean_import_containers as c')
                        ->join('ocean_imports as oi', 'c.ocean_import_id', '=', 'oi.id')
                        ->leftJoin('container_types as ct', 'c.container_type_id', '=', 'ct.id')
                        ->select(
                            'c.container_no',
                            'ct.code as tp_sz',
                            'oi.file_no',
                            'oi.mbl_no',
                            DB::raw('(SELECT hbl_no FROM ocean_import_hbls WHERE ocean_import_id = oi.id AND deleted_at IS NULL LIMIT 1) as hbl_no'),
                            'c.storage_start_date as start_date',
                            'c.storage_end_date as end_date'
                        );

                    if ($companyId) {
                        $query->where('oi.company_id', $companyId);
                    }

                    if ($partyType === 'customer') {
                        $query->where('oi.dm_customer_id', $partyId);
                    } else {
                        $query->where('oi.oversea_agent_id', $partyId);
                    }

                    if ($officeId) {
                        $query->where('oi.office_id', $officeId);
                    }

                    if ($showWithoutStartDate) {
                        $query->where(function ($q) use ($dateFrom, $dateTo) {
                            $q->whereNull('c.storage_start_date')
                              ->orWhereBetween('c.storage_start_date', [$dateFrom, $dateTo]);
                        });
                    } else {
                        $query->whereBetween('c.storage_start_date', [$dateFrom, $dateTo]);
                    }

                    $deptContainers = $query->get();
                    break;

                case 'Ocean Export':
                    $query = DB::table('ocean_export_containers as c')
                        ->join('ocean_exports as oe', 'c.ocean_export_id', '=', 'oe.id')
                        ->leftJoin('container_types as ct', 'c.container_type_id', '=', 'ct.id')
                        ->select(
                            'c.container_no',
                            'ct.code as tp_sz',
                            'oe.file_no',
                            'oe.mbl_no',
                            DB::raw('(SELECT hbl_no FROM ocean_export_hbls WHERE ocean_export_id = oe.id AND deleted_at IS NULL LIMIT 1) as hbl_no'),
                            'c.storage_start_date as start_date',
                            'c.storage_end_date as end_date'
                        );

                    if ($companyId) {
                        $query->where('oe.company_id', $companyId);
                    }

                    if ($partyType === 'customer') {
                        $query->where('oe.dm_customer_id', $partyId);
                    } else {
                        $query->where('oe.oversea_agent_id', $partyId);
                    }

                    if ($officeId) {
                        $query->where('oe.office_id', $officeId);
                    }

                    if ($showWithoutStartDate) {
                        $query->where(function ($q) use ($dateFrom, $dateTo) {
                            $q->whereNull('c.storage_start_date')
                              ->orWhereBetween('c.storage_start_date', [$dateFrom, $dateTo]);
                        });
                    } else {
                        $query->whereBetween('c.storage_start_date', [$dateFrom, $dateTo]);
                    }

                    $deptContainers = $query->get();
                    break;

                case 'Trucker':
                    $query = DB::table('truck_shipment_containers as c')
                        ->join('truck_shipments as ts', 'c.truck_shipment_id', '=', 'ts.id')
                        ->leftJoin('container_types as ct', 'c.container_type_id', '=', 'ct.id')
                        ->select(
                            'c.container_no',
                            'ct.code as tp_sz',
                            'ts.file_no',
                            'ts.mbl_no',
                            'ts.hbl_no',
                            'c.pickup_date as start_date',
                            'c.empty_return_date as end_date'
                        );

                    if ($companyId) {
                        $query->where('ts.company_id', $companyId);
                    }

                    if ($partyType === 'customer') {
                        $query->where('ts.customer_id', $partyId);
                    } else {
                        $query->whereRaw('1 = 0');
                    }

                    if ($officeId) {
                        $query->where('ts.office_id', $officeId);
                    }

                    if ($showWithoutStartDate) {
                        $query->where(function ($q) use ($dateFrom, $dateTo) {
                            $q->whereNull('c.pickup_date')
                              ->orWhereBetween('c.pickup_date', [$dateFrom, $dateTo]);
                        });
                    } else {
                        $query->whereBetween('c.pickup_date', [$dateFrom, $dateTo]);
                    }

                    $deptContainers = $query->get();
                    break;

                case 'Misc':
                default:
                    $deptContainers = collect();
                    break;
            }

            // Calculate storage days and add to main collection
            foreach ($deptContainers as $container) {
                $containerData = (array) $container;
                
                if ($containerData['start_date'] && $containerData['end_date']) {
                    $start = Carbon::parse($containerData['start_date']);
                    $end = Carbon::parse($containerData['end_date']);
                    $days = $start->diffInDays($end);
                    $containerData['storage_days'] = $days;
                    $totalDays += $days;
                } else {
                    $containerData['storage_days'] = 0;
                }

                $containers[] = $containerData;
            }
        }

        return view('report.container-storage-print', [
            'containers' => $containers,
            'totalDays' => $totalDays,
            'partyName' => $partyName,
            'officeName' => $officeName,
            'departmentTypes' => $departmentTypes
        ]);
    }


}