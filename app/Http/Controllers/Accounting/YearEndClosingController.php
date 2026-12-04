<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\AccountingBlockDate;
use App\Models\YearEndClosing;
use App\Models\AccountingJournal;
use App\Models\JournalEntryLine;
use App\Models\GlAccount;
use App\Models\Office;
use App\Services\AccountingLedgerService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class YearEndClosingController extends Controller
{
    public function index()
    {
        $companyId = $this->getCompanyId();
        $offices = Office::forCurrentTenant($companyId)->where('is_active', true)->orderBy('name')->get();
        $changeLog = YearEndClosing::where('company_id', $companyId)
            ->with(['office', 'creator'])
            ->orderByDesc('created_at')
            ->get();

        $latestAction = YearEndClosing::where('company_id', $companyId)
            ->orderByDesc('id')
            ->first();

        $lastClosing = YearEndClosing::where('company_id', $companyId)
            ->where('action', 'CLOSE')
            ->orderByDesc('fiscal_year')
            ->first();

        $lastCancelled = YearEndClosing::where('company_id', $companyId)
            ->where('action', 'CANCEL')
            ->orderByDesc('fiscal_year')
            ->first();

        $currentYear = (int) date('Y');
        $lastClosedYear = (int) ($lastClosing?->fiscal_year ?? 0);
        $nextYear = $lastClosedYear >= $currentYear ? $lastClosedYear + 1 : ($lastClosedYear > 0 ? $lastClosedYear + 1 : $currentYear);

        $canPerform = $nextYear <= $currentYear;
        $canCancel = $latestAction && $latestAction->action === 'CLOSE';

        $performYear = $canPerform ? $nextYear : $currentYear;
        $cancelYear = $canCancel ? $latestAction->fiscal_year : null;
        $closingDate = $cancelYear ? date('Y-m-d', strtotime("{$cancelYear}-12-31")) : date('Y-m-d', strtotime("{$performYear}-12-31"));

        return view('accounting.year-end-closing', compact(
            'offices', 'changeLog', 'lastClosing', 'lastCancelled',
            'canPerform', 'canCancel', 'performYear', 'cancelYear', 'closingDate', 'currentYear'
        ));
    }

    public function status(Request $request)
    {
        $companyId = $this->getCompanyId();
        $latestAction = YearEndClosing::where('company_id', $companyId)
            ->orderByDesc('id')
            ->first();

        $lastClosing = YearEndClosing::where('company_id', $companyId)
            ->where('action', 'CLOSE')
            ->orderByDesc('fiscal_year')
            ->first();

        $currentYear = (int) date('Y');
        $lastClosedYear = (int) ($lastClosing?->fiscal_year ?? 0);
        $nextYear = $lastClosedYear >= $currentYear ? $lastClosedYear + 1 : ($lastClosedYear > 0 ? $lastClosedYear + 1 : $currentYear);

        $canPerform = $nextYear <= $currentYear;
        $canCancel = $latestAction && $latestAction->action === 'CLOSE';

        $performYear = $canPerform ? $nextYear : $currentYear;
        $cancelYear = $canCancel ? $latestAction->fiscal_year : null;

        return response()->json([
            'success' => true,
            'can_perform' => $canPerform,
            'can_cancel' => $canCancel,
            'perform_year' => $performYear,
            'cancel_year' => $cancelYear,
            'last_closed_year' => $lastClosedYear,
            'has_closings' => YearEndClosing::where('company_id', $companyId)->where('action', 'CLOSE')->exists(),
        ]);
    }

    public function checkUncleared(Request $request)
    {
        $request->validate([
            'fiscal_year' => 'required|integer|min:2000|max:2100',
        ]);

        $companyId = $this->getCompanyId();
        $year = (int) $request->fiscal_year;
        $startDate = "{$year}-01-01";
        $endDate = "{$year}-12-31";

        $unclearedPayments = DB::table('payments')
            ->leftJoin('trade_partners', 'payments.trade_partner_id', '=', 'trade_partners.id')
            ->leftJoin('offices', 'payments.office_id', '=', 'offices.id')
            ->where('payments.company_id', $companyId)
            ->where('payments.payment_date', '>=', $startDate)
            ->where('payments.payment_date', '<=', $endDate)
            ->whereNull('payments.clear_date')
            ->whereNull('payments.void_date')
            ->select(
                'payments.id',
                'payments.type as payment_type',
                'payments.payment_date as post_date',
                'trade_partners.name as vendor',
                'payments.check_no',
                'payments.bank_name',
                'payments.amount as paid_amount',
                'payments.clear_date as clear_deposit_date'
            )
            ->get();

        return response()->json([
            'success' => true,
            'uncleared_count' => $unclearedPayments->count(),
            'uncleared_payments' => $unclearedPayments,
        ]);
    }

    public function perform(Request $request)
    {
        $request->validate([
            'fiscal_year' => 'required|integer|min:2000|max:2100',
            'force' => 'nullable|boolean',
        ]);

        $companyId = $this->getCompanyId();
        $year = (int) $request->fiscal_year;
        $closingDate = "{$year}-12-31";
        $startDate = "{$year}-01-01";
        $endDate = "{$year}-12-31";

        // 1. Respect AccountingBlockDate
        if (AccountingBlockDate::isDateBlocked($closingDate, null, $companyId)) {
            return response()->json([
                'success' => false,
                'message' => "Accounting transactions for {$closingDate} are locked by Accounting Block Date policy.",
            ], 422);
        }

        // 2. Block closing a year twice
        $latestClosing = YearEndClosing::where('company_id', $companyId)
            ->where('fiscal_year', $year)
            ->orderByDesc('id')
            ->first();

        if ($latestClosing && $latestClosing->action === 'CLOSE') {
            return response()->json([
                'success' => false,
                'message' => "Fiscal year {$year} is already closed.",
            ], 422);
        }

        // 3. Block closing if an earlier year with posted activity is not closed
        $priorYears = $this->getYearsWithActivityBefore($companyId, $year);
        foreach ($priorYears as $priorYear) {
            $priorClosing = YearEndClosing::where('company_id', $companyId)
                ->where('fiscal_year', $priorYear)
                ->orderByDesc('id')
                ->first();

            if (!$priorClosing || $priorClosing->action !== 'CLOSE') {
                return response()->json([
                    'success' => false,
                    'message' => "Cannot close year {$year}: prior fiscal year {$priorYear} has posted transactions and has not been closed.",
                ], 422);
            }
        }

        // 4. Check uncleared payments unless forced
        if (!$request->force) {
            $unclearedCount = DB::table('payments')
                ->where('company_id', $companyId)
                ->where('payment_date', '>=', $startDate)
                ->where('payment_date', '<=', $endDate)
                ->whereNull('clear_date')
                ->whereNull('void_date')
                ->count();

            if ($unclearedCount > 0) {
                return response()->json([
                    'success' => false,
                    'has_uncleared' => true,
                    'uncleared_count' => $unclearedCount,
                    'message' => "There are {$unclearedCount} uncleared payment(s). Use force=true to proceed anyway.",
                ]);
            }
        }

        $retainedEarnings = GlAccount::where('code', '30102')->first();
        if (!$retainedEarnings) {
            return response()->json(['success' => false, 'message' => 'Retained Earnings account (30102) not found.'], 422);
        }

        // 5. Compute balances using shared report service (AccountingLedgerService)
        // Pass $ignoreClosing = true to calculate unclosed operating balances for the year
        $ledgerService = app(AccountingLedgerService::class);
        $ledger = $ledgerService->getLedgerBalances($companyId, $endDate, $startDate, null, true);

        $accounts = collect($ledger['accounts']);
        $glCodes = $accounts->pluck('code')->all();
        $glIdMap = GlAccount::whereIn('code', $glCodes)->pluck('id', 'code');

        $totalRevenue = 0.0;
        $totalExpense = 0.0;
        $entriesCreated = 0;

        DB::beginTransaction();

        try {
            // Close Nominal Revenue Accounts (40101..40110)
            $revenueAccounts = $accounts->where('group', 'Revenue');
            foreach ($revenueAccounts as $acc) {
                $balance = (float) ($acc['closing_balance'] ?? 0);
                if (abs($balance) < 0.005) {
                    continue;
                }

                $glId = $glIdMap[$acc['code']] ?? null;
                if (!$glId) continue;

                $entryNo = AccountingJournal::generateEntryNo();
                $entry = AccountingJournal::create([
                    'company_id'  => $companyId,
                    'entry_no'    => $entryNo,
                    'entry_date'  => $closingDate,
                    'description' => "Year-End Closing - {$acc['name']} ({$year})",
                    'remark'      => 'YEAR_END_CLOSING',
                    'entry_type'  => 'CLOSING',
                    'office_id'   => null,
                    'created_by'  => auth()->id(),
                    'status'      => 'POSTED',
                ]);

                if ($balance > 0) {
                    // Normal Revenue (net credit): Dr Revenue to zero out, Cr Retained Earnings
                    JournalEntryLine::create([
                        'journal_entry_id' => $entry->id,
                        'line_no'          => 1,
                        'gl_account_id'    => $glId,
                        'description'      => "Close {$acc['name']}",
                        'local_debit'      => $balance,
                        'local_credit'     => 0,
                    ]);
                    JournalEntryLine::create([
                        'journal_entry_id' => $entry->id,
                        'line_no'          => 2,
                        'gl_account_id'    => $retainedEarnings->id,
                        'description'      => "Transfer Net Profit to Retained Earnings",
                        'local_debit'      => 0,
                        'local_credit'     => $balance,
                    ]);
                    $totalRevenue += $balance;
                } else {
                    // Abnormal Revenue (net debit): Cr Revenue to zero out, Dr Retained Earnings
                    $abs = abs($balance);
                    JournalEntryLine::create([
                        'journal_entry_id' => $entry->id,
                        'line_no'          => 1,
                        'gl_account_id'    => $retainedEarnings->id,
                        'description'      => "Transfer from Retained Earnings",
                        'local_debit'      => $abs,
                        'local_credit'     => 0,
                    ]);
                    JournalEntryLine::create([
                        'journal_entry_id' => $entry->id,
                        'line_no'          => 2,
                        'gl_account_id'    => $glId,
                        'description'      => "Close {$acc['name']}",
                        'local_debit'      => 0,
                        'local_credit'     => $abs,
                    ]);
                    $totalRevenue -= $abs;
                }

                $entriesCreated++;
            }

            // Close Nominal Expense Accounts (50101..50116)
            $expenseAccounts = $accounts->where('group', 'Expenses');
            foreach ($expenseAccounts as $acc) {
                $balance = (float) ($acc['closing_balance'] ?? 0);
                if (abs($balance) < 0.005) {
                    continue;
                }

                $glId = $glIdMap[$acc['code']] ?? null;
                if (!$glId) continue;

                $entryNo = AccountingJournal::generateEntryNo();
                $entry = AccountingJournal::create([
                    'company_id'  => $companyId,
                    'entry_no'    => $entryNo,
                    'entry_date'  => $closingDate,
                    'description' => "Year-End Closing - {$acc['name']} ({$year})",
                    'remark'      => 'YEAR_END_CLOSING',
                    'entry_type'  => 'CLOSING',
                    'office_id'   => null,
                    'created_by'  => auth()->id(),
                    'status'      => 'POSTED',
                ]);

                if ($balance > 0) {
                    // Normal Expense (net debit): Dr Retained Earnings, Cr Expense to zero out
                    JournalEntryLine::create([
                        'journal_entry_id' => $entry->id,
                        'line_no'          => 1,
                        'gl_account_id'    => $retainedEarnings->id,
                        'description'      => "Transfer to Retained Earnings",
                        'local_debit'      => $balance,
                        'local_credit'     => 0,
                    ]);
                    JournalEntryLine::create([
                        'journal_entry_id' => $entry->id,
                        'line_no'          => 2,
                        'gl_account_id'    => $glId,
                        'description'      => "Close {$acc['name']}",
                        'local_debit'      => 0,
                        'local_credit'     => $balance,
                    ]);
                    $totalExpense += $balance;
                } else {
                    // Abnormal Expense (net credit): Dr Expense to zero out, Cr Retained Earnings
                    $abs = abs($balance);
                    JournalEntryLine::create([
                        'journal_entry_id' => $entry->id,
                        'line_no'          => 1,
                        'gl_account_id'    => $glId,
                        'description'      => "Close {$acc['name']}",
                        'local_debit'      => $abs,
                        'local_credit'     => 0,
                    ]);
                    JournalEntryLine::create([
                        'journal_entry_id' => $entry->id,
                        'line_no'          => 2,
                        'gl_account_id'    => $retainedEarnings->id,
                        'description'      => "Transfer from Retained Earnings",
                        'local_debit'      => 0,
                        'local_credit'     => $abs,
                    ]);
                    $totalExpense -= $abs;
                }

                $entriesCreated++;
            }

            YearEndClosing::create([
                'company_id'      => $companyId,
                'fiscal_year'     => $year,
                'closing_date'    => $closingDate,
                'action'          => 'CLOSE',
                'office_id'       => null,
                'created_by'      => auth()->id() ?? 1,
                'summary'         => json_encode([
                    'total_revenue'   => round($totalRevenue, 2),
                    'total_expense'   => round($totalExpense, 2),
                    'net_income'      => round($totalRevenue - $totalExpense, 2),
                    'entries_created' => $entriesCreated,
                ]),
                'entries_created' => $entriesCreated,
            ]);

            DB::commit();

            return response()->json([
                'success'         => true,
                'message'         => "Year-End Closing for {$year} completed. {$entriesCreated} journal entries created.",
                'entries_created' => $entriesCreated,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => \App\Services\SafeError::message($e, 'Year-End Closing failed.')], 500);
        }
    }

    public function cancel(Request $request)
    {
        $request->validate([
            'fiscal_year' => 'required|integer|min:2000|max:2100',
        ]);

        $companyId = $this->getCompanyId();
        $year = (int) $request->fiscal_year;
        $closingDate = "{$year}-12-31";

        // 1. Respect AccountingBlockDate
        if (AccountingBlockDate::isDateBlocked($closingDate, null, $companyId)) {
            return response()->json([
                'success' => false,
                'message' => "Cannot cancel year-end closing: {$closingDate} is locked by Accounting Block Date policy.",
            ], 422);
        }

        // 2. Verify active closing exists
        $lastClose = YearEndClosing::where('company_id', $companyId)
            ->where('fiscal_year', $year)
            ->orderByDesc('id')
            ->first();

        if (!$lastClose || $lastClose->action !== 'CLOSE') {
            return response()->json(['success' => false, 'message' => "No active closing found for year {$year}."], 422);
        }

        // 3. Block cancellation if a subsequent fiscal year remains closed
        $subsequentClosed = YearEndClosing::where('company_id', $companyId)
            ->where('fiscal_year', '>', $year)
            ->where('action', 'CLOSE')
            ->exists();

        if ($subsequentClosed) {
            return response()->json([
                'success' => false,
                'message' => "Cannot cancel closing for {$year} while a subsequent fiscal year remains closed.",
            ], 422);
        }

        DB::beginTransaction();

        try {
            $closingEntries = AccountingJournal::where('company_id', $companyId)
                ->where('entry_type', 'CLOSING')
                ->where('entry_date', $closingDate)
                ->where('status', 'POSTED')
                ->with('lines')
                ->get();

            $reversalsCreated = 0;
            foreach ($closingEntries as $entry) {
                $reversalEntry = AccountingJournal::create([
                    'company_id'  => $entry->company_id,
                    'entry_no'    => AccountingJournal::generateEntryNo(),
                    'entry_date'  => $closingDate,
                    'description' => "Reversal of " . $entry->description,
                    'remark'      => 'YEAR_END_CLOSING_REVERSAL',
                    'entry_type'  => 'REVERSAL',
                    'office_id'   => $entry->office_id,
                    'created_by'  => auth()->id(),
                    'status'      => 'POSTED',
                ]);

                foreach ($entry->lines as $line) {
                    JournalEntryLine::create([
                        'journal_entry_id' => $reversalEntry->id,
                        'line_no'          => $line->line_no,
                        'gl_account_id'    => $line->gl_account_id,
                        'description'      => "Reversal: " . $line->description,
                        'local_debit'      => $line->local_credit,
                        'local_credit'     => $line->local_debit,
                    ]);
                }

                $reversalsCreated++;
            }

            YearEndClosing::create([
                'company_id'      => $companyId,
                'fiscal_year'     => $year,
                'closing_date'    => $closingDate,
                'action'          => 'CANCEL',
                'office_id'       => null,
                'created_by'      => auth()->id() ?? 1,
                'summary'         => json_encode(['reversals_created' => $reversalsCreated]),
                'entries_created' => $reversalsCreated,
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => "Year-End Closing for {$year} has been cancelled. {$reversalsCreated} reversing entries posted.",
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => \App\Services\SafeError::message($e, 'Year-End Closing failed.')], 500);
        }
    }

    public function detail(Request $request, $id)
    {
        $companyId = $this->getCompanyId();
        $closing = YearEndClosing::where('company_id', $companyId)
            ->with(['office', 'creator'])
            ->findOrFail($id);

        $entries = AccountingJournal::where('company_id', $companyId)
            ->whereIn('entry_type', ['CLOSING', 'REVERSAL'])
            ->where('entry_date', $closing->closing_date)
            ->get();

        return response()->json([
            'success' => true,
            'closing' => [
                'id' => $closing->id,
                'fiscal_year' => $closing->fiscal_year,
                'action' => $closing->action,
                'closing_date' => $closing->closing_date?->format('m-d-Y') ?? (string) $closing->closing_date,
                'entries_created' => $closing->entries_created,
                'summary' => json_decode($closing->summary, true),
            ],
            'entries' => $entries->map(fn($e) => [
                'entry_no' => $e->entry_no,
                'description' => $e->description,
                'status' => $e->status,
                'entry_type' => $e->entry_type,
            ]),
        ]);
    }

    /**
     * Find all prior fiscal years that contain posted operational or journal transactions.
     */
    protected function getYearsWithActivityBefore($companyId, int $targetYear): array
    {
        $invYears = DB::table('invoices')
            ->where('company_id', $companyId)
            ->whereNull('deleted_at')
            ->whereNotNull('invoice_date')
            ->selectRaw('DISTINCT YEAR(invoice_date) as yr')
            ->pluck('yr')
            ->all();

        $payYears = DB::table('payments')
            ->where('company_id', $companyId)
            ->whereNull('deleted_at')
            ->whereNull('void_date')
            ->whereNull('cancelled_at')
            ->whereNotNull('payment_date')
            ->selectRaw('DISTINCT YEAR(payment_date) as yr')
            ->pluck('yr')
            ->all();

        $jeYears = DB::table('journal_entries')
            ->where('company_id', $companyId)
            ->whereNull('deleted_at')
            ->where('status', 'POSTED')
            ->whereNotNull('entry_date')
            ->selectRaw('DISTINCT YEAR(entry_date) as yr')
            ->pluck('yr')
            ->all();

        $allYears = array_unique(array_merge($invYears, $payYears, $jeYears));
        sort($allYears);

        return array_values(array_filter($allYears, fn($y) => (int) $y < $targetYear && (int) $y > 1900));
    }
}
