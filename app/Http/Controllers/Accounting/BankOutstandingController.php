<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Office;
use App\Models\AccountingPayment;
use App\Services\AccountingLedgerService;
use Illuminate\Http\Request;

class BankOutstandingController extends Controller
{
    public function index()
    {
        $companyId = $this->getCompanyId(false);
        $offices = Office::forCurrentTenant($this->getCompanyId(false))->where('is_active', true)->orderBy('code')->get();
        $bankNames = $this->scopeTenant(AccountingPayment::whereNull('clear_date')
            ->whereNull('void_date')
            ->whereNull('cancelled_at')
            ->whereNotNull('bank_name'), $companyId)
            ->distinct()
            ->pluck('bank_name')
            ->sort()
            ->values();

        return view('accounting.bank-outstanding', compact('offices', 'bankNames'));
    }

    private function getReportData(Request $request)
    {
        $companyId = $this->getCompanyId(false);
        $asOfDate = $request->input('as_of_date', date('Y-m-d'));
        $officeId = $request->input('office_id');
        $groupByOffice = filter_var($request->input('group_by_office', false), FILTER_VALIDATE_BOOLEAN);

        $query = $this->scopeTenant(AccountingPayment::whereNull('clear_date')
            ->whereNull('void_date')
            ->whereNull('cancelled_at')
            ->where('payment_date', '<=', $asOfDate)
            ->whereNotNull('bank_name'), $companyId);

        if ($officeId) {
            $query->where('office_id', $officeId);
        }

        $payments = $query->with(['office', 'currency', 'bankCurrency'])->get();

        // Group by Bank Name + Currency (+ Office if requested)
        $grouped = $payments->groupBy(function ($p) use ($groupByOffice) {
            $cur = $p->currency?->code ?: ($p->bankCurrency?->code ?: 'USD');
            $key = $p->bank_name . '||' . $cur;
            if ($groupByOffice) {
                $key .= '||' . ($p->office?->code ?? 'N/A');
            }
            return $key;
        });

        $rows = [];
        $currencyTotals = [];
        $grandTotalReceived_USD = 0.0;
        $grandTotalPaid_USD     = 0.0;
        $grandTotalNet_USD      = 0.0;

        foreach ($grouped as $key => $items) {
            if ($groupByOffice) {
                [$bankName, $currencyCode, $officeCode] = explode('||', $key);
            } else {
                [$bankName, $currencyCode] = explode('||', $key);
                $officeCode = null;
            }

            $received = (float) $items->where('type', 'RECEIVED')->sum('amount');
            $paid     = (float) $items->where('type', 'MADE')->sum('amount');
            $total    = $received - $paid;

            $rows[] = [
                'bank_name'      => $bankName,
                'office'         => $officeCode,
                'currency'       => $currencyCode,
                'check_received' => round($received, 2),
                'check_paid'     => round($paid, 2),
                'total'          => round($total, 2),
            ];

            // Track nominal currency totals
            if (!isset($currencyTotals[$currencyCode])) {
                $currencyTotals[$currencyCode] = [
                    'currency'       => $currencyCode,
                    'check_received' => 0.0,
                    'check_paid'     => 0.0,
                    'total'          => 0.0,
                ];
            }
            $currencyTotals[$currencyCode]['check_received'] = round($currencyTotals[$currencyCode]['check_received'] + $received, 2);
            $currencyTotals[$currencyCode]['check_paid']     = round($currencyTotals[$currencyCode]['check_paid'] + $paid, 2);
            $currencyTotals[$currencyCode]['total']          = round($currencyTotals[$currencyCode]['total'] + $total, 2);

            // Convert to base USD using AccountingLedgerService
            foreach ($items as $item) {
                $rate = (float) ($item->exchange_rate ?? 1.0);
                if ($rate <= 0) $rate = 1.0;
                $itemAmt = (float) $item->amount;
                $amtUSD  = AccountingLedgerService::toUSD($itemAmt, $currencyCode, $rate);

                if (strtoupper($item->type ?? '') === 'RECEIVED') {
                    $grandTotalReceived_USD += $amtUSD;
                    $grandTotalNet_USD      += $amtUSD;
                } else {
                    $grandTotalPaid_USD += $amtUSD;
                    $grandTotalNet_USD  -= $amtUSD;
                }
            }
        }

        usort($rows, fn($a, $b) => strcasecmp($a['bank_name'], $b['bank_name']) ?: strcasecmp($a['currency'], $b['currency']));

        $uniqueCurrencies = array_keys($currencyTotals);
        $isMultiCurrency  = count($uniqueCurrencies) > 1;
        $summaryCurrency  = $isMultiCurrency 
            ? 'USD (Base Equivalent)' 
            : ($uniqueCurrencies[0] ?? 'USD');

        $grandTotals = [
            'check_received'    => $isMultiCurrency ? round($grandTotalReceived_USD, 2) : round(array_sum(array_column($rows, 'check_received')), 2),
            'check_paid'        => $isMultiCurrency ? round($grandTotalPaid_USD, 2) : round(array_sum(array_column($rows, 'check_paid')), 2),
            'total'             => $isMultiCurrency ? round($grandTotalNet_USD, 2) : round(array_sum(array_column($rows, 'total')), 2),
            'is_multi_currency' => $isMultiCurrency,
            'currency'          => $summaryCurrency,
        ];

        return [
            'rows'            => $rows,
            'totals'          => $grandTotals,
            'currency_totals' => array_values($currencyTotals),
            'as_of_date'      => $asOfDate,
            'group_by_office' => $groupByOffice,
        ];
    }

