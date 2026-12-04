<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\AccountingPayment;
use App\Models\AccountingJournal;
use App\Models\Currency;
use App\Models\Office;
use App\Models\TradePartner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class GeneralLedgerController extends Controller
{
    /**
     * Show the General Ledger Report page with filter inputs.
     */
    public function index()
    {
        $companyId = $this->getCompanyId();
        $offices = Office::forCurrentTenant($companyId)->where('is_active', true)->orderBy('name')->get();
        $glAccounts = $this->getGLAccounts($companyId);

        return view('accounting.general-ledger', compact('offices', 'glAccounts'));
    }

    /**
     * Get available GL accounts for the filter dropdowns.
     * Strictly uses the 46 official GL Accounts from AccountingAccountMap.
     */
    private function getGLAccounts(?int $companyId = null): array
    {
        $defs = \App\Services\AccountingAccountMap::getOfficialAccountDefinitions();
        $accounts = [];
        foreach ($defs as $code => $d) {
            $accounts[] = [
                'code' => $d['code'],
                'name' => $d['name'],
                'type' => $d['type'],
            ];
        }
        usort($accounts, fn($a, $b) => strcmp($a['code'], $b['code']));
        return $accounts;
    }

    /**
     * Helper to convert foreign currency amount to base USD.
     */
    private function toUSD(float $amount, ?string $currCode, $modelRate = null): float
    {
        return \App\Services\AccountingLedgerService::toUSD($amount, $currCode, $modelRate);
    }

    /**
     * Generate the General Ledger Report data via AJAX.
     */
    public function view(Request $request)
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(300);
        $validator = Validator::make($request->all(), [
            'period_from'  => 'nullable|date',
            'period_to'    => 'nullable|date|after_or_equal:period_from',
            'office_id'    => 'nullable|exists:offices,id',
            'report_type'  => 'nullable|in:summary,detail,trade_partner,ga_expense',
            'gl_from'      => 'nullable|string',
            'gl_to'        => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        $periodFrom = $request->input('period_from', date('Y-01-01'));
        $periodTo   = $request->input('period_to', date('Y-m-d'));
        $officeId   = $request->input('office_id');
        $reportType = $request->input('report_type', 'summary');
        $glFrom     = $request->input('gl_from');
        $glTo       = $request->input('gl_to');
        $companyId  = $this->getCompanyId();

        // Unified calculation source from AccountingLedgerService
        // Opening balances (including Retained Earnings 30102) strictly come from AccountingLedgerService
        $ledger = app(\App\Services\AccountingLedgerService::class)->getLedgerBalances($companyId, $periodTo, $periodFrom, $officeId);
        $ledgerAccountsByCode = collect($ledger['accounts'])->keyBy('code');

        $accounts = [];

        // Build GL accounts list with optional range filter
        $allAccounts = $this->getGLAccounts($companyId);
        if ($glFrom) {
            $allAccounts = array_filter($allAccounts, fn($a) => $a['code'] >= $glFrom);
        }
        if ($glTo) {
            $allAccounts = array_filter($allAccounts, fn($a) => $a['code'] <= $glTo);
        }

        foreach ($allAccounts as $glAccount) {
            $code = $glAccount['code'];
            $name = $glAccount['name'];
            $type = $glAccount['type'] ?? 'debit';
            $ledgerAcc = $ledgerAccountsByCode->get($code);

            $opVal = $ledgerAcc ? (float) $ledgerAcc['opening_balance'] : 0.0;
            $clVal = $ledgerAcc ? (float) $ledgerAcc['closing_balance'] : 0.0;
            $totalDebit = $ledgerAcc ? (float) $ledgerAcc['debit'] : 0.0;
            $totalCredit = $ledgerAcc ? (float) $ledgerAcc['credit'] : 0.0;

            // Get transactions in period for audit detail
            $transactions = $this->getTransactions($code, $periodFrom, $periodTo, $officeId, $companyId, $reportType, $opVal, $type);

            $isDeb = ($type === 'debit');

            $openingDebit  = $isDeb ? max(0.0, $opVal) : max(0.0, -$opVal);
            $openingCredit = $isDeb ? max(0.0, -$opVal) : max(0.0, $opVal);
            $closingDebit  = $isDeb ? max(0.0, $clVal) : max(0.0, -$clVal);
            $closingCredit = $isDeb ? max(0.0, -$clVal) : max(0.0, $clVal);

            $openingType = $isDeb ? ($opVal >= 0 ? 'Dr' : 'Cr') : ($opVal >= 0 ? 'Cr' : 'Dr');
            $closingType = $isDeb ? ($clVal >= 0 ? 'Dr' : 'Cr') : ($clVal >= 0 ? 'Cr' : 'Dr');

            // Abnormal balance detection
            $contraAccounts = ['20302', '20301'];
            $isAbnormal = (!in_array($code, $contraAccounts) && $clVal < -0.001);
            $abnormalLabel = $isAbnormal
                ? ($isDeb ? 'Abnormal Credit Balance (Negative Asset/Expense)' : 'Abnormal Debit Balance (Overpaid/Deficit)')
                : null;

            $accounts[] = [
                'code'            => $code,
                'name'            => $name,
                'type'            => $type,
                'opening_balance' => round($opVal, 2),
                'closing_balance' => round($clVal, 2),
                'debit'           => round($totalDebit, 2),
                'credit'          => round($totalCredit, 2),
                'opening_debit'   => round($openingDebit, 2),
                'opening_credit'  => round($openingCredit, 2),
                'opening_type'    => $openingType,
                'total_debit'     => round($totalDebit, 2),
                'total_credit'    => round($totalCredit, 2),
                'closing_debit'   => round($closingDebit, 2),
                'closing_credit'  => round($closingCredit, 2),
                'closing_type'    => $closingType,
                'is_abnormal'     => $isAbnormal,
                'abnormal_label'  => $abnormalLabel,
                'transaction_count' => count($transactions),
                'transactions'    => $transactions,
            ];
        }

        // Pagination (applied after building the full accounts array)
        $perPage = (int) $request->input('per_page', 50);
        $page = (int) $request->input('page', 1);
        $total = count($accounts);
        $slice = array_slice($accounts, ($page - 1) * $perPage, $perPage);
        $paginated = new \Illuminate\Pagination\LengthAwarePaginator(
            $slice,
            $total,
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );
        $accounts = $paginated->items();
        $pagination = [
            'current_page' => $paginated->currentPage(),
            'per_page' => $paginated->perPage(),
            'total' => $paginated->total(),
            'last_page' => $paginated->lastPage(),
        ];

        // Grand totals from unified ledger service
        $grandTotalDebit    = $ledger['total_debits'];
        $grandTotalCredit   = $ledger['total_credits'];
        $totalOpeningDebit  = $ledger['total_opening_debits'];
        $totalOpeningCredit = $ledger['total_opening_credits'];
        $totalClosingDebit  = $ledger['total_closing_debits'];
        $totalClosingCredit = $ledger['total_closing_credits'];

        // Strict 3-Way Independent Audit Validations
        $openingBalanced = abs($totalOpeningDebit - $totalOpeningCredit) < 0.01;
        $periodBalanced  = abs($grandTotalDebit - $grandTotalCredit) < 0.01;
        $closingBalanced = abs($totalClosingDebit - $totalClosingCredit) < 0.01;
        $isBalanced      = ($openingBalanced && $periodBalanced && $closingBalanced);

        $openingVariance = round(abs($totalOpeningDebit - $totalOpeningCredit), 2);
        $periodVariance  = round(abs($grandTotalDebit - $grandTotalCredit), 2);
        $closingVariance = round(abs($totalClosingDebit - $totalClosingCredit), 2);

        return response()->json([
            'success'     => true,
            'period_from' => $periodFrom,
            'period_to'   => $periodTo,
            'office_id'   => $officeId,
            'report_type' => $reportType,
            'accounts'    => $accounts,
            'pagination'  => $pagination,
            'summary'     => [
                'grand_total_debit'    => $grandTotalDebit,
                'grand_total_credit'   => $grandTotalCredit,
                'total_opening_debit'  => $totalOpeningDebit,
                'total_opening_credit' => $totalOpeningCredit,
                'total_closing_debit'  => $totalClosingDebit,
                'total_closing_credit' => $totalClosingCredit,
                'grand_opening'        => $totalOpeningDebit,
                'grand_closing'        => $totalClosingDebit,
                'opening_balanced'     => $openingBalanced,
                'period_balanced'      => $periodBalanced,
                'closing_balanced'     => $closingBalanced,
                'is_balanced'          => $isBalanced,
                'audit_status'         => $isBalanced ? 'BALANCED' : 'UNBALANCED',
                'opening_variance'     => $openingVariance,
                'period_variance'      => $periodVariance,
                'closing_variance'     => $closingVariance,
                'account_count'        => $total,
                'total_transactions'   => array_sum(array_column($accounts, 'transaction_count')),
            ],
        ]);
    }

    /**
     * Calculate opening balance for an account before the period start.
     */
    private function calculateOpeningBalance(string $glCode, string $periodFrom, ?int $officeId, int $companyId, float $priorNetIncome = 0.0): float
    {
        switch ($glCode) {
            case '1000':
            case '10201': // Cash on Hand
            case '10202': // Cash in Bank Local
            case '10203': // Cash in Bank Foreign
                $banks = DB::table('banks')
                    ->where('company_id', $companyId)
                    ->where('is_active', 1)
                    ->get();
                $initialCash = $banks->sum(fn($b) => $this->toUSD((float) $b->initial_amount, $b->currency));

                $priorRec = AccountingPayment::where('company_id', $companyId)
                    ->where('type', 'RECEIVED')
                    ->where('payment_date', '<', $periodFrom)
                    ->whereNull('void_date')
                    ->whereNull('cancelled_at')
                    ->when($officeId, fn($q) => $q->where('office_id', $officeId))
                    ->get()
                    ->sum(fn($p) => $this->toUSD((float) $p->amount, $p->currency?->code, $p->exchange_rate));

                $priorPay = AccountingPayment::where('company_id', $companyId)
                    ->where('type', 'MADE')
                    ->where('payment_date', '<', $periodFrom)
                    ->whereNull('void_date')
                    ->whereNull('cancelled_at')
                    ->when($officeId, fn($q) => $q->where('office_id', $officeId))
                    ->get()
                    ->sum(fn($p) => $this->toUSD((float) $p->amount, $p->currency?->code, $p->exchange_rate));

                return $initialCash + $priorRec - $priorPay;

            case '1200':
            case '10102': // Accounts Receivable (Asset: Debit normal)
                $arPrior = Invoice::reportable()
                    ->where('company_id', $companyId)
                    ->where('type', 'AR')
                    ->where('invoice_date', '<', $periodFrom)
                    ->when($officeId, fn($q) => $q->where('office_id', $officeId))
                    ->get()
                    ->sum(fn($i) => ($i->document_type === 'CN' ? -1 : 1) * $this->toUSD((float) $i->total_amount, $i->currency?->code, $i->exchange_rate));

                $arRecPrior = AccountingPayment::where('company_id', $companyId)
                    ->where('type', 'RECEIVED')
                    ->where('payment_date', '<', $periodFrom)
                    ->whereNull('void_date')
                    ->whereNull('cancelled_at')
                    ->when($officeId, fn($q) => $q->where('office_id', $officeId))
                    ->with('currency')
                    ->get()
                    ->sum(fn($p) => $this->toUSD((float) $p->amount, $p->currency?->code, $p->exchange_rate)
                        + $this->toUSD((float) ($p->tds_tax ?? 0), $p->currency?->code, $p->exchange_rate)
                        + $this->toUSD((float) ($p->discount ?? 0), $p->currency?->code, $p->exchange_rate));

                return $arPrior - $arRecPrior;

            case '1300':
            case '10101': // Withholding Tax / TDS Receivable (Asset: Debit normal)
                return (float) AccountingPayment::where('company_id', $companyId)
                    ->where('type', 'RECEIVED')
                    ->where('payment_date', '<', $periodFrom)
                    ->whereNull('void_date')
                    ->whereNull('cancelled_at')
                    ->when($officeId, fn($q) => $q->where('office_id', $officeId))
                    ->with('currency')
                    ->get()
                    ->sum(fn($p) => $this->toUSD((float) ($p->tds_tax ?? 0), $p->currency?->code, $p->exchange_rate));

            case '2000':
            case '20101': // Accounts Payable (Liability: Credit normal)
                $apPrior = Invoice::reportable()
                    ->where('company_id', $companyId)
                    ->where('type', 'AP')
                    ->where('invoice_date', '<', $periodFrom)
                    ->when($officeId, fn($q) => $q->where('office_id', $officeId))
                    ->get()
                    ->sum(fn($i) => (in_array(strtoupper($i->document_type ?? ''), ['DN', 'CN']) ? -1 : 1) * $this->toUSD((float) $i->total_amount, $i->currency?->code, $i->exchange_rate));

                $apPayPrior = AccountingPayment::where('company_id', $companyId)
                    ->where('type', 'MADE')
                    ->where('payment_date', '<', $periodFrom)
                    ->whereNull('void_date')
                    ->whereNull('cancelled_at')
                    ->when($officeId, fn($q) => $q->where('office_id', $officeId))
                    ->with('currency')
                    ->get()
                    ->sum(fn($p) => $this->toUSD((float) $p->amount, $p->currency?->code, $p->exchange_rate)
                        + $this->toUSD((float) ($p->tds_tax ?? 0), $p->currency?->code, $p->exchange_rate)
                        + $this->toUSD((float) ($p->discount ?? 0), $p->currency?->code, $p->exchange_rate));

                return $apPrior - $apPayPrior;

            case '2100':
            case '20301': // Withholding Tax / TDS Payable (Liability: Credit normal)
                return (float) AccountingPayment::where('company_id', $companyId)
                    ->where('type', 'MADE')
                    ->where('payment_date', '<', $periodFrom)
                    ->whereNull('void_date')
                    ->whereNull('cancelled_at')
                    ->when($officeId, fn($q) => $q->where('office_id', $officeId))
                    ->with('currency')
                    ->get()
                    ->sum(fn($p) => $this->toUSD((float) ($p->tds_tax ?? 0), $p->currency?->code, $p->exchange_rate));

            case '20302': // VAT Payable
                return 0.0;

            case '3000':
            case '30101': // Owner's Capital / Opening Equity (Equity: Credit normal)
                $banks = DB::table('banks')
                    ->where('company_id', $companyId)
                    ->where('is_active', 1)
                    ->get();
                return (float) $banks->sum(fn($b) => $this->toUSD((float) $b->initial_amount, $b->currency));

            case '3100':
            case '30102': // Retained Earnings (Prior Periods) - Equity (Credit normal)
                return (float) $priorNetIncome;

            case '4000':
            case '4900':
            case '40101': case '40102': case '40103': case '40104': case '40105':
            case '40106': case '40107': case '40108': case '40109': case '40110':
            case '5000':
            case '5900':
            case '50101': case '50102': case '50103': case '50104': case '50105':
            case '50106': case '50107': case '50108': case '50109': case '50110':
            case '50111': case '50112': case '50113': case '50114': case '50115': case '50116':
                return 0.0;

            default:
                // Check if this is a custom GL account from journal entries (gl_accounts first, then scoped legacy gl_codes)
                $glAccIds = DB::table('gl_accounts')->where('code', $glCode)->pluck('id')->all();
                $allGlIds = !empty($glAccIds)
                    ? $glAccIds
                    : DB::table('gl_codes')->where('gl_code', $glCode)->where('company_id', $companyId)->pluck('id')->all();

                if (!empty($allGlIds)) {
                    $priorLines = DB::table('journal_entry_lines')
                        ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
                        ->where('journal_entries.company_id', $companyId)
                        ->whereIn('journal_entry_lines.gl_account_id', $allGlIds)
                        ->whereNull('journal_entries.deleted_at')
                        ->where('journal_entries.status', '=', 'POSTED')
                        ->where('journal_entries.entry_date', '<', $periodFrom)
                        ->when($officeId, fn($q) => $q->where('journal_entries.office_id', $officeId))
                        ->get();
                    $dr = (float) $priorLines->sum('local_debit');
                    $cr = (float) $priorLines->sum('local_credit');
                    return $dr - $cr;
                }
                return 0.0;
        }
    }

    /**
     * Get transactions for an account within the period and compute running balance.
     */
    private function getTransactions(
        string $glCode,
        string $periodFrom,
        string $periodTo,
        ?int $officeId,
        int $companyId,
        string $reportType,
        float $openingBalance,
        string $accountType
    ): array {
        $transactions = [];

        switch ($glCode) {
            case '1000':
            case '10201': // Cash on Hand
            case '10202': // Cash in Bank Local
            case '10203': // Cash in Bank Foreign
                $receipts = AccountingPayment::where('company_id', $companyId)
                    ->where('type', 'RECEIVED')
                    ->whereBetween('payment_date', [$periodFrom, $periodTo])
                    ->whereNull('void_date')
                    ->whereNull('cancelled_at')
                    ->when($officeId, fn($q) => $q->where('office_id', $officeId))
                    ->with(['tradePartner', 'invoice', 'currency'])
                    ->get();

                foreach ($receipts as $p) {
                    $amt = $this->toUSD((float) $p->amount, $p->currency?->code, $p->exchange_rate);
                    $transactions[] = [
                        'date'        => $p->payment_date?->format('Y-m-d') ?? '',
                        'reference'   => $p->payment_no ?? '',
                        'description' => 'Cash Receipt from ' . ($p->tradePartner?->name ?? 'N/A') . ($p->bank_name ? " [{$p->bank_name}]" : ''),
                        'debit'       => $amt,
                        'credit'      => 0.0,
                        'partner'     => $p->tradePartner?->name ?? '',
                        'invoice_no'  => $p->invoice?->invoice_no ?? '',
                        'method'      => $p->payment_method ?? '',
                    ];
                }

                $payments = AccountingPayment::where('company_id', $companyId)
                    ->where('type', 'MADE')
                    ->whereBetween('payment_date', [$periodFrom, $periodTo])
                    ->whereNull('void_date')
                    ->whereNull('cancelled_at')
                    ->when($officeId, fn($q) => $q->where('office_id', $officeId))
                    ->with(['tradePartner', 'invoice', 'currency'])
                    ->get();

                foreach ($payments as $p) {
                    $amt = $this->toUSD((float) $p->amount, $p->currency?->code, $p->exchange_rate);
                    $transactions[] = [
                        'date'        => $p->payment_date?->format('Y-m-d') ?? '',
                        'reference'   => $p->payment_no ?? '',
                        'description' => 'Cash Disbursement to ' . ($p->tradePartner?->name ?? 'N/A') . ($p->bank_name ? " [{$p->bank_name}]" : ''),
                        'debit'       => 0.0,
                        'credit'      => $amt,
                        'partner'     => $p->tradePartner?->name ?? '',
                        'invoice_no'  => $p->invoice?->invoice_no ?? '',
                        'method'      => $p->payment_method ?? '',
                    ];
                }
                break;

            case '1200':
            case '10102': // AR - show AR invoices (Debit) and payments received (Credit)
                $invoices = Invoice::reportable()
                    ->where('company_id', $companyId)
                    ->where('type', 'AR')
                    ->whereBetween('invoice_date', [$periodFrom, $periodTo])
                    ->when($officeId, fn($q) => $q->where('office_id', $officeId))
                    ->with(['billTo', 'currency'])
                    ->get();

                foreach ($invoices as $inv) {
                    $isCN = strtoupper($inv->document_type ?? '') === 'CN';
                    $amt = $this->toUSD((float) $inv->total_amount, $inv->currency?->code, $inv->exchange_rate);
                    $transactions[] = [
                        'date'        => $inv->invoice_date?->format('Y-m-d') ?? '',
                        'reference'   => $inv->invoice_no ?? '',
                        'description' => ($isCN ? 'Credit Note - ' : 'Invoice Billed - ') . ($inv->billTo?->name ?? 'N/A'),
                        'debit'       => $isCN ? 0.0 : $amt,
                        'credit'      => $isCN ? $amt : 0.0,
                        'partner'     => $inv->billTo?->name ?? '',
                        'invoice_no'  => $inv->invoice_no ?? '',
                        'method'      => '',
                    ];
                }

                $arPayments = AccountingPayment::where('company_id', $companyId)
                    ->where('type', 'RECEIVED')
                    ->whereBetween('payment_date', [$periodFrom, $periodTo])
                    ->whereNull('void_date')
                    ->whereNull('cancelled_at')
                    ->when($officeId, fn($q) => $q->where('office_id', $officeId))
                    ->with(['tradePartner', 'currency'])
                    ->get();

                foreach ($arPayments as $p) {
                    $curr = $p->currency?->code;
                    $amt = $this->toUSD((float) $p->amount, $curr, $p->exchange_rate)
                        + $this->toUSD((float) ($p->tds_tax ?? 0), $curr, $p->exchange_rate)
                        + $this->toUSD((float) ($p->discount ?? 0), $curr, $p->exchange_rate);
                    if ($amt <= 0.001) continue;
                    $transactions[] = [
                        'date'        => $p->payment_date?->format('Y-m-d') ?? '',
                        'reference'   => $p->payment_no ?? '',
                        'description' => 'Customer Settlement (Cash+TDS+Disc) - ' . ($p->tradePartner?->name ?? 'N/A'),
                        'debit'       => 0.0,
                        'credit'      => $amt,
                        'partner'     => $p->tradePartner?->name ?? '',
                        'invoice_no'  => '',
                        'method'      => $p->payment_method ?? '',
                    ];
                }
                break;

            case '1300':
            case '10101': // TDS Receivable / Recoverable Input Tax
                $tdsRecPayments = AccountingPayment::where('company_id', $companyId)
                    ->where('type', 'RECEIVED')
                    ->where('tds_tax', '>', 0)
                    ->whereBetween('payment_date', [$periodFrom, $periodTo])
                    ->whereNull('void_date')
                    ->whereNull('cancelled_at')
                    ->when($officeId, fn($q) => $q->where('office_id', $officeId))
                    ->with(['tradePartner', 'invoice', 'currency'])
                    ->get();

                foreach ($tdsRecPayments as $p) {
                    $amt = $this->toUSD((float) $p->tds_tax, $p->currency?->code, $p->exchange_rate);
                    if ($amt <= 0.001) continue;
                    $transactions[] = [
                        'date'        => $p->payment_date?->format('Y-m-d') ?? '',
                        'reference'   => $p->payment_no ?? '',
                        'description' => 'TDS Withheld by ' . ($p->tradePartner?->name ?? 'N/A'),
                        'debit'       => $amt,
                        'credit'      => 0.0,
                        'partner'     => $p->tradePartner?->name ?? '',
                        'invoice_no'  => $p->invoice?->invoice_no ?? '',
                        'method'      => $p->payment_method ?? '',
                    ];
                }
                break;

            case '2000':
            case '20101': // AP - show AP invoices (Credit) and payments made (Debit)
                $invoices = Invoice::reportable()
                    ->where('company_id', $companyId)
                    ->where('type', 'AP')
                    ->whereBetween('invoice_date', [$periodFrom, $periodTo])
                    ->when($officeId, fn($q) => $q->where('office_id', $officeId))
                    ->with(['billTo', 'currency'])
                    ->get();

                foreach ($invoices as $inv) {
                    $isDN = in_array(strtoupper($inv->document_type ?? ''), ['DN', 'CN']);
                    $amt = $this->toUSD((float) $inv->total_amount, $inv->currency?->code, $inv->exchange_rate);
                    $transactions[] = [
                        'date'        => $inv->invoice_date?->format('Y-m-d') ?? '',
                        'reference'   => $inv->invoice_no ?? '',
                        'description' => ($isDN ? 'Debit/Credit Note - ' : 'Payable Billed - ') . ($inv->billTo?->name ?? 'N/A'),
                        'debit'       => $isDN ? $amt : 0.0,
                        'credit'      => $isDN ? 0.0 : $amt,
                        'partner'     => $inv->billTo?->name ?? '',
                        'invoice_no'  => $inv->invoice_no ?? '',
                        'method'      => '',
                    ];
                }

                $apPayments = AccountingPayment::where('company_id', $companyId)
                    ->where('type', 'MADE')
                    ->whereBetween('payment_date', [$periodFrom, $periodTo])
                    ->whereNull('void_date')
                    ->whereNull('cancelled_at')
                    ->when($officeId, fn($q) => $q->where('office_id', $officeId))
                    ->with(['tradePartner', 'currency'])
                    ->get();

                foreach ($apPayments as $p) {
                    $curr = $p->currency?->code;
                    $amt = $this->toUSD((float) $p->amount, $curr, $p->exchange_rate)
                        + $this->toUSD((float) ($p->tds_tax ?? 0), $curr, $p->exchange_rate)
                        + $this->toUSD((float) ($p->discount ?? 0), $curr, $p->exchange_rate);
                    if ($amt <= 0.001) continue;
                    $transactions[] = [
                        'date'        => $p->payment_date?->format('Y-m-d') ?? '',
                        'reference'   => $p->payment_no ?? '',
                        'description' => 'Vendor Settlement (Cash+TDS+Disc) - ' . ($p->tradePartner?->name ?? 'N/A'),
                        'debit'       => $amt,
                        'credit'      => 0.0,
                        'partner'     => $p->tradePartner?->name ?? '',
                        'invoice_no'  => '',
                        'method'      => $p->payment_method ?? '',
                    ];
                }
                break;

            case '2100':
            case '20301': // TDS Payable
                $tdsPayPayments = AccountingPayment::where('company_id', $companyId)
                    ->where('type', 'MADE')
                    ->where('tds_tax', '>', 0)
                    ->whereBetween('payment_date', [$periodFrom, $periodTo])
                    ->whereNull('void_date')
                    ->whereNull('cancelled_at')
                    ->when($officeId, fn($q) => $q->where('office_id', $officeId))
                    ->with(['tradePartner', 'invoice', 'currency'])
                    ->get();

                foreach ($tdsPayPayments as $p) {
                    $amt = $this->toUSD((float) $p->tds_tax, $p->currency?->code, $p->exchange_rate);
                    if ($amt <= 0.001) continue;
                    $transactions[] = [
                        'date'        => $p->payment_date?->format('Y-m-d') ?? '',
                        'reference'   => $p->payment_no ?? '',
                        'description' => 'TDS Payable on Payment to ' . ($p->tradePartner?->name ?? 'N/A'),
                        'debit'       => 0.0,
                        'credit'      => $amt,
                        'partner'     => $p->tradePartner?->name ?? '',
                        'invoice_no'  => $p->invoice?->invoice_no ?? '',
                        'method'      => $p->payment_method ?? '',
                    ];
                }
                break;

            case '20302': // VAT Payable (Output Tax)
                $vatInvoices = Invoice::reportable()
                    ->where('company_id', $companyId)
                    ->where('type', 'AR')
                    ->where('tax_total', '>', 0)
                    ->whereBetween('invoice_date', [$periodFrom, $periodTo])
                    ->when($officeId, fn($q) => $q->where('office_id', $officeId))
                    ->with(['billTo', 'currency'])
                    ->get();

                foreach ($vatInvoices as $inv) {
                    $isCN = strtoupper($inv->document_type ?? '') === 'CN';
                    $taxUSD = $this->toUSD((float) $inv->tax_total, $inv->currency?->code, $inv->exchange_rate);
                    $transactions[] = [
                        'date'        => $inv->invoice_date?->format('Y-m-d') ?? '',
                        'reference'   => $inv->invoice_no ?? '',
                        'description' => ($isCN ? 'VAT Reversal (CN) - ' : 'VAT Output Tax - ') . ($inv->billTo?->name ?? 'N/A'),
                        'debit'       => $isCN ? $taxUSD : 0.0,
                        'credit'      => $isCN ? 0.0 : $taxUSD,
                        'partner'     => $inv->billTo?->name ?? '',
                        'invoice_no'  => $inv->invoice_no ?? '',
                        'method'      => '',
                    ];
                }
                break;

            case '4900': // Sales Discounts Allowed
                $discRecPayments = AccountingPayment::where('company_id', $companyId)
                    ->where('type', 'RECEIVED')
                    ->where('discount', '>', 0)
                    ->whereBetween('payment_date', [$periodFrom, $periodTo])
                    ->whereNull('void_date')
                    ->whereNull('cancelled_at')
                    ->when($officeId, fn($q) => $q->where('office_id', $officeId))
                    ->with(['tradePartner', 'invoice', 'currency'])
                    ->get();

                foreach ($discRecPayments as $p) {
                    $amt = $this->toUSD((float) $p->discount, $p->currency?->code, $p->exchange_rate);
                    if ($amt <= 0.001) continue;
                    $transactions[] = [
                        'date'        => $p->payment_date?->format('Y-m-d') ?? '',
                        'reference'   => $p->payment_no ?? '',
                        'description' => 'Sales Discount Allowed - ' . ($p->tradePartner?->name ?? 'N/A'),
                        'debit'       => $amt,
                        'credit'      => 0.0,
                        'partner'     => $p->tradePartner?->name ?? '',
                        'invoice_no'  => $p->invoice?->invoice_no ?? '',
                        'method'      => $p->payment_method ?? '',
                    ];
                }
                break;

            case '5900': // Purchase Discounts Earned
                $discPayPayments = AccountingPayment::where('company_id', $companyId)
                    ->where('type', 'MADE')
                    ->where('discount', '>', 0)
                    ->whereBetween('payment_date', [$periodFrom, $periodTo])
                    ->whereNull('void_date')
                    ->whereNull('cancelled_at')
                    ->when($officeId, fn($q) => $q->where('office_id', $officeId))
                    ->with(['tradePartner', 'invoice', 'currency'])
                    ->get();

                foreach ($discPayPayments as $p) {
                    $amt = $this->toUSD((float) $p->discount, $p->currency?->code, $p->exchange_rate);
                    if ($amt <= 0.001) continue;
                    $transactions[] = [
                        'date'        => $p->payment_date?->format('Y-m-d') ?? '',
                        'reference'   => $p->payment_no ?? '',
                        'description' => 'Purchase Discount Earned - ' . ($p->tradePartner?->name ?? 'N/A'),
                        'debit'       => 0.0,
                        'credit'      => $amt,
                        'partner'     => $p->tradePartner?->name ?? '',
                        'invoice_no'  => $p->invoice?->invoice_no ?? '',
                        'method'      => $p->payment_method ?? '',
                    ];
                }
                break;

            case '4000':
            case '40101': case '40102': case '40103': case '40104': case '40105':
            case '40106': case '40107': case '40108': case '40109': case '40110':
                $invoices = Invoice::reportable()
                    ->where('company_id', $companyId)
                    ->where('type', 'AR')
                    ->whereBetween('invoice_date', [$periodFrom, $periodTo])
                    ->when($officeId, fn($q) => $q->where('office_id', $officeId))
                    ->with(['billTo', 'currency'])
                    ->get();

                foreach ($invoices as $inv) {
                    $isCN = strtoupper($inv->document_type ?? '') === 'CN';
                    $taxTotal = (float)($inv->tax_total ?? 0);
                    $subtotal = ($taxTotal > 0) ? max(0.0, (float)$inv->total_amount - min($taxTotal, abs((float)$inv->total_amount))) : (float)$inv->total_amount;
                    $amt = $this->toUSD($subtotal, $inv->currency?->code, $inv->exchange_rate);
                    $transactions[] = [
                        'date'        => $inv->invoice_date?->format('Y-m-d') ?? '',
                        'reference'   => $inv->invoice_no ?? '',
                        'description' => ($isCN ? 'Credit Note (Contra-Revenue) - ' : 'Operating Revenue - ') . ($inv->billTo?->name ?? 'N/A'),
                        'debit'       => $isCN ? $amt : 0.0,
                        'credit'      => $isCN ? 0.0 : $amt,
                        'partner'     => $inv->billTo?->name ?? '',
                        'invoice_no'  => $inv->invoice_no ?? '',
                        'method'      => '',
                    ];
                }
                break;

            case '5000':
            case '50101': case '50102': case '50103': case '50104': case '50105':
            case '50106': case '50107': case '50108': case '50109': case '50110':
            case '50111': case '50112': case '50113': case '50114': case '50115': case '50116':
                $invoices = Invoice::reportable()
                    ->where('company_id', $companyId)
                    ->where('type', 'AP')
                    ->whereBetween('invoice_date', [$periodFrom, $periodTo])
                    ->when($officeId, fn($q) => $q->where('office_id', $officeId))
                    ->with(['billTo', 'currency'])
                    ->get();

                foreach ($invoices as $inv) {
                    $isCostReduction = in_array(strtoupper($inv->document_type ?? ''), ['DN', 'CN']);
                    $taxTotal = (float)($inv->tax_total ?? 0);
                    $subtotal = ($taxTotal > 0) ? max(0.0, (float)$inv->total_amount - min($taxTotal, abs((float)$inv->total_amount))) : (float)$inv->total_amount;
                    $amt = $this->toUSD($subtotal, $inv->currency?->code, $inv->exchange_rate);
                    $transactions[] = [
                        'date'        => $inv->invoice_date?->format('Y-m-d') ?? '',
                        'reference'   => $inv->invoice_no ?? '',
                        'description' => ($isCostReduction ? 'Debit/Credit Note (Expense Recovery) - ' : 'Operating Expense - ') . ($inv->billTo?->name ?? 'N/A'),
                        'debit'       => $isCostReduction ? 0.0 : $amt,
                        'credit'      => $isCostReduction ? $amt : 0.0,
                        'partner'     => $inv->billTo?->name ?? '',
                        'invoice_no'  => $inv->invoice_no ?? '',
                        'method'      => '',
                    ];
                }
                break;
        }

        // Include any manual Journal Entries affecting this GL account (gl_accounts first, then scoped legacy gl_codes)
        $glAccIds = DB::table('gl_accounts')->where('code', $glCode)->pluck('id')->all();
        $allGlIds = !empty($glAccIds)
            ? $glAccIds
            : DB::table('gl_codes')->where('gl_code', $glCode)->where('company_id', $companyId)->pluck('id')->all();

        if (!empty($allGlIds)) {
            $jeLines = DB::table('journal_entry_lines')
                ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
                ->leftJoin('trade_partners', 'trade_partners.id', '=', 'journal_entry_lines.trade_partner_id')
                ->where('journal_entries.company_id', $companyId)
                ->whereIn('journal_entry_lines.gl_account_id', $allGlIds)
                ->whereNull('journal_entries.deleted_at')
                ->where('journal_entries.status', '=', 'POSTED')
                ->whereBetween('journal_entries.entry_date', [$periodFrom, $periodTo])
                ->when($officeId, fn($q) => $q->where('journal_entries.office_id', $officeId))
                ->select(
                    'journal_entry_lines.*',
                    'journal_entries.entry_no',
                    'journal_entries.entry_date',
                    'journal_entries.description as je_desc',
                    'trade_partners.name as partner_name'
                )
                ->get();

            foreach ($jeLines as $line) {
                $dr = (float) ($line->local_debit ?? 0);
                $cr = (float) ($line->local_credit ?? 0);
                if ($dr <= 0.001 && $cr <= 0.001) continue;

                $transactions[] = [
                    'date'        => $line->entry_date ? date('Y-m-d', strtotime($line->entry_date)) : '',
                    'reference'   => $line->entry_no ?? '',
                    'description' => 'Journal: ' . ($line->description ?: ($line->je_desc ?: 'Journal Adjustment')),
                    'debit'       => $dr,
                    'credit'      => $cr,
                    'partner'     => $line->partner_name ?? '',
                    'invoice_no'  => '',
                    'method'      => 'JOURNAL',
                ];
            }
        }

        // Sort chronologically by date
        usort($transactions, fn($a, $b) => strcmp($a['date'], $b['date']));

        // Calculate accurate Running Balance starting from Opening Balance
        $running = $openingBalance;
        foreach ($transactions as &$txn) {
            if ($accountType === 'credit') {
                $running += ($txn['credit'] - $txn['debit']);
            } else {
                $running += ($txn['debit'] - $txn['credit']);
            }
            $rVal = round($running, 2);
            $txn['running_balance'] = $rVal;
            $txn['balance_type'] = ($accountType === 'credit')
                ? ($rVal >= 0 ? 'Cr' : 'Dr')
                : ($rVal >= 0 ? 'Dr' : 'Cr');
        }
        unset($txn);

        return $transactions;
    }

    /**
     * Render a print-friendly version of the report.
     */
    public function printReport(Request $request)
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(300);
        $data = $this->view($request)->getData(true);

        return view('accounting.general-ledger-print', [
            'accounts'   => $data['accounts'] ?? [],
            'summary'    => $data['summary'] ?? [],
            'periodFrom' => $request->period_from ?? date('Y-01-01'),
            'periodTo'   => $request->period_to ?? date('Y-m-d'),
            'reportType' => $request->report_type ?? 'summary',
        ]);
    }

    /**
     * Export report data to CSV.
     */
    public function exportExcel(Request $request)
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(300);
        $data = $this->view($request)->getData(true);
        $accounts = $data['accounts'] ?? [];
        $summary  = $data['summary'] ?? [];

        $filename = 'general-ledger-' . now()->format('Y-m-d-His') . '.csv';

        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];

        return response()->stream(function () use ($accounts, $summary) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF"); // UTF-8 BOM

            fputcsv($handle, ['General Ledger Report']);
            fputcsv($handle, ['Period', (request()->period_from ?? date('Y-01-01')) . ' to ' . (request()->period_to ?? date('Y-m-d'))]);
            fputcsv($handle, []);

            foreach ($accounts as $account) {
                fputcsv($handle, [strtoupper($account['name']) . ' (' . $account['code'] . ')']);
                fputcsv($handle, ['Opening Balance', '', '', '', number_format($account['opening_balance'], 2)]);
                fputcsv($handle, ['Date', 'Reference', 'Description', 'Debit', 'Credit', 'Running Balance']);

                foreach ($account['transactions'] as $txn) {
                    fputcsv($handle, [
                        $txn['date'],
                        $txn['reference'],
                        $txn['description'],
                        $txn['debit'] > 0 ? number_format($txn['debit'], 2) : '',
                        $txn['credit'] > 0 ? number_format($txn['credit'], 2) : '',
                        number_format($txn['running_balance'], 2),
                    ]);
                }

                fputcsv($handle, [
                    '',
                    'Total ' . $account['name'],
                    '',
                    number_format($account['total_debit'], 2),
                    number_format($account['total_credit'], 2),
                    number_format($account['closing_balance'], 2),
                ]);
                fputcsv($handle, ['Closing Balance', '', '', '', '', number_format($account['closing_balance'], 2)]);
                fputcsv($handle, []);
            }

            // Grand Total
            fputcsv($handle, ['GRAND TOTAL']);
            fputcsv($handle, [
                'Total Debit',
                '',
                '',
                number_format($summary['grand_total_debit'] ?? 0, 2),
            ]);
            fputcsv($handle, [
                'Total Credit',
                '',
                '',
                '',
                number_format($summary['grand_total_credit'] ?? 0, 2),
            ]);
            fputcsv($handle, ['Balanced', '', '', '', '', ($summary['is_balanced'] ?? false) ? 'Yes' : 'No']);

            fclose($handle);
        }, 200, $headers);
    }
}
