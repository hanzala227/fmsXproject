<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Office;
use App\Models\TradePartner;
use App\Models\Currency;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Carbon\Carbon;

class FreightStatementController extends Controller
{
    public function index()
    {
        $companyId     = $this->getCompanyId(true);
        $offices       = Office::forCurrentTenant($companyId)->where('is_active', true)->orderBy('name')->get();
        $tradePartners = $this->scopeTenant(TradePartner::query(), $companyId)->orderBy('name')->get();
        $currencies    = Currency::orderBy('name')->get();
        $accountGroups = $this->scopeTenant(TradePartner::query(), $companyId)
            ->whereNotNull('credit_limit_group_name')
            ->where('credit_limit_group_name', '!=', '')
            ->distinct()
            ->pluck('credit_limit_group_name')
            ->sort()
            ->values();

        return view('accounting.freight-statement', compact('offices', 'tradePartners', 'currencies', 'accountGroups'));
    }

    public function view(Request $request)
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(300);
        if (!$request->has('as_of_date') || empty($request->input('as_of_date'))) {
            $request->merge(['as_of_date' => date('Y-m-d')]);
        }

        $validator = Validator::make($request->all(), [
            'as_of_date'       => 'required|date',
            'office_id'        => 'nullable|exists:offices,id',
            'partner_type'     => 'nullable|in:agent_customer,account_group',
            'bill_to_id'       => 'nullable|exists:trade_partners,id',
            'account_group'    => 'nullable|string',
            'payment_status'   => 'nullable|in:all,open,paid',
            'trans_type'       => 'nullable|string',
            'hide_overpaid'    => 'nullable|in:0,1',
            'invoice_local_received' => 'nullable|in:0,1',
            'show_booking_number'    => 'nullable|in:0,1',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        $asOfDate        = $request->input('as_of_date');
        $officeId        = $request->input('office_id');
        $billToId        = $request->input('bill_to_id');
        $partnerType     = $request->input('partner_type', 'agent_customer');
        $accountGroup    = $request->input('account_group', '');
        $paymentStatus   = $request->input('payment_status', 'all');
        $transType       = $request->input('trans_type', 'all');
        $hideOverpaid    = $request->input('hide_overpaid', '0');
        $invoiceLocalReceived = $request->input('invoice_local_received', '0');
        $showBookingNumber    = $request->input('show_booking_number', '0');
        $companyId       = $this->getCompanyId();

        $asOfCarbon = Carbon::parse($asOfDate);

        $query = Invoice::reportable()
            ->where('company_id', $companyId)
            ->where('invoice_date', '<=', $asOfDate)
            ->when($officeId, fn($q) => $q->where('office_id', $officeId))
            ->with([
                'billTo',
                'currency',
                'office',
                'payments' => fn($p) => $p->whereNull('void_date')->whereNull('cancelled_at')->where('payment_date', '<=', $asOfDate),
                'invoiceable',
            ]);

        if ($partnerType === 'account_group') {
            if ($accountGroup) {
                $query->whereHas('billTo', fn($q) => $q->where('credit_limit_group_name', $accountGroup));
            }
        } else {
            if ($billToId) {
                $query->where('bill_to_id', $billToId);
            }
        }

        if ($invoiceLocalReceived === '1') {
            $query->where('type', 'AR')
                  ->whereHas('billTo', fn($q) => $q->whereIn(\DB::raw('UPPER(type)'), ['CLIENT', 'CUSTOMER', 'CS', 'CO']));
        }

        if ($transType !== 'all') {
            $transMap = [
                'debit' => ['AR'],
                'credit' => ['AP'],
                'ar'    => ['AR'],
                'ap'    => ['AP'],
            ];
            $rawTypes = array_map('strtoupper', array_map('trim', explode(',', $transType)));
            $allowedTypes = [];
            foreach ($rawTypes as $rt) {
                if (isset($transMap[strtolower($rt)])) {
                    $allowedTypes = array_merge($allowedTypes, $transMap[strtolower($rt)]);
                } else {
                    $allowedTypes[] = $rt;
                }
            }
            $allowedTypes = array_unique($allowedTypes);
            $query->whereIn('type', $allowedTypes);
        }

        $invoices = $query->orderBy('invoice_date')->get();

        $results = [];
        foreach ($invoices as $invoice) {
            $activePays = $invoice->payments->whereNull('void_date')->whereNull('cancelled_at');
            $totalPaid  = (float) ($activePays->sum('amount') + $activePays->sum('tds_tax') + $activePays->sum('discount'));
            $invType    = strtoupper($invoice->type ?? '');
            $docType    = strtoupper($invoice->document_type ?? '');
            $isCN       = $docType === 'CN';
            $isDN       = $docType === 'DN';
            $rawTotal   = (float) $invoice->total_amount;

            // DR/CR and Balance logic
            if ($invType === 'AR') {
                if ($isCN) {
                    $drAmount = 0.0;
                    $crAmount = $rawTotal;
                    $balance  = -$rawTotal + $totalPaid;
                } else {
                    $drAmount = $rawTotal;
                    $crAmount = 0.0;
                    $balance  = $rawTotal - $totalPaid;
                }
            } else { // AP
                if ($isDN || $isCN) {
                    $drAmount = $rawTotal;
                    $crAmount = 0.0;
                    $balance  = -$rawTotal + $totalPaid;
                } else {
                    $drAmount = 0.0;
                    $crAmount = $rawTotal;
                    $balance  = $rawTotal - $totalPaid;
                }
            }
            if (strtoupper($invoice->status ?? '') === 'PAID' && abs($balance) <= 0.001) {
                $balance = 0.0;
            } elseif (abs($balance) <= 0.001) {
                $balance = 0.0;
            }

            $skip = false;
            if ($paymentStatus === 'paid' && abs($balance) > 0.01) $skip = true;
            if ($paymentStatus === 'open' && abs($balance) < 0.01) $skip = true;
            if ($hideOverpaid === '1' && $balance < -0.01) $skip = true;
            if ($skip) continue;

            $partnerName = $invoice->billTo?->name ?? 'N/A';
            $officeName  = $invoice->office?->name ?? 'N/A';
            $currCode    = $invoice->currency?->code ?? $invoice->currency?->name ?? 'USD';

            $mblNo = '';
            $hblNo = '';
            $etd   = '';
            $bookingNo = '';

            if ($invoice->invoiceable) {
                $inv = $invoice->invoiceable;
                $mblNo = $inv->mbl_no ?? $inv->mawb_no ?? $invoice->mbl_no ?? '';
                $hblNo = $inv->hbl_no ?? $inv->hawb_no ?? '';
                if (empty($hblNo) && isset($inv->hbls) && $inv->hbls->isNotEmpty()) {
                    $hblNo = $inv->hbls->pluck('hbl_no')->filter()->implode(', ');
                }
                $bookingNo = $inv->booking_no ?? $inv->file_no ?? '';

                if (isset($inv->etd) && $inv->etd) {
                    $etd = Carbon::parse($inv->etd)->format('Y-m-d');
                } elseif (isset($inv->departure_date) && $inv->departure_date) {
                    $etd = Carbon::parse($inv->departure_date)->format('Y-m-d');
                } elseif (isset($inv->flight_date) && $inv->flight_date) {
                    $etd = Carbon::parse($inv->flight_date)->format('Y-m-d');
                }
            } else {
                $mblNo = $invoice->mbl_no ?? '';
            }

            $results[] = [
                'invoice_no'   => $invoice->invoice_no ?? '',
                'invoice_date' => $invoice->invoice_date?->format('Y-m-d') ?? '',
                'due_date'     => $invoice->due_date?->format('Y-m-d') ?? '',
                'partner_name' => $partnerName,
                'office'       => $officeName,
                'currency'     => $currCode,
                'type'         => $invType,
                'mbl_no'       => $mblNo,
                'hbl_no'       => $hblNo,
                'etd'          => $etd,
                'booking_no'   => $bookingNo,
                'total_amount' => $rawTotal,
                'dr_amount'    => round($drAmount, 2),
                'cr_amount'    => round($crAmount, 2),
                'paid_amount'  => round($totalPaid, 2),
                'balance'      => round($balance, 2),
                'exchange_rate' => (float) ($invoice->exchange_rate ?? 1.0),
            ];
        }

        usort($results, fn($a, $b) => strcasecmp($a['partner_name'], $b['partner_name']) ?: strcasecmp($a['invoice_date'], $b['invoice_date']));

        $currencyTotals   = [];
        $totalDR_USD      = 0.0;
        $totalCR_USD      = 0.0;
        $totalPaid_USD    = 0.0;
        $totalBalance_USD = 0.0;

        foreach ($results as $r) {
            $cur  = $r['currency'] ?: 'USD';
            $rate = (float) ($r['exchange_rate'] ?? 1.0);
            if ($rate <= 0) $rate = 1.0;

            if (!isset($currencyTotals[$cur])) {
                $currencyTotals[$cur] = ['currency' => $cur, 'dr' => 0.0, 'cr' => 0.0, 'paid' => 0.0, 'balance' => 0.0];
            }
            $currencyTotals[$cur]['dr']      = round($currencyTotals[$cur]['dr'] + $r['dr_amount'], 2);
            $currencyTotals[$cur]['cr']      = round($currencyTotals[$cur]['cr'] + $r['cr_amount'], 2);
            $currencyTotals[$cur]['paid']    = round($currencyTotals[$cur]['paid'] + $r['paid_amount'], 2);
            $currencyTotals[$cur]['balance'] = round($currencyTotals[$cur]['balance'] + $r['balance'], 2);

            // Convert to base USD using AccountingLedgerService
            $drUSD   = \App\Services\AccountingLedgerService::toUSD($r['dr_amount'], $cur, $rate);
            $crUSD   = \App\Services\AccountingLedgerService::toUSD($r['cr_amount'], $cur, $rate);
            $paidUSD = \App\Services\AccountingLedgerService::toUSD($r['paid_amount'], $cur, $rate);
            $balUSD  = \App\Services\AccountingLedgerService::toUSD($r['balance'], $cur, $rate);

            $totalDR_USD      += $drUSD;
            $totalCR_USD      += $crUSD;
            $totalPaid_USD    += $paidUSD;
            $totalBalance_USD += $balUSD;
        }

        $uniqueCurrencies = array_keys($currencyTotals);
        $isMultiCurrency  = count($uniqueCurrencies) > 1;
        $summaryCurrency  = $isMultiCurrency 
            ? 'USD (Base Equivalent)' 
            : ($uniqueCurrencies[0] ?? 'USD');

        $totalDR      = $isMultiCurrency ? round($totalDR_USD, 2) : round(array_sum(array_column($results, 'dr_amount')), 2);
        $totalCR      = $isMultiCurrency ? round($totalCR_USD, 2) : round(array_sum(array_column($results, 'cr_amount')), 2);
        $totalPaid    = $isMultiCurrency ? round($totalPaid_USD, 2) : round(array_sum(array_column($results, 'paid_amount')), 2);
        $totalBalance = $isMultiCurrency ? round($totalBalance_USD, 2) : round(array_sum(array_column($results, 'balance')), 2);

        $partnerInfo = null;
        if ($billToId) {
            $tp = TradePartner::find($billToId);
            if ($tp) {
                $partnerInfo = [
                    'name'    => $tp->name,
                    'address' => $tp->local_address ?? '',
                    'city'    => $tp->city ?? '',
                    'country' => $tp->country?->name ?? '',
                ];
            }
        } elseif ($partnerType === 'account_group' && $accountGroup) {
            $partnerInfo = [
                'name'    => $accountGroup,
                'address' => '',
                'city'    => '',
                'country' => '',
            ];
        }

        return response()->json([
            'success'          => true,
            'as_of_date'       => $asOfDate,
            'results'          => $results,
            'currency_totals'  => array_values($currencyTotals),
            'partner_info'     => $partnerInfo,
            'show_booking_number' => $showBookingNumber,
            'summary'          => [
                'total_dr'          => $totalDR,
                'total_cr'          => $totalCR,
                'total_paid'        => $totalPaid,
                'total_balance'     => $totalBalance,
                'count'             => count($results),
                'is_multi_currency' => $isMultiCurrency,
                'currency'          => $summaryCurrency,
            ],
        ]);
    }

    public function printReport(Request $request)
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(300);
        if ($request->has('legacy') && $request->input('legacy') === '1') {
            $data = $this->view($request)->getData(true);

            return view('accounting.freight-statement-print', [
                'results'          => $data['results'] ?? [],
                'currencyTotals'   => $data['currency_totals'] ?? [],
                'partnerInfo'      => $data['partner_info'] ?? null,
                'summary'          => $data['summary'] ?? [],
                'asOfDate'         => $request->as_of_date ?? date('Y-m-d'),
                'showBookingNumber' => $request->show_booking_number ?? '0',
            ]);
        }

        $soaData = $this->buildStatementOfAccount($request);
        return view('accounting.prints.statement-of-account', $soaData);
    }

