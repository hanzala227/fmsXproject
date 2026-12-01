<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\TradePartner;
use App\Models\Currency;
use App\Models\Office;
use App\Models\User;
use App\Http\Requests\StoreInvoiceRequest;
use App\Http\Requests\UpdateInvoiceRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GaExpenseController extends Controller
{
    /**
     * List all G&A expenses (AP-type invoices).
     */
    public function index(Request $request)
    {
        $companyId = $this->getCompanyId(false);
        $query = $this->scopeTenant(Invoice::with(['billTo', 'currency', 'office', 'issuer', 'payments']), $companyId)
            ->where('type', 'AP');

        // Quick search
        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('invoice_no', 'like', "%{$search}%")
                  ->orWhere('billing_address', 'like', "%{$search}%")
                  ->orWhereHas('billTo', function ($sub) use ($search) {
                      $sub->where('name', 'like', "%{$search}%");
                  });
            });
        }

        // Status filter
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        // Filter row params
        if ($request->filled('filter_party')) {
            $party = $request->input('filter_party');
            $query->whereHas('billTo', function ($q) use ($party) {
                $q->where('name', 'like', "%{$party}%");
            });
        }

        if ($request->filled('filter_file_no')) {
            $fileNo = $request->input('filter_file_no');
            $query->where(function ($q) use ($fileNo) {
                $q->whereHasMorph('invoiceable', '*', function ($sub) use ($fileNo) {
                    $sub->where('file_no', 'like', "%{$fileNo}%");
                });
            });
        }

        if ($request->filled('filter_inv_no')) {
            $query->where('invoice_no', 'like', '%' . $request->input('filter_inv_no') . '%');
        }

        if ($request->filled('filter_type')) {
            $query->where('type', $request->input('filter_type'));
        } else {
            $query->where('type', 'AP');
        }

        if ($request->filled('filter_office')) {
            $office = $request->input('filter_office');
            $query->whereHas('office', function ($q) use ($office) {
                $q->where('code', 'like', "%{$office}%")
                  ->orWhere('name', 'like', "%{$office}%");
            });
        }

        if ($request->filled('filter_status')) {
            $query->where('status', $request->input('filter_status'));
        }

        $sortField = $request->get('sort', 'created_at');
        $sortDir = $request->get('dir', 'desc');
        $allowedSorts = ['invoice_no', 'invoice_date', 'due_date', 'subtotal', 'tax_total', 'total_amount', 'paid_amount', 'balance_amount', 'status', 'created_at'];
        if (!in_array($sortField, $allowedSorts)) {
            $sortField = 'created_at';
        }
        if (!in_array($sortDir, ['asc', 'desc'])) {
            $sortDir = 'desc';
        }

        $pageSize = $request->input('limit', 15);
        $expenses = $query->orderBy($sortField, $sortDir)->paginate($pageSize)->withQueryString();

        // Summary stats scoped to company and active/reportable expenses in functional base USD
        $summaryBase = $this->scopeTenant(Invoice::where('type', 'AP'), $companyId)
            ->where('status', '!=', 'VOID')
            ->whereNotIn('verification_status', ['Cancelled', 'Rejected']);

        $summaryInvoices = (clone $summaryBase)->with('currency')->get();
        $totalAmount = 0.0;
        $totalPaid = 0.0;
        $totalBalance = 0.0;

        foreach ($summaryInvoices as $inv) {
            $sign = in_array(strtoupper($inv->document_type ?? ''), ['DN', 'CN']) ? -1.0 : 1.0;
            $currCode = $inv->currency?->code ?: 'USD';
            $rate = $inv->exchange_rate;

            $amtUSD = (float) ($inv->total_amount_usd ?? \App\Services\AccountingLedgerService::toUSD($inv->total_amount, $currCode, $rate));
            $paidUSD = (float) \App\Services\AccountingLedgerService::toUSD($inv->paid_amount, $currCode, $rate);
            $balUSD = (float) \App\Services\AccountingLedgerService::toUSD($inv->balance_amount, $currCode, $rate);

            $totalAmount += ($sign * $amtUSD);
            $totalPaid += ($sign * $paidUSD);
            $totalBalance += ($sign * $balUSD);
        }

        $totalAmount = round($totalAmount, 2);
        $totalPaid = round($totalPaid, 2);
        // Guarantee accounting identity: Total Amount = Total Paid + Total Balance
        $totalBalance = round($totalAmount - $totalPaid, 2);

        return view('accounting.ga-expense-list', compact('expenses', 'totalAmount', 'totalPaid', 'totalBalance'));
    }

    /**
     * Show the create form.
     */
    public function create()
    {
        $companyId = $this->getCompanyId(false);
        $tradePartners = $this->scopeTenant(TradePartner::query(), $companyId)->orderBy('name')->get();
        $currencies = Currency::all();
        $offices = Office::where('is_active', true)->get();
        $users = $this->scopeTenant(User::query(), $companyId)->orderBy('name')->get();
        return view('accounting.create-ga-expense', compact('tradePartners', 'currencies', 'offices', 'users'));
    }

    /**
     * Store a new G&A expense (AP invoice).
     */
    public function store(StoreInvoiceRequest $request)
    {
        $data = $request->validated();

        if (\App\Models\AccountingBlockDate::isDateBlocked($data['post_date'] ?? $data['invoice_date'] ?? null, $data['office_id'] ?? null)) {
            $msg = 'Access Control: Cannot create a G&A expense in a blocked accounting period.';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 403);
            }
            return redirect()->back()->withInput()->withErrors(['invoice_date' => $msg]);
        }

        $data['type'] = 'AP';
        $data['company_id'] = $this->getCompanyId();
        $data['payable_to'] = $request->input('payable_to');
        $data['discount_pct'] = $data['discount_pct'] ?? 0;
        $data['tax_pct'] = $data['tax_pct'] ?? 0;
        $data['shipping_amount'] = $data['shipping_amount'] ?? 0;
        $data['subtotal'] = $data['subtotal'] ?? 0;
        $data['tax_total'] = $data['tax_total'] ?? 0;
        $data['paid_amount'] = 0;
        $data['balance_amount'] = $data['total_amount'];
        $data['status'] = 'DRAFT';
        $data['verification_status'] = 'Pending Verification';

        if (empty($data['exchange_rate'])) {
            $curr = Currency::find($data['currency_id'] ?? 1);
            $data['exchange_rate'] = (float) ($curr?->exchange_rate ?? 1.0);
        }

        DB::beginTransaction();
        try {
            $invoice = Invoice::create($data);

            if ($request->filled('lines_json')) {
                $lines = json_decode($request->input('lines_json'), true) ?? [];
                foreach ($lines as $lineData) {
                    if (!empty($lineData['description']) || !empty($lineData['amount'])) {
                        $invoice->lines()->create([
                            'description' => $lineData['description'] ?? '',
                            'qty' => $lineData['qty'] ?? 1,
                            'rate' => $lineData['rate'] ?? 0,
                            'amount' => $lineData['amount'] ?? 0,
                            'charge_code' => $lineData['charge_code'] ?? null,
                            'type' => 'AP',
                        ]);
                    }
                }
            }

            \App\Http\Controllers\InvoiceController::syncInvoiceTotals($invoice);

            DB::commit();

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'G&A Expense created successfully.',
                    'expense' => $invoice->fresh()->load(['billTo', 'currency', 'office']),
                    'redirect' => route('accounting.ga-expense.edit', $invoice->id),
                ]);
            }

            if ($request->input('save_action') === 'save_new') {
                return redirect()->route('accounting.ga-expense.create')
                    ->with('success', 'G&A Expense created successfully. Create another one.');
            }

            return redirect()->route('accounting.ga-expense.edit', $invoice->id)
                ->with('success', 'G&A Expense created successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            $safeMsg = \App\Services\SafeError::message($e, 'Failed to create expense.');
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $safeMsg], 422);
            }
            return redirect()->back()->withInput()->withErrors(['error' => $safeMsg]);
        }
    }

    /**
     * Show a single G&A expense.
     */
    public function show(Invoice $ga_expense)
    {
        $companyId = $this->getCompanyId(false);
        $user = auth()->user();
        if ($ga_expense->type !== 'AP' || (!$user?->isSuperAdmin() && (!$companyId || $ga_expense->company_id != $companyId))) {
            abort(404);
        }
        $ga_expense->load(['billTo', 'currency', 'office', 'issuer', 'lines', 'payments']);
        return view('accounting.ga-expense-show', compact('ga_expense'));
    }

    /**
     * Show the edit form.
     */
    public function edit(Invoice $ga_expense)
    {
        $companyId = $this->getCompanyId(false);
        $user = auth()->user();
        if ($ga_expense->type !== 'AP' || (!$user?->isSuperAdmin() && (!$companyId || $ga_expense->company_id != $companyId))) {
            abort(404);
        }
        if ($ga_expense->hasActiveSettlements()) {
            abort(403, 'This G&A expense is locked because active settlements or payments exist against it.');
        }
        if ($ga_expense->verification_status === 'Verified') {
            $user = auth()->user();
            if (!in_array($user->role, ['SuperAdmin', 'Admin']) && !$user->can('invoice.edit_verified')) {
                abort(403, 'Cannot modify a verified G&A expense.');
            }
        }
        $ga_expense->load(['lines', 'documents']);
        $tradePartners = $this->scopeTenant(TradePartner::query(), $companyId)->orderBy('name')->get();
        $currencies = Currency::all();
        $offices = Office::where('is_active', true)->get();
        $users = $this->scopeTenant(User::query(), $companyId)->orderBy('name')->get();
        return view('accounting.create-ga-expense', compact('ga_expense', 'tradePartners', 'currencies', 'offices', 'users'));
    }

    /**
     * Update a G&A expense.
     */
    public function update(UpdateInvoiceRequest $request, Invoice $ga_expense)
    {
        $companyId = $this->getCompanyId();
        if ($ga_expense->type !== 'AP' || (!auth()->user()?->isSuperAdmin() && $ga_expense->company_id != $companyId)) {
            abort(404);
        }

        $newDate = $request->input('post_date') ?? $request->input('invoice_date') ?? $ga_expense->post_date ?? $ga_expense->invoice_date;
        $newOfficeId = $request->input('office_id', $ga_expense->office_id);
        if (
            $ga_expense->is_blocked
            || \App\Models\AccountingBlockDate::isDateBlocked($ga_expense->post_date ?? $ga_expense->invoice_date, $ga_expense->office_id)
            || \App\Models\AccountingBlockDate::isDateBlocked($newDate, $newOfficeId)
        ) {
            $msg = 'Access Control: This G&A expense cannot be modified because the record or accounting period is blocked.';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 403);
            }
            abort(403, $msg);
        }

        if ($ga_expense->hasActiveSettlements()) {
            $msg = 'This G&A expense is locked because active settlements (Payments) are recorded against it. Editing is strictly disabled.';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 403);
            }
            abort(403, $msg);
        }

        if ($ga_expense->verification_status === 'Verified') {
            $user = auth()->user();
            if (!in_array($user->role, ['SuperAdmin', 'Admin']) && !$user->can('invoice.edit_verified')) {
                $msg = 'Cannot modify a verified G&A expense.';
                if ($request->ajax() || $request->wantsJson()) {
                    return response()->json(['success' => false, 'message' => $msg], 403);
                }
                abort(403, $msg);
            }
        }

        $data = $request->validated();
        $data['type'] = 'AP';
        $data['company_id'] = $companyId ?? $ga_expense->company_id;
        $data['payable_to'] = $request->input('payable_to');
        $data['discount_pct'] = $data['discount_pct'] ?? 0;
        $data['tax_pct'] = $data['tax_pct'] ?? 0;
        $data['shipping_amount'] = $data['shipping_amount'] ?? 0;
        $data['subtotal'] = $data['subtotal'] ?? 0;
        $data['tax_total'] = $data['tax_total'] ?? 0;
        unset($data['paid_amount'], $data['balance_amount'], $data['status']);

        DB::beginTransaction();
        try {
            $ga_expense->update($data);

            if ($request->filled('lines_json')) {
                $ga_expense->lines()->delete();
                $lines = json_decode($request->input('lines_json'), true) ?? [];
                foreach ($lines as $lineData) {
                    if (!empty($lineData['description']) || !empty($lineData['amount'])) {
                        $ga_expense->lines()->create([
                            'description' => $lineData['description'] ?? '',
                            'qty' => $lineData['qty'] ?? 1,
                            'rate' => $lineData['rate'] ?? 0,
                            'amount' => $lineData['amount'] ?? 0,
                            'charge_code' => $lineData['charge_code'] ?? null,
                            'type' => 'AP',
                        ]);
                    }
                }
            }

            \App\Http\Controllers\InvoiceController::syncInvoiceTotals($ga_expense);
            DB::commit();

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'G&A Expense updated successfully.',
                    'expense' => $ga_expense->fresh()->load(['billTo', 'currency', 'office']),
                ]);
            }

            if ($request->input('save_action') === 'save_new') {
                return redirect()->route('accounting.ga-expense.create')
                    ->with('success', 'G&A Expense updated successfully. Create another one.');
            }

            return redirect()->route('accounting.ga-expense.edit', $ga_expense->id)
                ->with('success', 'G&A Expense updated successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            $safeMsg = \App\Services\SafeError::message($e, 'Failed to update expense.');
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $safeMsg], 422);
            }
            return redirect()->back()->withInput()->withErrors(['error' => $safeMsg]);
        }
    }

    /**
     * Delete a G&A expense.
     */
    public function destroy(Invoice $ga_expense)
    {
        $companyId = $this->getCompanyId(false);
        $user = auth()->user();
        if ($ga_expense->type !== 'AP' || (!$user?->isSuperAdmin() && (!$companyId || $ga_expense->company_id != $companyId))) {
            abort(404);
        }
        if ($ga_expense->is_blocked || \App\Models\AccountingBlockDate::isDateBlocked($ga_expense->post_date ?? $ga_expense->invoice_date, $ga_expense->office_id)) {
            $msg = 'Access Control: This G&A expense cannot be deleted because the record or accounting period is blocked.';
            if (request()->ajax() || request()->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 403);
            }
            return redirect()->back()->with('error', $msg);
        }
        if ($ga_expense->isApproved() || in_array(strtoupper($ga_expense->status), ['POSTED', 'PARTIAL', 'PAID', 'VOID']) || in_array($ga_expense->verification_status, ['Verified', 'Cancelled'])) {
            return redirect()->back()->with('error', 'Document Control: Approved or posted expenses cannot be deleted. Cancellation is required.');
        }
        $ga_expense->delete();
        return redirect()->route('accounting.ga-expense.index')
            ->with('success', 'G&A Expense deleted successfully.');
    }

    /**
     * AJAX: Update color mark.
     */
    public function updateColor(Request $request, Invoice $ga_expense)
    {
        $companyId = $this->getCompanyId(false);
        $user = auth()->user();
        if ($ga_expense->type !== 'AP' || (!$user?->isSuperAdmin() && (!$companyId || $ga_expense->company_id != $companyId))) {
            return response()->json(['success' => false, 'message' => 'Not found.'], 404);
        }
        $request->validate(['color' => 'nullable|string|max:20']);
        $ga_expense->update(['color' => $request->input('color')]);
        return response()->json(['success' => true, 'message' => 'Color updated.']);
    }

    /**
     * AJAX: Bulk delete.
     */
    public function bulkDelete(Request $request)
    {
        $companyId = $this->getCompanyId(false);
        $ids = $request->input('ids', []);
        if (empty($ids)) {
            return response()->json(['success' => false, 'message' => 'No expenses selected.']);
        }

        $expensesForDelete = $this->scopeTenant(Invoice::whereIn('id', $ids)->where('type', 'AP'), $companyId)->get();
        foreach ($expensesForDelete as $exp) {
            if ($exp->is_blocked || \App\Models\AccountingBlockDate::isDateBlocked($exp->post_date ?? $exp->invoice_date, $exp->office_id)) {
                return response()->json([
                    'success' => false,
                    'message' => "Access Control: Expense {$exp->invoice_no} cannot be deleted because its record or accounting period is blocked."
                ], 403);
            }
        }

        $protected = $this->scopeTenant(Invoice::whereIn('id', $ids)->where('type', 'AP'), $companyId)
            ->where(function ($q) {
                $q->whereIn('status', ['POSTED', 'PARTIAL', 'PAID', 'VOID'])
                  ->orWhereIn('verification_status', ['Verified', 'Cancelled']);
            })
            ->exists();

        if ($protected) {
            return response()->json([
                'success' => false,
                'message' => 'Document Control: Approved or posted expenses cannot be deleted. Administrators must cancel them.'
            ], 403);
        }

        $deleted = $this->scopeTenant(Invoice::whereIn('id', $ids)->where('type', 'AP'), $companyId)->delete();

        return response()->json(['success' => true, 'message' => $deleted . ' expense(s) deleted.']);
    }

    /**
     * AJAX: Batch update expense status.
     */
    public function batchUpdateStatus(Request $request)
    {
        $companyId = $this->getCompanyId(false);
        $request->validate([
            'ids' => 'required|array',
            'status' => 'required|in:DRAFT,POSTED,PAID,PARTIAL,VOID',
        ]);

        $ids = $request->input('ids');
        $status = $request->input('status');

        if ($status === 'VOID' || $status === 'CANCELLED') {
            return response()->json([
                'success' => false,
                'message' => 'Prohibited: Cancellation requires an Administrator to provide a mandatory cancellation reason using the Cancel action.'
            ], 403);
        }

        $expenses = $this->scopeTenant(Invoice::whereIn('id', $ids)->where('type', 'AP'), $companyId)->get();

        foreach ($expenses as $exp) {
            if ($exp->is_blocked || \App\Models\AccountingBlockDate::isDateBlocked($exp->post_date ?? $exp->invoice_date, $exp->office_id)) {
                return response()->json([
                    'success' => false,
                    'message' => "Access Control: Expense {$exp->invoice_no} cannot be updated because its record or accounting period is blocked."
                ], 403);
            }
            if ($exp->status === 'VOID' || $exp->verification_status === 'Cancelled') {
                return response()->json([
                    'success' => false,
                    'message' => "Prohibited: Cancelled expense {$exp->invoice_no} cannot have its status altered."
                ], 422);
            }
            if ($status !== 'DRAFT' && $exp->verification_status !== 'Verified') {
                return response()->json([
                    'success' => false,
                    'message' => "Prohibited: Expense {$exp->invoice_no} must be approved in the Verification Queue before posting."
                ], 422);
            }
            if ($status === 'DRAFT' && ($exp->hasActiveSettlements() || $exp->verification_status === 'Verified')) {
                return response()->json([
                    'success' => false,
                    'message' => "Prohibited: Cannot revert verified or settled expense {$exp->invoice_no} to Draft."
                ], 422);
            }
        }

        $updated = $this->scopeTenant(Invoice::whereIn('id', $ids)->where('type', 'AP'), $companyId)->update(['status' => $status]);

        return response()->json([
            'success' => true,
            'message' => $updated . ' expense(s) updated to ' . $status . '.',
        ]);
    }

    /**
     * Export G&A expenses as CSV.
     */
    public function exportCsv(Request $request)
    {
        $companyId = $this->getCompanyId(false);
        $query = $this->scopeTenant(Invoice::with(['billTo', 'currency', 'office'])->where('type', 'AP'), $companyId);

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('invoice_no', 'like', "%{$search}%")
                  ->orWhereHas('billTo', function ($sub) use ($search) {
                      $sub->where('name', 'like', "%{$search}%");
                  });
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $expenses = $query->orderBy('created_at', 'desc')->get();

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="ga_expenses_' . date('Y-m-d') . '.csv"',
        ];

        return response()->stream(function () use ($expenses) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($handle, ['Reference No.', 'Party', 'Amount Before Tax (USD)', 'Tax (USD)', 'Total Amount (USD)', 'Paid Amount (USD)', 'Balance (USD)', 'Post Date', 'Due Date', 'Office', 'Issued By', 'Status']);
            foreach ($expenses as $exp) {
                $currCode = $exp->currency?->code ?: 'USD';
                $rate = $exp->exchange_rate;
                $subtotalUSD = \App\Services\AccountingLedgerService::toUSD($exp->subtotal, $currCode, $rate);
                $taxUSD = \App\Services\AccountingLedgerService::toUSD($exp->tax_total, $currCode, $rate);
                $totalUSD = (float) ($exp->total_amount_usd ?? \App\Services\AccountingLedgerService::toUSD($exp->total_amount, $currCode, $rate));
                $paidUSD = \App\Services\AccountingLedgerService::toUSD($exp->paid_amount, $currCode, $rate);
                $balUSD = \App\Services\AccountingLedgerService::toUSD($exp->balance_amount, $currCode, $rate);

                fputcsv($handle, [
                    $exp->invoice_no,
                    $exp->billTo->name ?? '',
                    number_format($subtotalUSD, 2),
                    number_format($taxUSD, 2),
                    number_format($totalUSD, 2),
                    number_format($paidUSD, 2),
                    number_format($balUSD, 2),
                    $exp->invoice_date ? $exp->invoice_date->format('Y-m-d') : '',
                    $exp->due_date ? $exp->due_date->format('Y-m-d') : '',
                    $exp->office->code ?? '',
                    $exp->issuer->name ?? '',
                    $exp->status,
                ]);
            }
            fclose($handle);
        }, 200, $headers);
    }

    /**
     * Duplicate a G&A expense — loads create form with copied data.
     */
    public function duplicate(Invoice $ga_expense)
    {
        $companyId = $this->getCompanyId(false);
        $user = auth()->user();
        if ($ga_expense->type !== 'AP' || (!$user?->isSuperAdmin() && (!$companyId || $ga_expense->company_id != $companyId))) {
            abort(404);
        }
        $ga_expense->load(['billTo', 'currency', 'office', 'issuer', 'lines']);
        $tradePartners = $this->scopeTenant(TradePartner::query(), $companyId)->orderBy('name')->get();
        $currencies = Currency::all();
        $offices = Office::where('is_active', true)->get();
        $users = $this->scopeTenant(User::query(), $companyId)->orderBy('name')->get();

        $ga_expense->invoice_no = $ga_expense->invoice_no . '-COPY-' . time();
        $ga_expense->status = 'DRAFT';
        $ga_expense->verification_status = 'Pending Verification';
        $ga_expense->paid_amount = 0;

        return view('accounting.create-ga-expense', compact('ga_expense', 'tradePartners', 'currencies', 'offices', 'users'));
    }

    /**
     * Admin Approval for AP G&A Expense.
     */
    public function approve(Request $request, Invoice $ga_expense)
    {
        $user = auth()->user();
        if (!$user || (!in_array($user->role, ['SuperAdmin', 'Admin']) && !$user->isAdmin() && !$user->isSuperAdmin() && !$user->can('invoice.verify'))) {
            return response()->json(['success' => false, 'message' => 'Unauthorized: Only an Administrator can approve AP expenses.'], 403);
        }

        if ($ga_expense->verification_status === 'Verified') {
            return response()->json(['success' => false, 'message' => 'This expense is already approved.'], 422);
        }

        $ga_expense->update([
            'verification_status' => 'Verified',
            'verified_by' => $user->id,
            'verified_at' => now(),
            'status' => in_array($ga_expense->status, ['DRAFT', 'PENDING']) ? 'POSTED' : $ga_expense->status,
        ]);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "G&A Expense {$ga_expense->invoice_no} approved successfully.",
            ]);
        }

        return redirect()->back()->with('success', "G&A Expense {$ga_expense->invoice_no} approved successfully.");
    }
}
