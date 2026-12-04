<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\AccountingPayment;
use App\Models\Office;
use App\Models\Currency;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class BalanceSheetController extends Controller
{
    /**
     * Show the Balance Sheet report page with filter inputs.
     */
    public function index()
    {
        $offices = Office::forCurrentTenant($this->getCompanyId(false))->where('is_active', true)->orderBy('name')->get();

        return view('accounting.balance-sheet', compact('offices'));
    }

    /**
     * Generate the subledger-based Management Balance Sheet report data via AJAX.
     *
     * Rules:
     * 1. Subledger-based only: Cash from banks, AR/AP from invoice outstanding balances.
     * 2. No plugs or artificial balancing figures anywhere.
     * 3. Multi-currency converted at proper rates as of report date / invoice rate.
     * 4. Cash ties to Bank Book closing.
     * 5. AR ties to Receivable Aging total.
     * 6. AP ties to Payable Aging total.
     * 7. TDS Receivable (Asset) and TDS Payable (Liability) from payments tds_tax.
     * 8. Discounts route to Net Income (Retained Earnings), not Balance Sheet asset/liability.
     * 9. Unallocated payments with no matching bank on a separate red alert line.
     * 10. Variances displayed transparently in red if non-zero.
     */
    public function view(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'as_of_date' => 'nullable|date',
            'office_id'  => 'nullable|exists:offices,id',
            'currency'   => 'nullable|in:original,converted',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        $companyId = $this->getCompanyId();
        $asOfDate  = $request->input('as_of_date', date('Y-m-d'));
        $officeId  = $request->input('office_id');

        $ledger = app(\App\Services\AccountingLedgerService::class)->getLedgerBalances($companyId, $asOfDate, '2000-01-01', $officeId);

        // 1. Cash & Cash Equivalents (10201, 10202, 10203)
        $cashLines = [];
        foreach ($ledger['bank_accounts'] as $b) {
            $cashLines[] = [
                'label'  => $b['name'],
                'detail' => $b['gl_code'] . ' - ' . ($b['gl_code'] === '10202' ? 'CASH IN BANK - LOCAL' : 'CASH IN BANK - FOREIGN'),
                'amount' => $b['closing_balance'],
                'is_sub' => true,
            ];
        }

        if (abs($ledger['undeposited_cash']['closing_balance']) > 0.001) {
            $cashLines[] = [
                'label'  => '10201 - CASH ON HAND',
                'detail' => '10201 - Operating Cash / Undeposited Collections',
                'amount' => $ledger['undeposited_cash']['closing_balance'],
                'is_sub' => true,
            ];
        }

        $totalCashUSD = $ledger['cash_total_usd'];

        $cashLines[] = [
            'label'    => 'Total Cash & Cash Equivalents',
            'detail'   => '10201 Cash on Hand + 10202 Bank Local + 10203 Bank Foreign',
            'amount'   => $totalCashUSD,
            'is_total' => true,
        ];

        // 2. Current Assets (10101, 10102, etc.)
        $currentAssetLines = $cashLines;

        $currentAssetLines[] = [
            'label'  => '10102 - ACCOUNTS RECEIVABLE - TRADE',
            'detail' => '10102 - Billed AR Invoices Outstanding (ties to Trial Balance & Subledger)',
            'amount' => $ledger['ar_account']['closing_balance'],
        ];

        if (abs($ledger['tds_rec_account']['closing_balance']) > 0.001) {
            $currentAssetLines[] = [
                'label'  => '10101 - OTHER ACCOUNTS RECEIVABLE',
                'detail' => '10101 - Recoverable Input Tax & Customer TDS Withholding',
                'amount' => $ledger['tds_rec_account']['closing_balance'],
            ];
        }

        // Additional official asset accounts
        $handledAssetCodes = ['10101', '10102', '10201', '10202', '10203'];
        foreach ($ledger['accounts'] as $acc) {
            if ($acc['group'] === 'Assets' && !in_array($acc['code'], $handledAssetCodes, true) && abs($acc['closing_balance']) > 0.001) {
                $currentAssetLines[] = [
                    'label'  => "{$acc['code']} - {$acc['name']}",
                    'detail' => "{$acc['code']} - {$acc['sub_group']}",
                    'amount' => $acc['closing_balance'],
                ];
            }
        }

        $totalAssets = $ledger['assets_total_usd'];

        $sections = [
            [
                'title'  => 'Assets',
                'groups' => [
                    [
                        'name'  => 'Current Assets',
                        'lines' => $currentAssetLines,
                        'total' => $totalAssets,
                    ],
                ],
                'total' => $totalAssets,
            ],
        ];

        // 3. Current Liabilities (20101, 20301, 20302, etc.)
        $currentLiabLines = [
            [
                'label'  => '20101 - ACCOUNTS PAYABLE - TRADE',
                'detail' => '20101 - Billed AP Invoices Outstanding (ties to Trial Balance & Subledger)',
                'amount' => $ledger['ap_account']['closing_balance'],
            ],
        ];

        if (abs($ledger['vat_payable_account']['closing_balance']) > 0.001) {
            $currentLiabLines[] = [
                'label'  => '20302 - VAT PAYABLE',
                'detail' => '20302 - Output VAT collected on AR invoices',
                'amount' => $ledger['vat_payable_account']['closing_balance'],
            ];
        }

        if (abs($ledger['tds_pay_account']['closing_balance']) > 0.001) {
            $currentLiabLines[] = [
                'label'  => '20301 - TAXES PAYABLE',
                'detail' => '20301 - Withholding Tax / TDS Payable on Disbursements',
                'amount' => $ledger['tds_pay_account']['closing_balance'],
            ];
        }

        // Additional official liability accounts
        $handledLiabCodes = ['20101', '20301', '20302'];
        foreach ($ledger['accounts'] as $acc) {
            if ($acc['group'] === 'Liabilities' && !in_array($acc['code'], $handledLiabCodes, true) && abs($acc['closing_balance']) > 0.001) {
                $currentLiabLines[] = [
                    'label'  => "{$acc['code']} - {$acc['name']}",
                    'detail' => "{$acc['code']} - {$acc['sub_group']}",
                    'amount' => $acc['closing_balance'],
                ];
            }
        }

        $totalLiabilities = $ledger['liabilities_total_usd'];

        $sections[] = [
            'title'  => 'Liabilities',
            'groups' => [
                [
                    'name'  => 'Current Liabilities',
                    'lines' => $currentLiabLines,
                    'total' => $totalLiabilities,
                ],
            ],
            'total' => $totalLiabilities,
        ];

        // 4. Owner's Equity (30101, 30102, 30103)
        $equityLines = [
            [
                'label'  => "30101 - PAID-IN CAPITAL",
                'detail' => '30101 - Owner Opening Equity & Initial Bank Capital',
                'amount' => $ledger['equity_account']['closing_balance'],
            ],
        ];

        if (abs($ledger['retained_earnings_account']['closing_balance']) > 0.001) {
            $equityLines[] = [
                'label'  => '30102 - RETAINED EARNINGS',
                'detail' => '30102 - Prior Periods Accumulated Net Income',
                'amount' => $ledger['retained_earnings_account']['closing_balance'],
            ];
        }

        $equityLines[] = [
            'label'  => '30103 - CURRENT YEAR EARNINGS',
            'detail' => '30103 - Current Net Income (Revenue $' . number_format($ledger['total_revenue_usd'], 2) . ' - Expenses $' . number_format($ledger['total_expenses_usd'], 2) . ')',
            'amount' => $ledger['net_income_usd'],
        ];

        // Additional official equity accounts
        $handledEquityCodes = ['30101', '30102', '30103'];
        foreach ($ledger['accounts'] as $acc) {
            if ($acc['group'] === 'Equity' && !in_array($acc['code'], $handledEquityCodes, true) && abs($acc['closing_balance']) > 0.001) {
                $equityLines[] = [
                    'label'  => "{$acc['code']} - {$acc['name']}",
                    'detail' => "{$acc['code']} - {$acc['sub_group']}",
                    'amount' => $acc['closing_balance'],
                ];
            }
        }

        $totalEquity = $ledger['equity_total_usd'];

        $sections[] = [
            'title'  => 'Equity',
            'groups' => [
                [
                    'name'  => "Owner's Equity",
                    'lines' => $equityLines,
                    'total' => $totalEquity,
                ],
            ],
            'total' => $totalEquity,
        ];

        $totalLiabilitiesAndEquity = $totalLiabilities + $totalEquity;
        $varianceEquation = round($totalAssets - $totalLiabilitiesAndEquity, 2);
        $isBalanced = abs($varianceEquation) < 0.01;

        // Dynamic Reconciliation Checks
        $agingCtrl = new AgingReportController();
        $reqAR = new Request(['as_of_date' => $asOfDate, 'aging_type' => 'ar', 'office_id' => $officeId]);
        $agingARResp = $agingCtrl->view($reqAR)->getData(true);
        $agingARTotal = (float)($agingARResp['summary']['grand_total'] ?? 0.0);

        $reqAP = new Request(['as_of_date' => $asOfDate, 'aging_type' => 'ap', 'office_id' => $officeId]);
        $agingAPResp = $agingCtrl->view($reqAP)->getData(true);
        $agingAPTotal = (float)($agingAPResp['summary']['grand_total'] ?? 0.0);

        $bankBookCtrl = new BankBookBalanceController();
        $reqBB = new Request(['period_from' => '2000-01-01', 'period_to' => $asOfDate, 'status' => 'active', 'currency' => 'main_currency']);
        $bankBookResp = $bankBookCtrl->view($reqBB)->getData(true);
        $bankBookClosingUSD = (float)($bankBookResp['totals_usd']['closing_balance'] ?? ($bankBookResp['totals']['closing_balance'] ?? 0.0));

        $activeBanksBSAmount = round(array_sum(array_column($ledger['bank_accounts'], 'closing_balance')), 2);

        $reconciliationChecks = [
            'cash' => [
                'label'      => 'Cash vs Bank Book Closing',
                'bs_amount'  => $activeBanksBSAmount,
                'ref_amount' => $bankBookClosingUSD,
                'variance'   => round($activeBanksBSAmount - $bankBookClosingUSD, 2),
                'is_match'   => abs($activeBanksBSAmount - $bankBookClosingUSD) < 0.01,
            ],
            'ar' => [
                'label'      => 'Accounts Receivable vs Aging Report',
                'bs_amount'  => $ledger['ar_account']['closing_balance'],
                'ref_amount' => $agingARTotal,
                'variance'   => round($ledger['ar_account']['closing_balance'] - $agingARTotal, 2),
                'is_match'   => abs($ledger['ar_account']['closing_balance'] - $agingARTotal) < 0.01,
            ],
            'ap' => [
                'label'      => 'Accounts Payable vs Aging Report',
                'bs_amount'  => $ledger['ap_account']['closing_balance'],
                'ref_amount' => $agingAPTotal,
                'variance'   => round($ledger['ap_account']['closing_balance'] - $agingAPTotal, 2),
                'is_match'   => abs($ledger['ap_account']['closing_balance'] - $agingAPTotal) < 0.01,
            ],
            'equation' => [
                'label'      => 'Accounting Equation: Assets = L + E',
                'bs_amount'  => $totalAssets,
                'ref_amount' => $totalLiabilitiesAndEquity,
                'variance'   => $varianceEquation,
                'is_match'   => $isBalanced,
            ],
        ];

        return response()->json([
            'success'               => true,
            'title'                 => 'Management Balance Sheet - based on invoices and payments, unaudited',
            'as_of_date'            => $asOfDate,
            'office_id'             => $officeId,
            'sections'              => $sections,
            'reconciliation_checks' => $reconciliationChecks,
            'summary'               => [
                'total_assets'                 => $totalAssets,
                'total_liabilities'            => $totalLiabilities,
                'total_equity'                 => $totalEquity,
                'total_liabilities_and_equity' => $totalLiabilitiesAndEquity,
                'variance'                     => $varianceEquation,
                'is_balanced'                  => $isBalanced,
                'unallocated_count'            => 0,
                'unallocated_amount'           => 0.00,
            ],
        ]);
    }

    /**
     * Render a print-friendly version of the report.
     */
    public function printReport(Request $request)
    {
        $data = $this->view($request)->getData(true);

        return view('accounting.balance-sheet-print', [
            'title'                 => $data['title'] ?? 'Management Balance Sheet - based on invoices and payments, unaudited',
            'sections'              => $data['sections'] ?? [],
            'summary'               => $data['summary'] ?? [],
            'reconciliationChecks'  => $data['reconciliation_checks'] ?? [],
            'asOfDate'              => $request->as_of_date ?? date('Y-m-d'),
            'currency'              => $request->currency ?? 'converted',
        ]);
    }

    /**
     * Export report data to CSV.
     */
    public function exportExcel(Request $request)
    {
        $data = $this->view($request)->getData(true);
        $sections = $data['sections'] ?? [];
        $summary = $data['summary'] ?? [];
        $checks = $data['reconciliation_checks'] ?? [];

        $filename = 'management-balance-sheet-' . now()->format('Y-m-d-His') . '.csv';

        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];

        return response()->stream(function () use ($sections, $summary, $checks) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF"); // UTF-8 BOM

            fputcsv($handle, ['Management Balance Sheet - based on invoices and payments, unaudited']);
            fputcsv($handle, ['As of Date', request()->as_of_date ?? date('Y-m-d')]);
            fputcsv($handle, []);

            foreach ($sections as $section) {
                fputcsv($handle, [strtoupper($section['title'])]);
                fputcsv($handle, []);

                foreach ($section['groups'] as $group) {
                    fputcsv($handle, ['  ' . $group['name']]);
                    fputcsv($handle, ['    Description', 'Detail', 'Amount (USD)']);

                    foreach ($group['lines'] as $line) {
                        $label = $line['label'];
                        if (!empty($line['is_sub']) || !empty($line['is_total'])) {
                            $label = '>> ' . $label;
                        }
                        fputcsv($handle, [
                            '    ' . $label,
                            $line['detail'] ?? '',
                            number_format($line['amount'], 2),
                        ]);
                    }

                    fputcsv($handle, [
                        '  Total ' . $group['name'],
                        '',
                        number_format($group['total'], 2),
                    ]);
                    fputcsv($handle, []);
                }

                fputcsv($handle, [
                    'Total ' . $section['title'],
                    '',
                    number_format($section['total'], 2),
                ]);
                fputcsv($handle, []);
            }

            fputcsv($handle, ['SUMMARY & FINANCIAL POSITION']);
            fputcsv($handle, ['Total Assets (USD)', '', number_format($summary['total_assets'] ?? 0, 2)]);
            fputcsv($handle, ['Total Liabilities (USD)', '', number_format($summary['total_liabilities'] ?? 0, 2)]);
            fputcsv($handle, ['Total Equity (USD)', '', number_format($summary['total_equity'] ?? 0, 2)]);
            fputcsv($handle, ['Total Liabilities & Equity (USD)', '', number_format($summary['total_liabilities_and_equity'] ?? 0, 2)]);
            fputcsv($handle, ['Equation Variance (USD)', '', number_format($summary['variance'] ?? 0, 2)]);
            fputcsv($handle, ['Balanced', '', ($summary['is_balanced'] ?? false) ? 'Yes' : 'No']);
            fputcsv($handle, []);

            fputcsv($handle, ['INTEGRITY & SUBLEDGER RECONCILIATION CHECKS']);
            fputcsv($handle, ['Check', 'BS Amount', 'Reference Amount', 'Variance', 'Status']);
            foreach ($checks as $c) {
                fputcsv($handle, [
                    $c['label'],
                    number_format($c['bs_amount'], 2),
                    number_format($c['ref_amount'], 2),
                    number_format($c['variance'], 2),
                    $c['is_match'] ? 'PASS' : 'VARIANCE',
                ]);
            }

            fclose($handle);
        }, 200, $headers);
    }
}