    public function buildStatementOfAccount(Request $request): array
    {
        $asOfDate = $request->input('as_of_date', date('Y-m-d'));
        $asOfCarbon = Carbon::parse($asOfDate);
        $fromDateInput = $request->input('from_date', $request->input('date_from'));
        $fromCarbon = $fromDateInput ? Carbon::parse($fromDateInput) : $asOfCarbon->copy()->startOfYear();
        $periodText = $fromCarbon->format('d.m.Y') . ' - ' . $asOfCarbon->format('d.m.Y');

        $companyId = $this->getCompanyId();
        $billToId = $request->input('bill_to_id');
        $accountGroup = $request->input('account_group');

        // Resolve customer / trade partner with strict company scoping
        $tradePartner = null;
        if ($billToId) {
            $tradePartner = TradePartner::where('company_id', $companyId)->find($billToId);
        } elseif ($accountGroup) {
            $tradePartner = TradePartner::where('company_id', $companyId)->where('credit_limit_group_name', $accountGroup)->first();
        }

        if (!$tradePartner) {
            $tradePartner = TradePartner::where('company_id', $companyId)->first();
        }

        $customerInfo = [
            'code'    => $tradePartner?->code ?: ('CUST-' . str_pad($tradePartner?->id ?? 1, 6, '0', STR_PAD_LEFT)),
            'name'    => $tradePartner?->name ?: 'All Accounts',
            'address' => $tradePartner?->local_address ?: ($tradePartner?->billing_address ?: '—'),
            'contact' => $tradePartner?->accountant_name ?: ($tradePartner?->contact_person ?: '—'),
            'phone'   => $tradePartner?->phone ?: '—',
            'email'   => $tradePartner?->email ?: '—',
        ];

        // Fetch Invoices
        $invQuery = Invoice::reportable()
            ->where('company_id', $companyId)
            ->where('invoice_date', '<=', $asOfDate)
            ->with(['payments' => fn($p) => $p->whereNull('void_date')->whereNull('cancelled_at')->where('payment_date', '<=', $asOfDate), 'invoiceable', 'lines', 'billTo']);

        if ($tradePartner) {
            $invQuery->where('bill_to_id', $tradePartner->id);
        }
        $invoices = $invQuery->orderBy('invoice_date')->get();

        // Fetch Payments
        $pmtQuery = \App\Models\AccountingPayment::where('company_id', $companyId)
            ->whereNull('void_date')
            ->whereNull('cancelled_at')
            ->where('payment_date', '<=', $asOfDate)
            ->with(['invoice.invoiceable', 'tradePartner']);

        if ($tradePartner) {
            $pmtQuery->where('trade_partner_id', $tradePartner->id);
        }
        $payments = $pmtQuery->orderBy('payment_date')->get();

        // Build combined ledger timeline
        $timeline = [];

        foreach ($invoices as $inv) {
            $docType = strtoupper($inv->document_type ?? 'INV');
            $invType = strtoupper($inv->type ?? 'AR');
            $cCode = $inv->currency?->code ?: 'USD';
            $rate = $inv->exchange_rate;
            $invTotalUSD = (float) ($inv->total_amount_usd ?? \App\Services\AccountingLedgerService::toUSD($inv->total_amount, $cCode, $rate));

            $typeLabel = 'Invoice';
            if ($docType === 'DN') {
                $typeLabel = 'Debit Note';
            } elseif ($docType === 'CN') {
                $typeLabel = 'Credit Note';
            }

            if ($invType === 'AR') {
                if ($docType === 'CN') {
                    $debit = 0.0;
                    $credit = $invTotalUSD;
                } else {
                    $debit = $invTotalUSD;
                    $credit = 0.0;
                }
            } else { // AP
                if (in_array($docType, ['DN', 'CN'])) {
                    $debit = $invTotalUSD;
                    $credit = 0.0;
                } else {
                    $debit = 0.0;
                    $credit = $invTotalUSD;
                }
            }

            $desc = $inv->remark ?: ($inv->lines->first()?->charge_name ?: 'Ocean Freight Charges');
            $jobNo = $inv->invoiceable?->job_no ?? $inv->invoiceable?->file_no ?? $inv->job_id ?? '—';
            $hblNo = $inv->house_bl_no 
                ?? $inv->invoiceable?->hbl_no 
                ?? $inv->invoiceable?->hawb_no 
                ?? '—';
            $days = max(0, $inv->invoice_date ? $asOfCarbon->diffInDays($inv->invoice_date) : 0);

            $timeline[] = [
                'sort_date'     => $inv->invoice_date?->format('Y-m-d') ?? '1970-01-01',
                'date'          => $inv->invoice_date?->format('d M Y') ?? '',
                'type'          => $typeLabel,
                'number'        => $inv->invoice_no,
                'hbl_no'        => $hblNo,
                'job_no'        => $jobNo,
                'days'          => $days > 0 ? (string)$days : '—',
                'description'   => $desc,
                'debit'         => $debit,
                'credit'        => $credit,
                'is_invoice'    => true,
                'invoice_model' => $inv,
            ];
        }

        foreach ($payments as $pmt) {
            $pCurr = $pmt->currency?->code ?: 'USD';
            $pmtAmountUSD = (float) ($pmt->amount_usd ?? \App\Services\AccountingLedgerService::toUSD($pmt->amount, $pCurr, $pmt->exchange_rate));
            $isReceived = strtoupper($pmt->type ?? 'RECEIVED') === 'RECEIVED';

            $debit = $isReceived ? 0.0 : $pmtAmountUSD;
            $credit = $isReceived ? $pmtAmountUSD : 0.0;

            $desc = $pmt->remark ?: ($pmt->payment_method ?: 'Bank Transfer');
            $jobNo = $pmt->invoice?->invoiceable?->job_no ?? '—';
            $hblNo = $pmt->invoice?->house_bl_no 
                ?? $pmt->invoice?->invoiceable?->hbl_no 
                ?? $pmt->invoice?->invoiceable?->hawb_no 
                ?? '—';

            $timeline[] = [
                'sort_date'     => $pmt->payment_date?->format('Y-m-d') ?? '1970-01-01',
                'date'          => $pmt->payment_date?->format('d M Y') ?? '',
                'type'          => 'Payment',
                'number'        => $pmt->payment_no ?: ('RCP-' . $pmt->id),
                'hbl_no'        => $hblNo,
                'job_no'        => $jobNo,
                'days'          => '—',
                'description'   => $desc,
                'debit'         => $debit,
                'credit'        => $credit,
                'is_invoice'    => false,
                'invoice_model' => null,
            ];
        }

        usort($timeline, fn($a, $b) => strcmp($a['sort_date'], $b['sort_date']) ?: ($a['is_invoice'] ? -1 : 1));

        $runningBalance = 0.0;
        $totalDebit = 0.0;
        $totalCredit = 0.0;
        $transactions = [];
        $sl = 1;

        foreach ($timeline as $item) {
            $d = round($item['debit'], 2);
            $c = round($item['credit'], 2);
            $runningBalance += ($d - $c);
            $totalDebit += $d;
            $totalCredit += $c;

            $transactions[] = [
                'sl'          => $sl++,
                'date'        => $item['date'],
                'type'        => $item['type'],
                'number'      => $item['number'],
                'hbl_no'      => $item['hbl_no'],
                'job_no'      => $item['job_no'],
                'days'        => $item['days'],
                'description' => $item['description'],
                'debit'       => $d > 0 ? number_format($d, 2) : '—',
                'credit'      => $c > 0 ? number_format($c, 2) : '—',
                'balance'     => number_format($runningBalance, 2),
            ];
        }

        // Outstanding Invoices & Aging Report Calculation
        $agingBuckets = [
            'current'           => 0.0,
            'days_31_60'        => 0.0,
            'days_61_90'        => 0.0,
            'days_91_120'       => 0.0,
            'days_121_180'      => 0.0,
            'days_181_plus'     => 0.0,
            'total_outstanding' => 0.0,
        ];

        $outstandingInvoices = [];

        foreach ($invoices as $inv) {
            $docType = strtoupper($inv->document_type ?? 'INV');
            // Credit Notes are adjustments, not outstanding payable invoices
            if ($docType === 'CN') {
                continue;
            }

            $cCode = $inv->currency?->code ?: 'USD';
            $rate = $inv->exchange_rate;

            $invTotalUSD = (float) ($inv->total_amount_usd ?? \App\Services\AccountingLedgerService::toUSD($inv->total_amount, $cCode, $rate));
            $invBalanceUSD = (float) \App\Services\AccountingLedgerService::toUSD($inv->balance_amount, $cCode, $rate);
            $invPaidUSD = max(0.0, round($invTotalUSD - $invBalanceUSD, 2));

            if (strtoupper($inv->status ?? '') === 'PAID' || $invBalanceUSD <= 0.005) {
                continue;
            }

            $invDate = $inv->invoice_date ?? $asOfCarbon;
            $dueDate = $inv->due_date ?? $invDate->copy()->addDays(15);
            $days = max(0, $dueDate->diffInDays($asOfCarbon, false));

            if ($days <= 30) {
                $agingBucket = 'Current';
                $agingBuckets['current'] += $invBalanceUSD;
            } elseif ($days <= 60) {
                $agingBucket = '31–60';
                $agingBuckets['days_31_60'] += $invBalanceUSD;
            } elseif ($days <= 90) {
                $agingBucket = '61–90';
                $agingBuckets['days_61_90'] += $invBalanceUSD;
            } elseif ($days <= 120) {
                $agingBucket = '91–120';
                $agingBuckets['days_91_120'] += $invBalanceUSD;
            } elseif ($days <= 180) {
                $agingBucket = '121–180';
                $agingBuckets['days_121_180'] += $invBalanceUSD;
            } else {
                $agingBucket = '181+';
                $agingBuckets['days_181_plus'] += $invBalanceUSD;
            }

            $agingBuckets['total_outstanding'] += $invBalanceUSD;

            $outstandingInvoices[] = [
                'invoice_no'     => $inv->invoice_no,
                'job_no'         => $inv->house_bl_no ?? $inv->invoiceable?->hbl_no ?? $inv->invoiceable?->hawb_no ?? $inv->invoiceable?->job_no ?? '—',
                'invoice_date'   => $invDate->format('d M Y'),
                'due_date'       => $dueDate->format('d M Y'),
                'days'           => $days,
                'invoice_amount' => $invTotalUSD,
                'paid_amount'    => $invPaidUSD,
                'outstanding'    => $invBalanceUSD,
                'aging_bucket'   => $agingBucket,
            ];
        }

        // Round aging buckets to 2 decimal places
        foreach (['current', 'days_31_60', 'days_61_90', 'days_91_120', 'days_121_180', 'days_181_plus'] as $k) {
            $agingBuckets[$k] = round($agingBuckets[$k], 2);
        }
        $agingBuckets['total_outstanding'] = round(
            $agingBuckets['current'] +
            $agingBuckets['days_31_60'] +
            $agingBuckets['days_61_90'] +
            $agingBuckets['days_91_120'] +
            $agingBuckets['days_121_180'] +
            $agingBuckets['days_181_plus'],
            2
        );

        $statementNo = 'SOA-SCL-' . $asOfCarbon->format('Y') . '-' . str_pad($tradePartner?->id ?? 156, 5, '0', STR_PAD_LEFT);

        $company = \App\Models\Company::find($companyId);
        $companyName = $company?->name ?? 'FreitX';
        $companyLogo = (!empty($company?->logo) && file_exists(public_path('storage/' . $company->logo))) ? asset('storage/' . $company->logo) : null;
        $companyAddressLines = [];
        if (!empty($company?->address)) {
            foreach (preg_split('/\r\n|\r|\n/', (string) $company->address) as $addrLine) {
                $t = trim($addrLine);
                if ($t !== '') {
                    $companyAddressLines[] = $t;
                }
            }
        }
        $companyPhone = $company?->phone ?? '';
        $companyEmail = $company?->email ?? '';
        $companyWebsite = '';
        if (!empty($companyEmail) && str_contains($companyEmail, '@')) {
            $domain = substr(strrchr($companyEmail, '@'), 1);
            if ($domain !== '') {
                $companyWebsite = 'www.' . $domain;
            }
        }

        // Bank Details (Support dual BDT & USD bank details per client markup)
        $baseBankQuery = fn() => \Illuminate\Support\Facades\DB::table('banks')
            ->where('company_id', $companyId)
            ->where('is_active', 1)
            ->where('bank_name', 'not like', '%test%')
            ->where('bank_name', 'not like', 'qd%');

        $bank = $companyId ? ($baseBankQuery()->where('is_default_invoice_bank', 1)->first()
            ?? $baseBankQuery()->where('currency', 'USD')->first()
            ?? $baseBankQuery()->first()) : null;

        $bankUsd = $companyId ? ($baseBankQuery()->where('currency', 'USD')->first() ?? $bank) : null;
        $bankBdt = $companyId ? ($baseBankQuery()->whereIn('currency', ['BDT', 'PKR', 'LOCAL'])->first()
            ?? $baseBankQuery()->where('currency', '!=', 'USD')->first()) : null;

        $bankName = $bank?->bank_name ?? 'Dutch-Bangla Bank Limited';
        $bankAccount = ($bank && $bank->gl_no && !str_contains($bank->gl_no, 'tezt')) ? explode(' ', $bank->gl_no)[0] : '1234567890123';
        $bankSwift = (!empty($bank?->swift_code) && $bank->swift_code !== '--') ? $bank->swift_code : 'DBBLBDDH';
        $bankBranch = 'Corporate Branch, Dhaka, Bangladesh';

        // USD Account Details
        $bankUsdName = $bankUsd?->bank_name ?? $bankName;
        $bankUsdAccount = ($bankUsd && $bankUsd->gl_no && !str_contains($bankUsd->gl_no, 'tezt')) ? explode(' ', $bankUsd->gl_no)[0] : ($bankAccount ?: '1234567890123');
        $bankUsdSwift = (!empty($bankUsd?->swift_code) && $bankUsd->swift_code !== '--') ? $bankUsd->swift_code : $bankSwift;
        $bankUsdBranch = $bankBranch;

        // BDT Account Details
        $bankBdtName = $bankBdt?->bank_name ?? $bankName;
        $bankBdtAccount = ($bankBdt && $bankBdt->gl_no && !str_contains($bankBdt->gl_no, 'tezt')) ? explode(' ', $bankBdt->gl_no)[0] : '9876543210123';
        $bankBdtRouting = '090271648';
        $bankBdtBranch = $bankBranch;

        return [
            'statementNo'         => $statementNo,
            'statementDate'       => $asOfCarbon->format('d M Y'),
            'periodText'          => $periodText,
            'currency'            => 'USD',
            'companyName'         => $companyName,
            'companyLogo'         => $companyLogo,
            'companyAddressLines' => $companyAddressLines,
            'companyPhone'        => $companyPhone,
            'companyEmail'        => $companyEmail,
            'companyWebsite'      => $companyWebsite,
            'customerInfo'        => $customerInfo,
            'transactions'        => $transactions,
            'agingSummary'        => $agingBuckets,
            'outstandingInvoices' => $outstandingInvoices,
            'totalDebit'          => round($totalDebit, 2),
            'totalCredit'         => round($totalCredit, 2),
            'outstandingBalance'  => round($runningBalance, 2),
            'bankUsdName'         => $bankUsdName,
            'bankUsdAccount'      => $bankUsdAccount,
            'bankUsdSwift'        => $bankUsdSwift,
            'bankUsdBranch'       => $bankUsdBranch,
            'bankBdtName'         => $bankBdtName,
            'bankBdtAccount'      => $bankBdtAccount,
            'bankBdtRouting'      => $bankBdtRouting,
            'bankBdtBranch'       => $bankBdtBranch,
            'preparedByName'      => auth()->user()?->name ?? 'System Administrator',
        ];
    }

