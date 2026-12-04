<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\AccountingPayment;
use App\Models\AccountingJournal;
use App\Models\Currency;
use App\Models\Office;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class TrialBalanceController extends Controller
{
    /**
     * Show the Trial Balance report page with filter inputs.
     */
    public function index()
    {
        $offices = Office::forCurrentTenant($this->getCompanyId(false))->where('is_active', true)->orderBy('name')->get();

        return view('accounting.trial-balance', compact('offices'));
    }

    /**
     * Generate the Trial Balance report data via AJAX.
     *
     * A Trial Balance lists all accounts with their debit and credit balances.
     * Total Debits must equal Total Credits.
     */
    public function view(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'period_from' => 'nullable|date',
            'period_to'   => 'nullable|date|after_or_equal:period_from',
            'office_id'   => 'nullable|exists:offices,id',
            'format'      => 'nullable|in:standard,debit_credit,currency_detail',
            'group_by_sub' => 'nullable|boolean',
            'hide_zero'   => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        $periodFrom = $request->input('period_from', date('Y-01-01'));
        $periodTo   = $request->input('period_to', date('Y-m-d'));
        $officeId   = $request->input('office_id');
        $format     = $request->input('format', 'standard');
        $groupBySub = filter_var($request->input('group_by_sub', true), FILTER_VALIDATE_BOOLEAN);
        $hideZero   = filter_var($request->input('hide_zero', false), FILTER_VALIDATE_BOOLEAN);
        $companyId  = $this->getCompanyId();

        $ledger = app(\App\Services\AccountingLedgerService::class)->getLedgerBalances($companyId, $periodTo, $periodFrom, $officeId);
        $accounts = $ledger['accounts'];

        if ($hideZero) {
            $accounts = array_values(array_filter($accounts, function($a) {
                return abs($a['opening_balance']) > 0.001 || abs($a['debit']) > 0.001 || abs($a['credit']) > 0.001 || abs($a['closing_balance']) > 0.001;
            }));
        }
        // Enrich accounts with Debit/Credit balance formatting fields
        foreach ($accounts as &$acc) {
            $isDeb = ($acc['type'] === 'debit');
            $op = (float) $acc['opening_balance'];
            $cl = (float) $acc['closing_balance'];

            $acc['opening_debit']  = $isDeb ? max(0.0, $op) : max(0.0, -$op);
            $acc['opening_credit'] = $isDeb ? max(0.0, -$op) : max(0.0, $op);
            $acc['closing_debit']  = $isDeb ? max(0.0, $cl) : max(0.0, -$cl);
            $acc['closing_credit'] = $isDeb ? max(0.0, -$cl) : max(0.0, $cl);
        }
        unset($acc);

        // ── Group accounts if requested ──
        $groupedAccounts = [];
        if ($groupBySub) {
            $grouped = [];
            foreach ($accounts as $acc) {
                $key = $acc['group'] . '|' . $acc['sub_group'];
                if (!isset($grouped[$key])) {
                    $grouped[$key] = [
                        'group'          => $acc['group'],
                        'sub_group'      => $acc['sub_group'],
                        'accounts'       => [],
                        'opening_balance'=> 0,
                        'opening_debit'  => 0,
                        'opening_credit' => 0,
                        'debit'          => 0,
                        'credit'         => 0,
                        'closing_balance'=> 0,
                        'closing_debit'  => 0,
                        'closing_credit' => 0,
                    ];
                }
                $grouped[$key]['accounts'][]       = $acc;
                $grouped[$key]['opening_balance'] += $acc['opening_balance'];
                $grouped[$key]['opening_debit']   += $acc['opening_debit'];
                $grouped[$key]['opening_credit']  += $acc['opening_credit'];
                $grouped[$key]['debit']           += $acc['debit'];
                $grouped[$key]['credit']          += $acc['credit'];
                $grouped[$key]['closing_balance'] += $acc['closing_balance'];
                $grouped[$key]['closing_debit']   += $acc['closing_debit'];
                $grouped[$key]['closing_credit']  += $acc['closing_credit'];
            }
            $groupedAccounts = array_values($grouped);
        }

        // ── Calculate Totals ──
        $totalDebit          = array_sum(array_column($accounts, 'debit'));
        $totalCredit         = array_sum(array_column($accounts, 'credit'));
        $totalOpeningDebit   = array_sum(array_column($accounts, 'opening_debit'));
        $totalOpeningCredit  = array_sum(array_column($accounts, 'opening_credit'));
        $totalClosingDebit   = array_sum(array_column($accounts, 'closing_debit'));
        $totalClosingCredit  = array_sum(array_column($accounts, 'closing_credit'));
        $totalOpeningBalance = array_sum(array_column($accounts, 'opening_balance'));
        $totalClosingBalance = array_sum(array_column($accounts, 'closing_balance'));

        $isBalanced = abs($totalOpeningDebit - $totalOpeningCredit) < 0.01
            && abs($totalDebit - $totalCredit) < 0.01
            && abs($totalClosingDebit - $totalClosingCredit) < 0.01;

        return response()->json([
            'success'      => true,
            'period_from'  => $periodFrom,
            'period_to'    => $periodTo,
            'office_id'    => $officeId,
            'format'       => $format,
            'group_by_sub' => $groupBySub,
            'accounts'     => $accounts,
            'grouped'      => $groupedAccounts,
            'summary'      => [
                'total_debit'           => round($totalDebit, 2),
                'total_credit'          => round($totalCredit, 2),
                'total_opening_debit'   => round($totalOpeningDebit, 2),
                'total_opening_credit'  => round($totalOpeningCredit, 2),
                'total_closing_debit'   => round($totalClosingDebit, 2),
                'total_closing_credit'  => round($totalClosingCredit, 2),
                'total_opening_balance' => round($totalOpeningBalance, 2),
                'total_closing_balance' => round($totalClosingBalance, 2),
                'is_balanced'           => $isBalanced,
                'account_count'         => count($accounts),
            ],
        ]);
    }

    /**
     * Render a print-friendly version of the report.
     */
    public function printReport(Request $request)
    {
        $data = $this->view($request)->getData(true);

        return view('accounting.trial-balance-print', [
            'accounts'     => $data['accounts'] ?? [],
            'grouped'      => $data['grouped'] ?? [],
            'summary'      => $data['summary'] ?? [],
            'periodFrom'   => $request->period_from ?? date('Y-01-01'),
            'periodTo'     => $request->period_to ?? date('Y-m-d'),
            'format'       => $request->format ?? 'standard',
            'groupBySub'   => $request->group_by_sub ?? true,
        ]);
    }

    /**
     * Export report data to CSV.
     */
    public function exportExcel(Request $request)
    {
        $data = $this->view($request)->getData(true);
        $accounts = $data['accounts'] ?? [];
        $grouped  = $data['grouped'] ?? [];
        $summary  = $data['summary'] ?? [];
        $groupBySub = $data['group_by_sub'] ?? true;
        $format     = $data['format'] ?? 'standard';

        $filename = 'trial-balance-' . now()->format('Y-m-d-His') . '.csv';

        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];

        return response()->stream(function () use ($accounts, $grouped, $summary, $groupBySub, $format) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF"); // UTF-8 BOM

            fputcsv($handle, ['Trial Balance Report']);
            fputcsv($handle, ['Period', (request()->period_from ?? date('Y-01-01')) . ' to ' . (request()->period_to ?? date('Y-m-d'))]);
            fputcsv($handle, []);

            // Header
            if ($format === 'debit_credit') {
                fputcsv($handle, ['Code', 'Account', 'Group', 'Opening (Dr)', 'Opening (Cr)', 'Debit', 'Credit', 'Closing (Dr)', 'Closing (Cr)']);
            } else {
                fputcsv($handle, ['Code', 'Account', 'Group', 'Opening Balance', 'Debit', 'Credit', 'Closing Balance']);
            }

            if ($groupBySub && !empty($grouped)) {
                foreach ($grouped as $grp) {
                    fputcsv($handle, []);
                    fputcsv($handle, ['-- ' . strtoupper($grp['group']) . ' / ' . $grp['sub_group'] . ' --']);

                    foreach ($grp['accounts'] as $acc) {
                        if ($format === 'debit_credit') {
                            fputcsv($handle, [
                                $acc['code'],
                                $acc['name'],
                                $acc['group'],
                                number_format($acc['opening_debit'], 2),
                                number_format($acc['opening_credit'], 2),
                                number_format($acc['debit'], 2),
                                number_format($acc['credit'], 2),
                                number_format($acc['closing_debit'], 2),
                                number_format($acc['closing_credit'], 2),
                            ]);
                        } else {
                            fputcsv($handle, [
                                $acc['code'],
                                $acc['name'],
                                $acc['group'],
                                number_format($acc['opening_balance'], 2),
                                number_format($acc['debit'], 2),
                                number_format($acc['credit'], 2),
                                number_format($acc['closing_balance'], 2),
                            ]);
                        }
                    }

                    if ($format === 'debit_credit') {
                        fputcsv($handle, [
                            '',
                            'Subtotal',
                            '',
                            number_format($grp['opening_debit'], 2),
                            number_format($grp['opening_credit'], 2),
                            number_format($grp['debit'], 2),
                            number_format($grp['credit'], 2),
                            number_format($grp['closing_debit'], 2),
                            number_format($grp['closing_credit'], 2),
                        ]);
                    } else {
                        fputcsv($handle, [
                            '',
                            'Subtotal',
                            '',
                            number_format($grp['opening_balance'], 2),
                            number_format($grp['debit'], 2),
                            number_format($grp['credit'], 2),
                            number_format($grp['closing_balance'], 2),
                        ]);
                    }
                }
            } else {
                foreach ($accounts as $acc) {
                    if ($format === 'debit_credit') {
                        fputcsv($handle, [
                            $acc['code'],
                            $acc['name'],
                            $acc['group'],
                            number_format($acc['opening_debit'], 2),
                            number_format($acc['opening_credit'], 2),
                            number_format($acc['debit'], 2),
                            number_format($acc['credit'], 2),
                            number_format($acc['closing_debit'], 2),
                            number_format($acc['closing_credit'], 2),
                        ]);
                    } else {
                        fputcsv($handle, [
                            $acc['code'],
                            $acc['name'],
                            $acc['group'],
                            number_format($acc['opening_balance'], 2),
                            number_format($acc['debit'], 2),
                            number_format($acc['credit'], 2),
                            number_format($acc['closing_balance'], 2),
                        ]);
                    }
                }
            }

            // Grand Total
            fputcsv($handle, []);
            if ($format === 'debit_credit') {
                fputcsv($handle, [
                    '',
                    'GRAND TOTAL',
                    '',
                    number_format($summary['total_opening_debit'] ?? 0, 2),
                    number_format($summary['total_opening_credit'] ?? 0, 2),
                    number_format($summary['total_debit'] ?? 0, 2),
                    number_format($summary['total_credit'] ?? 0, 2),
                    number_format($summary['total_closing_debit'] ?? 0, 2),
                    number_format($summary['total_closing_credit'] ?? 0, 2),
                ]);
            } else {
                fputcsv($handle, [
                    '',
                    'GRAND TOTAL',
                    '',
                    number_format($summary['total_opening_balance'] ?? 0, 2),
                    number_format($summary['total_debit'] ?? 0, 2),
                    number_format($summary['total_credit'] ?? 0, 2),
                    number_format($summary['total_closing_balance'] ?? 0, 2),
                ]);
            }
            fputcsv($handle, ['', 'Balanced', '', '', '', '', ($summary['is_balanced'] ?? false) ? 'Yes' : 'No']);

            fclose($handle);
        }, 200, $headers);
    }
}