    public function view(Request $request)
    {
        $data = $this->getReportData($request);
        $data['success'] = true;

        return response()->json($data);
    }

    public function printReport(Request $request)
    {
        $data = $this->getReportData($request);

        return view('accounting.bank-outstanding-print', [
            'rows'           => $data['rows'],
            'totals'         => $data['totals'],
            'currencyTotals' => $data['currency_totals'] ?? [],
            'asOfDate'       => $data['as_of_date'],
            'groupByOffice'  => $data['group_by_office'],
        ]);
    }

    public function exportExcel(Request $request)
    {
        $data           = $this->getReportData($request);
        $rows           = $data['rows'];
        $totals         = $data['totals'];
        $currencyTotals = $data['currency_totals'] ?? [];
        $asOfDate       = $data['as_of_date'];
        $groupByOffice  = $data['group_by_office'];

        $filename = 'bank-outstanding-' . $asOfDate . '-' . now()->format('His') . '.csv';

        return response()->stream(function () use ($rows, $totals, $currencyTotals, $asOfDate, $groupByOffice) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, ['Bank Outstanding Report - As of ' . $asOfDate]);
            fwrite($handle, "\n");

            $headerCols = ['Bank Name'];
            if ($groupByOffice) {
                $headerCols[] = 'Office';
            }
            $headerCols = array_merge($headerCols, ['Currency', 'Check Received', 'Check Paid', 'Total']);
            fputcsv($handle, $headerCols);

            foreach ($rows as $row) {
                $rowCols = [$row['bank_name']];
                if ($groupByOffice) {
                    $rowCols[] = $row['office'] ?? '';
                }
                $rowCols = array_merge($rowCols, [
                    $row['currency'],
                    number_format($row['check_received'], 2),
                    number_format($row['check_paid'], 2),
                    number_format($row['total'], 2),
                ]);
                fputcsv($handle, $rowCols);
            }

            fwrite($handle, "\n");
            $totalLabel = 'GRAND TOTAL';
            $currLabel  = $totals['currency'] ?? '';
            $totalCols  = [$totalLabel];
            if ($groupByOffice) {
                $totalCols[] = '';
            }
            $totalCols = array_merge($totalCols, [
                $currLabel,
                number_format($totals['check_received'] ?? 0, 2),
                number_format($totals['check_paid'] ?? 0, 2),
                number_format($totals['total'] ?? 0, 2),
            ]);
            fputcsv($handle, $totalCols);

            if (count($currencyTotals) > 1) {
                fwrite($handle, "\n");
                fputcsv($handle, ['Currency Summary (Original Currency Totals)']);
                fputcsv($handle, ['Currency', 'Check Received', 'Check Paid', 'Total']);
                foreach ($currencyTotals as $ct) {
                    fputcsv($handle, [
                        $ct['currency'],
                        number_format($ct['check_received'], 2),
                        number_format($ct['check_paid'], 2),
                        number_format($ct['total'], 2),
                    ]);
                }
            }

            fclose($handle);
        }, 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }
}