    public function exportExcel(Request $request)
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(300);
        $data           = $this->view($request)->getData(true);
        $results        = $data['results'] ?? [];
        $summary        = $data['summary'] ?? [];
        $currencyTotals = $data['currency_totals'] ?? [];

        $filename = 'freight-statement-' . now()->format('Y-m-d-His') . '.csv';

        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];

        return response()->stream(function () use ($results, $summary, $currencyTotals, $request) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, ['Freight Statement']);
            fputcsv($handle, ['As of Date', $request->as_of_date ?? '']);
            fputcsv($handle, []);

            $showBkg = ($request->input('show_booking_number') === '1');
            $headerCols = ['Post Date', 'ETD', 'Invoice No.'];
            if ($showBkg) {
                $headerCols[] = 'Booking No.';
            }
            $headerCols = array_merge($headerCols, ['MB/L No.', 'HB/L No.', 'Partner', 'Cur.', 'DRI/AR (+)', 'CRI/AP (-)', 'Paid', 'Balance']);
            fputcsv($handle, $headerCols);

            foreach ($results as $row) {
                $rowCols = [$row['invoice_date'], $row['etd'], $row['invoice_no']];
                if ($showBkg) {
                    $rowCols[] = $row['booking_no'];
                }
                $rowCols = array_merge($rowCols, [
                    $row['mbl_no'],
                    $row['hbl_no'],
                    $row['partner_name'],
                    $row['currency'],
                    number_format($row['dr_amount'], 2),
                    number_format($row['cr_amount'], 2),
                    number_format($row['paid_amount'], 2),
                    number_format($row['balance'], 2),
                ]);
                fputcsv($handle, $rowCols);
            }

            fputcsv($handle, []);
            $currLabel = !empty($summary['currency']) ? ('TOTAL (' . $summary['currency'] . ')') : 'TOTAL (BALANCE)';
            // Columns before DRI/AR (+):
            // Without Booking No: Post Date (0), ETD (1), Invoice No (2), MB/L No (3), HB/L No (4), Partner (5), Cur (6) -> 7 cols
            // With Booking No: Post Date (0), ETD (1), Invoice No (2), Booking No (3), MB/L No (4), HB/L No (5), Partner (6), Cur (7) -> 8 cols
            $totalCols = [$currLabel, '', ''];
            if ($showBkg) {
                $totalCols[] = '';
            }
            $totalCols = array_merge($totalCols, [
                '', '', '', '', // MB/L No, HB/L No, Partner, Cur
                number_format($summary['total_dr'] ?? 0, 2),
                number_format($summary['total_cr'] ?? 0, 2),
                number_format($summary['total_paid'] ?? 0, 2),
                number_format($summary['total_balance'] ?? 0, 2),
            ]);
            fputcsv($handle, $totalCols);

            if (count($currencyTotals) > 1) {
                fputcsv($handle, []);
                fputcsv($handle, ['Currency Summary (Original Currency Totals)']);
                fputcsv($handle, ['Currency', 'DRI/AR (+)', 'CRI/AP (-)', 'Paid', 'Balance']);
                foreach ($currencyTotals as $ct) {
                    fputcsv($handle, [
                        $ct['currency'],
                        number_format($ct['dr'], 2),
                        number_format($ct['cr'], 2),
                        number_format($ct['paid'], 2),
                        number_format($ct['balance'], 2),
                    ]);
                }
            }

            fclose($handle);
        }, 200, $headers);
    }
}
