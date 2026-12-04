<?php

namespace App\Services;

use App\Models\AccountingPayment;
use App\Models\AccountingJournal;
use App\Models\JournalEntryLine;
use App\Models\GlAccount;
use App\Models\Currency;
use App\Models\Invoice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AccountingLedgerService
{
    /**
     * Centralized USD currency conversion.
     * exchange_rate is defined as Foreign Units per 1 USD (Amount / Rate = USD).
     */
    public static function toUSD($amount, ?string $currCode = null, $modelRate = null, ?int $companyId = null): float
    {
        $amount = (float) $amount;
        if (abs($amount) < 0.000001) {
            return 0.0;
        }

        $currCode = $currCode ? strtoupper(trim($currCode)) : 'USD';

        // If rate is provided and valid (and not 1.0 for non-USD currencies)
        if ($modelRate && (float) $modelRate > 0) {
            $rate = (float) $modelRate;
            if ($rate != 1.0 || $currCode === 'USD') {
                return ($rate != 1.0) ? round($amount / $rate, 2) : $amount;
            }
        }

        if ($currCode === 'USD') {
            return $amount;
        }

        $companyId = $companyId ?? (auth()->check() ? auth()->user()->company_id : null);

        // Lookup historical or configured rate scoped to company
        $rateQuery = DB::table('currency_rates')
            ->where('from_currency', $currCode)
            ->where('to_currency', 'USD');
        if ($companyId) {
            $rateQuery->where('company_id', $companyId);
        } elseif (!auth()->user()?->isSuperAdmin()) {
            $rateQuery->whereRaw('1 = 0');
        }
        $rateRecord = $rateQuery->orderByDesc('as_of_date')->first();

        if ($rateRecord && (float) $rateRecord->rate_internal > 0) {
            $rate = (float) $rateRecord->rate_internal;
        } else {
            $curr = Currency::where('code', $currCode)->first();
            $rate = ($curr && (float) $curr->exchange_rate > 0) ? (float) $curr->exchange_rate : 1.0;
        }

        return ($rate != 1.0) ? round($amount / $rate, 2) : $amount;
    }

    /**
     * Compute variance between invoice booking rate and settlement rate,
     * and automatically post a balanced GL Journal Entry for Realized FX Gain/Loss.
     */
    public static function postRealizedFxJournal(AccountingPayment $payment, Invoice $invoice): ?AccountingJournal
    {
        $companyId = (int) ($payment->company_id ?: $invoice->company_id);
        if (!$companyId) return null;

        $invoiceRate = (float) ($invoice->exchange_rate ?: 1.0);
        $paymentRate = (float) ($payment->exchange_rate ?: 1.0);

        // Compute USD equivalent of the settled payment amount
        $amountUsd = (float) ($payment->amount_usd ?: self::toUSD($payment->amount, $payment->currency?->code, $paymentRate, $companyId));
        if ($amountUsd <= 0.000001) return null;

        // Booking value vs Settlement value in local currency
        $bookedLocal = round($amountUsd * $invoiceRate, 2);
        $settledLocal = round($amountUsd * $paymentRate, 2);
        $diff = round($settledLocal - $bookedLocal, 2);

        // If variance is negligible (< 0.01), no FX entry needed
        if (abs($diff) < 0.01) {
            return null;
        }

        $isGain = ($invoice->type === 'AR') ? ($diff > 0) : ($diff < 0);
        $fxAmount = abs($diff);

        // Resolve GL Accounts
        $fxGainAccount = GlAccount::where('code', '40800')->first()
            ?? GlAccount::firstOrCreate(['code' => '40800'], ['name' => 'REALIZED FX GAIN', 'type' => 'REVENUE', 'is_active' => true]);
        $fxLossAccount = GlAccount::where('code', '50800')->first()
            ?? GlAccount::firstOrCreate(['code' => '50800'], ['name' => 'REALIZED FX LOSS', 'type' => 'EXPENSE', 'is_active' => true]);

        $offsetAccountCode = ($invoice->type === 'AR') ? '10102' : '20101';
        $offsetAccount = GlAccount::where('code', $offsetAccountCode)->first();

        return DB::transaction(function () use (
            $companyId, $payment, $invoice, $isGain, $fxAmount, $fxGainAccount, $fxLossAccount, $offsetAccount, $invoiceRate, $paymentRate
        ) {
            $journal = AccountingJournal::create([
                'company_id' => $companyId,
                'entry_no' => AccountingJournal::generateEntryNo($companyId),
                'entry_date' => $payment->payment_date ?: now(),
                'description' => "Realized FX " . ($isGain ? 'Gain' : 'Loss') . " on settlement of {$invoice->invoice_no} (Rate: {$invoiceRate} -> {$paymentRate})",
                'remark' => "Auto-posted by multi-currency settlement engine for payment {$payment->payment_no}",
                'entry_type' => 'FX_ADJUSTMENT',
                'office_id' => $payment->office_id ?: $invoice->office_id,
                'created_by' => auth()->id() ?? 1,
                'status' => 'POSTED',
            ]);

            if ($isGain) {
                // Realized FX Gain (Credit 40800, Debit Offset/AR)
                JournalEntryLine::create([
                    'company_id' => $companyId,
                    'journal_entry_id' => $journal->id,
                    'line_no' => 1,
                    'gl_account_id' => $offsetAccount?->id ?? 1,
                    'trade_partner_id' => $payment->trade_partner_id ?: $invoice->bill_to_id,
                    'description' => "AR adjustment for FX Gain on {$invoice->invoice_no}",
                    'office_id' => $journal->office_id,
                    'local_debit' => $fxAmount,
                    'local_credit' => 0.00,
                    'currency_id' => $payment->currency_id,
                    'foreign_rate' => $paymentRate,
                ]);

                JournalEntryLine::create([
                    'company_id' => $companyId,
                    'journal_entry_id' => $journal->id,
                    'line_no' => 2,
                    'gl_account_id' => $fxGainAccount->id,
                    'trade_partner_id' => $payment->trade_partner_id ?: $invoice->bill_to_id,
                    'description' => "Realized FX Gain on {$invoice->invoice_no}",
                    'office_id' => $journal->office_id,
                    'local_debit' => 0.00,
                    'local_credit' => $fxAmount,
                    'currency_id' => $payment->currency_id,
                    'foreign_rate' => $paymentRate,
                ]);
            } else {
                // Realized FX Loss (Debit 50800, Credit Offset/AR)
                JournalEntryLine::create([
                    'company_id' => $companyId,
                    'journal_entry_id' => $journal->id,
                    'line_no' => 1,
                    'gl_account_id' => $fxLossAccount->id,
                    'trade_partner_id' => $payment->trade_partner_id ?: $invoice->bill_to_id,
                    'description' => "Realized FX Loss on {$invoice->invoice_no}",
                    'office_id' => $journal->office_id,
                    'local_debit' => $fxAmount,
                    'local_credit' => 0.00,
                    'currency_id' => $payment->currency_id,
                    'foreign_rate' => $paymentRate,
                ]);

                JournalEntryLine::create([
                    'company_id' => $companyId,
                    'journal_entry_id' => $journal->id,
                    'line_no' => 2,
                    'gl_account_id' => $offsetAccount?->id ?? 1,
                    'trade_partner_id' => $payment->trade_partner_id ?: $invoice->bill_to_id,
                    'description' => "AR adjustment for FX Loss on {$invoice->invoice_no}",
                    'office_id' => $journal->office_id,
                    'local_debit' => 0.00,
                    'local_credit' => $fxAmount,
                    'currency_id' => $payment->currency_id,
                    'foreign_rate' => $paymentRate,
                ]);
            }

            return $journal;
        });
    }

    /**
     * Compute unified double-entry ledger balances for all accounts.
     * Maps virtual accounts strictly to the official 46 GL accounts in gl_accounts.
     * Excludes tax from revenue and cost, routing tax to 20302 (VAT Payable) and 10101 (Recoverable Input Tax).
     *
     * @param int $companyId
     * @param string $periodTo (as of date)
     * @param string|null $periodFrom (start of period, defaults to start of year or 2000-01-01)
     * @param int|null $officeId
     * @param bool $ignoreClosing (when true, ignores CLOSING/REVERSAL entries, e.g. for Income Statement)
     * @return array
     */
    public function getLedgerBalances(int $companyId, string $periodTo, ?string $periodFrom = null, ?int $officeId = null, bool $ignoreClosing = false): array
    {
        $periodFrom = $periodFrom ?: (Carbon::parse($periodTo)->startOfYear()->toDateString());
        $toUSD = [self::class, 'toUSD'];
        $unmatchedCodes = [];

        // Active closed fiscal years (where latest action in year_end_closings is 'CLOSE')
        $latestClosings = DB::table('year_end_closings')
            ->where('company_id', $companyId)
            ->select('fiscal_year', DB::raw('MAX(id) as max_id'))
            ->groupBy('fiscal_year')
            ->get();
        $activeClosedYears = [];
        foreach ($latestClosings as $row) {
            $lastAction = DB::table('year_end_closings')
                ->where('company_id', $companyId)
                ->where('id', $row->max_id)
                ->value('action');
            if ($lastAction === 'CLOSE') {
                $activeClosedYears[] = (int) $row->fiscal_year;
            }
        }

        // ── 0. Initialize the 46 Official GL Accounts ──
        $accountDefs = AccountingAccountMap::getOfficialAccountDefinitions();
        $accounts = [];
        foreach ($accountDefs as $code => $def) {
            $accounts[$code] = array_merge($def, [
                'currency'        => 'USD',
                'opening_balance' => 0.0,
                'debit'           => 0.0,
                'credit'          => 0.0,
                'closing_balance' => 0.0,
            ]);
        }

        // ── 1. Bank Accounts & Operating Cash (10201, 10202, 10203) ──
        $banks = DB::table('banks')
            ->where('company_id', $companyId)
            ->where(function ($q) {
                $q->where('is_active', 1)
                  ->orWhere('initial_amount', '!=', 0)
                  ->orWhereExists(function ($sub) {
                      $sub->select(DB::raw(1))
                          ->from('payments')
                          ->whereColumn('payments.bank_id', 'banks.id')
                          ->whereNull('payments.deleted_at')
                          ->whereNull('payments.void_date')
                          ->whereNull('payments.cancelled_at');
                  });
            })
            ->orderBy('id')
            ->get();

        $bankAccountsDetailed = [];
        $totalInitialBankUSD = 0.0;
        $trackedBankNames = [];
        $trackedBankIds = [];

        $sumPaymentStream = function ($query) use ($toUSD) {
            $sum = 0.0;
            foreach ($query->select(['id', 'amount', 'amount_usd', 'currency_id', 'exchange_rate'])->with('currency:id,code')->cursor() as $p) {
                $sum += (float) ($p->amount_usd ?? $toUSD($p->amount, $p->currency?->code, $p->exchange_rate));
            }
            return $sum;
        };

        foreach ($banks as $bank) {
            $currCode = $bank->currency ?: 'USD';
            $initialUSD = $toUSD($bank->initial_amount, $currCode);
            $totalInitialBankUSD += $initialUSD;
            $bName = trim($bank->bank_name);
            $trackedBankNames[] = $bName;
            $trackedBankIds[] = (int) $bank->id;
            if (!empty($bank->gl_no)) {
                $trackedBankNames[] = trim($bank->gl_no);
            }

            $bFilter = function ($q) use ($bank) {
                $q->where('bank_id', $bank->id)
                  ->orWhere(function ($sub) use ($bank) {
                      $sub->whereNull('bank_id')
                          ->where(function ($s2) use ($bank) {
                              $s2->where('bank_name', trim($bank->bank_name));
                              if (!empty($bank->gl_no)) {
                                  $s2->orWhere('bank_name', trim($bank->gl_no));
                              }
                          });
                  });
            };

            $priorBankRec = $sumPaymentStream(
                AccountingPayment::where('company_id', $companyId)
                    ->where($bFilter)
                    ->where('type', 'RECEIVED')
                    ->where('payment_date', '<', $periodFrom)
                    ->whereNull('void_date')->whereNull('cancelled_at')->whereNull('deleted_at')
                    ->when($officeId, fn($q) => $q->where('office_id', $officeId))
            );

            $priorBankPay = $sumPaymentStream(
                AccountingPayment::where('company_id', $companyId)
                    ->where($bFilter)
                    ->where('type', 'MADE')
                    ->where('payment_date', '<', $periodFrom)
                    ->whereNull('void_date')->whereNull('cancelled_at')->whereNull('deleted_at')
                    ->when($officeId, fn($q) => $q->where('office_id', $officeId))
            );

            $periodBankRec = $sumPaymentStream(
                AccountingPayment::where('company_id', $companyId)
                    ->where($bFilter)
                    ->where('type', 'RECEIVED')
                    ->whereBetween('payment_date', [$periodFrom, $periodTo])
                    ->whereNull('void_date')->whereNull('cancelled_at')->whereNull('deleted_at')
                    ->when($officeId, fn($q) => $q->where('office_id', $officeId))
            );

            $periodBankPay = $sumPaymentStream(
                AccountingPayment::where('company_id', $companyId)
                    ->where($bFilter)
                    ->where('type', 'MADE')
                    ->whereBetween('payment_date', [$periodFrom, $periodTo])
                    ->whereNull('void_date')->whereNull('cancelled_at')->whereNull('deleted_at')
                    ->when($officeId, fn($q) => $q->where('office_id', $officeId))
            );

            $bOpen = $initialUSD + $priorBankRec - $priorBankPay;
            $bClose = $bOpen + $periodBankRec - $periodBankPay;
            $glTarget = AccountingAccountMap::mapBankToGl($currCode);

            $bankAccountsDetailed[] = [
                'bank_id'         => $bank->id,
                'name'            => $bank->bank_name,
                'gl_code'         => $glTarget,
                'code'            => $glTarget,
                'currency'        => 'USD',
                'raw_currency'    => $currCode,
                'opening_balance' => round($bOpen, 2),
                'debit'           => round($periodBankRec, 2),
                'credit'          => round($periodBankPay, 2),
                'closing_balance' => round($bClose, 2),
                'type'            => 'debit',
            ];

            // Roll into official 5-digit account (10202 Local or 10203 Foreign)
            $accounts[$glTarget]['opening_balance'] += $bOpen;
            $accounts[$glTarget]['debit']           += $periodBankRec;
            $accounts[$glTarget]['credit']          += $periodBankPay;
        }

        // 30101 Paid-In Capital gets bank initial opening equity
        $accounts[AccountingAccountMap::PAID_IN_CAPITAL]['opening_balance'] += $totalInitialBankUSD;

        // Unassigned Payments / Operating Cash (Mapped strictly to 10201 CASH ON HAND)
        $unassignedFilter = function ($q) use ($trackedBankIds, $trackedBankNames) {
            $q->where(function ($sub) use ($trackedBankIds, $trackedBankNames) {
                $sub->where(function ($s1) use ($trackedBankIds) {
                    $s1->whereNull('bank_id')->orWhereNotIn('bank_id', $trackedBankIds);
                })->where(function ($s2) use ($trackedBankNames) {
                    $s2->whereNull('bank_name')
                        ->orWhere('bank_name', '')
                        ->orWhereNotIn('bank_name', $trackedBankNames);
                });
            });
        };

        $priorUnassignedRec = $sumPaymentStream(
            AccountingPayment::where('company_id', $companyId)
                ->where($unassignedFilter)
                ->where('type', 'RECEIVED')
                ->where('payment_date', '<', $periodFrom)
                ->whereNull('void_date')->whereNull('cancelled_at')->whereNull('deleted_at')
                ->when($officeId, fn($q) => $q->where('office_id', $officeId))
        );

        $priorUnassignedPay = $sumPaymentStream(
            AccountingPayment::where('company_id', $companyId)
                ->where($unassignedFilter)
                ->where('type', 'MADE')
                ->where('payment_date', '<', $periodFrom)
                ->whereNull('void_date')->whereNull('cancelled_at')->whereNull('deleted_at')
                ->when($officeId, fn($q) => $q->where('office_id', $officeId))
        );

        $periodUnassignedRec = $sumPaymentStream(
            AccountingPayment::where('company_id', $companyId)
                ->where($unassignedFilter)
                ->where('type', 'RECEIVED')
                ->whereBetween('payment_date', [$periodFrom, $periodTo])
                ->whereNull('void_date')->whereNull('cancelled_at')->whereNull('deleted_at')
                ->when($officeId, fn($q) => $q->where('office_id', $officeId))
        );

        $periodUnassignedPay = $sumPaymentStream(
            AccountingPayment::where('company_id', $companyId)
                ->where($unassignedFilter)
                ->where('type', 'MADE')
                ->whereBetween('payment_date', [$periodFrom, $periodTo])
                ->whereNull('void_date')->whereNull('cancelled_at')->whereNull('deleted_at')
                ->when($officeId, fn($q) => $q->where('office_id', $officeId))
        );

        $accounts[AccountingAccountMap::CASH_ON_HAND]['opening_balance'] += ($priorUnassignedRec - $priorUnassignedPay);
        $accounts[AccountingAccountMap::CASH_ON_HAND]['debit']           += $periodUnassignedRec;
        $accounts[AccountingAccountMap::CASH_ON_HAND]['credit']          += $periodUnassignedPay;

        // ── 2. Payment Parts (TDS, Discounts, AR/AP Settlement, Advances & Realised FX) ──
        $priorRecDisc = 0.0;
        $priorPayDisc = 0.0;

        $allPayments = AccountingPayment::with([
                'currency:id,code',
                'invoice:id,total_amount,currency_id,exchange_rate',
                'invoice.currency:id,code'
            ])
            ->where('company_id', $companyId)
            ->where('payment_date', '<=', $periodTo)
            ->whereNull('void_date')->whereNull('cancelled_at')->whereNull('deleted_at')
            ->when($officeId, fn($q) => $q->where('office_id', $officeId))
            ->orderBy('payment_date', 'asc')
            ->orderBy('id', 'asc')
            ->cursor();

        $invoiceSettledTotals = [];

        foreach ($allPayments as $p) {
            $isPrior = $p->payment_date < $periodFrom;
            $pYear = (int) date('Y', strtotime($p->payment_date));
            $isClosed = in_array($pYear, $activeClosedYears, true) && !$ignoreClosing;

            $pCurr = $p->currency?->code ?: 'USD';
            $pRate = (float) ($p->exchange_rate ?: 1.0);

            $cashUSD = (float) ($p->amount_usd ?? $toUSD($p->amount, $pCurr, $pRate));
            $tdsUSD  = $toUSD((float)($p->tds_tax ?? 0), $pCurr, $pRate);
            $discUSD = $toUSD((float)($p->discount ?? 0), $pCurr, $pRate);
            $totalForeign = (float)$p->amount + (float)($p->tds_tax ?? 0) + (float)($p->discount ?? 0);
            $totalUSD = $cashUSD + $tdsUSD + $discUSD;

            // TDS Routing
            if ($p->type === 'RECEIVED') {
                if ($tdsUSD > 0) {
                    if ($isPrior) {
                        $accounts[AccountingAccountMap::OTHER_AR_INPUT_TAX]['opening_balance'] += $tdsUSD;
                    } else {
                        $accounts[AccountingAccountMap::OTHER_AR_INPUT_TAX]['debit'] += $tdsUSD;
                    }
                }
                if ($discUSD > 0) {
                    if ($isPrior) {
                        if (!$isClosed) {
                            $priorRecDisc += $discUSD;
                        }
                    } else {
                        $accounts[AccountingAccountMap::REV_OTHER]['debit'] += $discUSD; // Sales discount contra-revenue
                    }
                }
            } else {
                if ($tdsUSD > 0) {
                    if ($isPrior) {
                        $accounts[AccountingAccountMap::TAXES_PAYABLE]['opening_balance'] += $tdsUSD;
                    } else {
                        $accounts[AccountingAccountMap::TAXES_PAYABLE]['credit'] += $tdsUSD;
                    }
                }
                if ($discUSD > 0) {
                    if ($isPrior) {
                        if (!$isClosed) {
                            $priorPayDisc += $discUSD;
                        }
                    } else {
                        $accounts[AccountingAccountMap::EXP_OTHER]['credit'] += $discUSD; // Purchase discount contra-expense
                    }
                }
            }

            // Subledger AR/AP Settlement vs Overpayment / Advance (Chunk 6 Tasks 2 & 3)
            // Realised FX Difference (Chunk 5 Task 7)
            $invoice = $p->invoice;
            if ($invoice && (float)$invoice->total_amount > 0) {
                $invId = (int) $invoice->id;
                $invCurr = $invoice->currency?->code ?: 'USD';
                $invRate = (float) ($invoice->exchange_rate ?: 1.0);
                $invTotalForeign = (float) $invoice->total_amount;

                // Cumulative tracking: how much of this invoice has already been settled by prior payments
                $alreadySettled = $invoiceSettledTotals[$invId] ?? 0.0;
                $remainingForeign = max(0.0, $invTotalForeign - $alreadySettled);

                // Portion applying to invoice vs overpayment
                $appliedForeign = min($totalForeign, $remainingForeign);
                $overForeign    = max(0.0, $totalForeign - $remainingForeign);

                $invoiceSettledTotals[$invId] = $alreadySettled + $appliedForeign;

                // Booked USD at invoice rate
                $appliedUSD_inv = $toUSD($appliedForeign, $invCurr, $invRate);
                // Settled USD at payment rate — tie strictly to $totalUSD ($cashUSD + $tdsUSD + $discUSD) to prevent 1-cent split-rounding drift
                if ($overForeign <= 0.000001) {
                    $appliedUSD_pay = $totalUSD;
                    $overUSD = 0.0;
                } else {
                    $appliedUSD_pay = $toUSD($appliedForeign, $pCurr, $pRate);
                    $overUSD = round($totalUSD - $appliedUSD_pay, 2);
                }

                if ($p->type === 'RECEIVED') {
                    // Clears AR_TRADE for applied portion at invoice rate
                    if ($isPrior) {
                        $accounts[AccountingAccountMap::AR_TRADE]['opening_balance'] -= $appliedUSD_inv;
                    } else {
                        $accounts[AccountingAccountMap::AR_TRADE]['credit'] += $appliedUSD_inv;
                    }

                    // Overpayment posts to UNEARNED REVENUE (20401)
                    if ($overUSD > 0) {
                        if ($isPrior) {
                            $accounts[AccountingAccountMap::UNEARNED_REVENUE]['opening_balance'] += $overUSD;
                        } else {
                            $accounts[AccountingAccountMap::UNEARNED_REVENUE]['credit'] += $overUSD;
                        }
                    }

                    // Realised FX Difference on applied settlement:
                    $fxDiff = round($appliedUSD_pay - $appliedUSD_inv, 2);
                    if (abs($fxDiff) > 0.001) {
                        if ($isPrior) {
                            if (!$isClosed) {
                                $accounts[AccountingAccountMap::RETAINED_EARNINGS]['opening_balance'] += $fxDiff;
                            }
                        } else {
                            if ($fxDiff > 0) {
                                $accounts[AccountingAccountMap::REV_OTHER]['credit'] += $fxDiff;
                            } else {
                                $accounts[AccountingAccountMap::EXP_OTHER]['debit'] += abs($fxDiff);
                            }
                        }
                    }
                } else {
                    // MADE (AP)
                    // Clears AP_TRADE for applied portion at invoice rate
                    if ($isPrior) {
                        $accounts[AccountingAccountMap::AP_TRADE]['opening_balance'] -= $appliedUSD_inv;
                    } else {
                        $accounts[AccountingAccountMap::AP_TRADE]['debit'] += $appliedUSD_inv;
                    }

                    // Overpayment posts to PREPAID EXPENSES (10301)
                    if ($overUSD > 0) {
                        if ($isPrior) {
                            $accounts[AccountingAccountMap::PREPAID_EXPENSES]['opening_balance'] += $overUSD;
                        } else {
                            $accounts[AccountingAccountMap::PREPAID_EXPENSES]['debit'] += $overUSD;
                        }
                    }

                    // Realised FX Difference on applied settlement:
                    $fxDiff = round($appliedUSD_inv - $appliedUSD_pay, 2);
                    if (abs($fxDiff) > 0.001) {
                        if ($isPrior) {
                            if (!$isClosed) {
                                $accounts[AccountingAccountMap::RETAINED_EARNINGS]['opening_balance'] += $fxDiff;
                            }
                        } else {
                            if ($fxDiff > 0) {
                                $accounts[AccountingAccountMap::REV_OTHER]['credit'] += $fxDiff;
                            } else {
                                $accounts[AccountingAccountMap::EXP_OTHER]['debit'] += abs($fxDiff);
                            }
                        }
                    }
                }
            } else {
                // Unallocated payment (No invoice) -> Customer Advance (20401) or Vendor Advance (10301)
                if ($p->type === 'RECEIVED') {
                    if ($isPrior) {
                        $accounts[AccountingAccountMap::UNEARNED_REVENUE]['opening_balance'] += $totalUSD;
                    } else {
                        $accounts[AccountingAccountMap::UNEARNED_REVENUE]['credit'] += $totalUSD;
                    }
                } else {
                    if ($isPrior) {
                        $accounts[AccountingAccountMap::PREPAID_EXPENSES]['opening_balance'] += $totalUSD;
                    } else {
                        $accounts[AccountingAccountMap::PREPAID_EXPENSES]['debit'] += $totalUSD;
                    }
                }
            }
        }

        // ── 3. Operational Invoices & Bills (Excluding Tax from Revenue/Cost) ──
        // Helper to process an invoice collection
        $priorRevSubtotalNet  = 0.0;
        $priorCostSubtotalNet = 0.0;

        Invoice::reportable()
            ->where('company_id', $companyId)
            ->where('invoice_date', '<=', $periodTo)
            ->when($officeId, fn($q) => $q->where('office_id', $officeId))
            ->with(['lines', 'currency'])
            ->chunkById(250, function ($invoicesChunk) use (
                &$accounts,
                &$priorRevSubtotalNet,
                &$priorCostSubtotalNet,
                &$unmatchedCodes,
                $periodFrom,
                $activeClosedYears,
                $ignoreClosing,
                $toUSD
            ) {
                foreach ($invoicesChunk as $inv) {
            $currCode = $inv->currency?->code ?: 'USD';
            $invTotal = (float) $inv->total_amount;
            $taxTotal = (float) ($inv->tax_total ?? 0);
            $isPrior  = $inv->invoice_date < $periodFrom;
            $invYear  = (int) date('Y', strtotime($inv->invoice_date));
            $isYearClosed = in_array($invYear, $activeClosedYears, true) && !$ignoreClosing;

            // Strict tax separation: tax cannot exceed total
            $taxUSD = 0.0;
            if ($taxTotal > 0) {
                $effTax = min($taxTotal, abs($invTotal));
                $taxUSD = $toUSD($effTax, $currCode, $inv->exchange_rate);
            }
            $totalUSD = $toUSD($invTotal, $currCode, $inv->exchange_rate);
            $subtotalUSD = max(0.0, $totalUSD - $taxUSD);

            $invType = strtoupper($inv->type ?: 'AR');
            $docType = strtoupper($inv->document_type ?: 'INV');
            $isCN    = ($docType === 'CN');
            $isDN    = ($docType === 'DN');

            if ($invType === 'AR') {
                if ($isCN) {
                    // AR Credit Note: Reverses AR (Cr), Reverses VAT (Dr), Reverses Revenue (Dr)
                    if ($isPrior) {
                        $accounts[AccountingAccountMap::AR_TRADE]['opening_balance'] -= $totalUSD;
                        $accounts[AccountingAccountMap::VAT_PAYABLE]['opening_balance'] -= $taxUSD;
                        if (!$isYearClosed) {
                            $priorRevSubtotalNet -= $subtotalUSD;
                        }
                    } else {
                        $accounts[AccountingAccountMap::AR_TRADE]['credit'] += $totalUSD;
                        $accounts[AccountingAccountMap::VAT_PAYABLE]['debit'] += $taxUSD;

                        // Distribute subtotal across revenue charge lines
                        $this->allocateInvoiceLinesToGl($inv, $subtotalUSD, 'AR', $accounts, 'debit', $unmatchedCodes);
                    }
                } else {
                    // Standard AR Invoice / Debit Note: Dr AR, Cr VAT Payable, Cr Revenue
                    if ($isPrior) {
                        $accounts[AccountingAccountMap::AR_TRADE]['opening_balance'] += $totalUSD;
                        $accounts[AccountingAccountMap::VAT_PAYABLE]['opening_balance'] += $taxUSD;
                        if (!$isYearClosed) {
                            $priorRevSubtotalNet += $subtotalUSD;
                        }
                    } else {
                        $accounts[AccountingAccountMap::AR_TRADE]['debit'] += $totalUSD;
                        $accounts[AccountingAccountMap::VAT_PAYABLE]['credit'] += $taxUSD;

                        // Distribute subtotal across revenue charge lines
                        $this->allocateInvoiceLinesToGl($inv, $subtotalUSD, 'AR', $accounts, 'credit', $unmatchedCodes);
                    }
                }
            } else {
                // AP Bill
                $isCostReduction = ($isCN || $isDN);
                if ($isCostReduction) {
                    // AP Credit/Debit Note: Reduces AP (Dr), Reduces Recoverable Input Tax (Cr), Reduces Cost (Cr)
                    if ($isPrior) {
                        $accounts[AccountingAccountMap::AP_TRADE]['opening_balance'] -= $totalUSD;
                        $accounts[AccountingAccountMap::OTHER_AR_INPUT_TAX]['opening_balance'] -= $taxUSD;
                        if (!$isYearClosed) {
                            $priorCostSubtotalNet -= $subtotalUSD;
                        }
                    } else {
                        $accounts[AccountingAccountMap::AP_TRADE]['debit'] += $totalUSD;
                        $accounts[AccountingAccountMap::OTHER_AR_INPUT_TAX]['credit'] += $taxUSD;

                        // Distribute subtotal across cost charge lines
                        $this->allocateInvoiceLinesToGl($inv, $subtotalUSD, 'AP', $accounts, 'credit', $unmatchedCodes);
                    }
                } else {
                    // Standard AP Bill: Cr AP, Dr Recoverable Input Tax (10101), Dr Cost
                    if ($isPrior) {
                        $accounts[AccountingAccountMap::AP_TRADE]['opening_balance'] += $totalUSD;
                        $accounts[AccountingAccountMap::OTHER_AR_INPUT_TAX]['opening_balance'] += $taxUSD;
                        if (!$isYearClosed) {
                            $priorCostSubtotalNet += $subtotalUSD;
                        }
                    } else {
                        $accounts[AccountingAccountMap::AP_TRADE]['credit'] += $totalUSD;
                        $accounts[AccountingAccountMap::OTHER_AR_INPUT_TAX]['debit'] += $taxUSD;

                        // Distribute subtotal across cost charge lines
                        $this->allocateInvoiceLinesToGl($inv, $subtotalUSD, 'AP', $accounts, 'debit', $unmatchedCodes);
                    }
                }
            }
                }
            });

        // ── 4. Manual General Journal Entries ──
        $journalLines = DB::table('journal_entry_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
            ->leftJoin('gl_accounts', 'gl_accounts.id', '=', 'journal_entry_lines.gl_account_id')
            ->where('journal_entries.company_id', $companyId)
            ->whereNull('journal_entries.deleted_at')
            ->where('journal_entries.status', '=', 'POSTED')
            ->where('journal_entries.entry_date', '<=', $periodTo)
            ->where(function ($q) {
                // Realized FX is already computed in USD from payments in Section 2;
                // FX_ADJUSTMENT journals are stored in local currency for audit trail.
                $q->whereNull('journal_entries.entry_type')
                  ->orWhere('journal_entries.entry_type', '!=', 'FX_ADJUSTMENT');
            })
            ->when($ignoreClosing, function ($q) {
                $q->where(function ($sub) {
                    $sub->whereNull('journal_entries.entry_type')
                        ->orWhereNotIn('journal_entries.entry_type', ['CLOSING', 'REVERSAL']);
                })->where(function ($sub) {
                    $sub->whereNull('journal_entries.remark')
                        ->orWhereNotIn('journal_entries.remark', ['YEAR_END_CLOSING', 'YEAR_END_CLOSING_REVERSAL']);
                })->where(function ($sub) {
                    $sub->whereNull('journal_entries.description')
                        ->orWhere('journal_entries.description', 'NOT LIKE', '%Year-End Closing%');
                });
            })
            ->when($officeId, fn($q) => $q->where('journal_entries.office_id', $officeId))
            ->select(
                'journal_entry_lines.*',
                'journal_entries.entry_date',
                'journal_entries.entry_type',
                'gl_accounts.code as acc_code',
                'gl_accounts.name as acc_name',
                'gl_accounts.type as acc_type'
            )
            ->cursor();

        $jePriorNominalNet = 0.0;

        foreach ($journalLines as $line) {
            $lDebit  = (float) ($line->local_debit ?? 0);
            $lCredit = (float) ($line->local_credit ?? 0);
            if ($lDebit <= 0.001 && $lCredit <= 0.001) continue;

            $rawCode = (string) ($line->acc_code ?: '50116');
            $code = AccountingAccountMap::virtualToOfficial($rawCode);

            // Ensure account exists in official 46
            if (!isset($accounts[$code])) {
                if (str_starts_with($code, '4')) {
                    $code = AccountingAccountMap::REV_OTHER;
                } elseif (str_starts_with($code, '5') || str_starts_with($code, '6')) {
                    $code = AccountingAccountMap::EXP_OTHER;
                } elseif (str_starts_with($code, '1')) {
                    $code = AccountingAccountMap::OTHER_AR_INPUT_TAX;
                } elseif (str_starts_with($code, '2')) {
                    $code = AccountingAccountMap::AP_OTHER;
                } else {
                    $code = AccountingAccountMap::PAID_IN_CAPITAL;
                }
            }

            $isBeforePeriod = $line->entry_date < $periodFrom;
            $isNominal = in_array($accounts[$code]['group'], ['Revenue', 'Expenses']);
            $jeYear = (int) date('Y', strtotime($line->entry_date));
            $isJeYearClosed = in_array($jeYear, $activeClosedYears, true) && !$ignoreClosing;

            if ($isBeforePeriod) {
                if ($isNominal) {
                    if (!$isJeYearClosed) {
                        $jePriorNominalNet += ($lCredit - $lDebit);
                    }
                } else {
                    if ($accounts[$code]['type'] === 'debit') {
                        $accounts[$code]['opening_balance'] += ($lDebit - $lCredit);
                    } else {
                        $accounts[$code]['opening_balance'] += ($lCredit - $lDebit);
                    }
                }
            } else {
                $accounts[$code]['debit']  += $lDebit;
                $accounts[$code]['credit'] += $lCredit;
            }
        }

        // ── 5. Retained Earnings (Prior Operational + Journal Net Income) ──
        $priorOperationalNet = ($priorRevSubtotalNet + $priorPayDisc) - ($priorCostSubtotalNet + $priorRecDisc);
        $totalPriorNetIncome = $priorOperationalNet + $jePriorNominalNet;
        $accounts[AccountingAccountMap::RETAINED_EARNINGS]['opening_balance'] += $totalPriorNetIncome;

        // ── 5B. Period-End Revaluation (Chunk 5 Task 8) ──
        // Restate open foreign AR and open foreign AP balances as of periodTo at closing rate
        $getRateAsOf = function(string $curr, string $asOfDate) use ($companyId) {
            $r = \Illuminate\Support\Facades\DB::table('currency_rates')
                ->where('company_id', $companyId)
                ->where('from_currency', $curr)
                ->where('to_currency', 'USD')
                ->where('as_of_date', '<=', $asOfDate)
                ->orderByDesc('as_of_date')
                ->value('rate_internal');
            if ($r && (float)$r > 0) return (float)$r;
            $curRow = \Illuminate\Support\Facades\DB::table('currencies')->where('code', $curr)->first();
            return ($curRow && (float)$curRow->exchange_rate > 0) ? (float)$curRow->exchange_rate : 1.0;
        };

        $openForeignAR = Invoice::reportable()
            ->where('company_id', $companyId)
            ->where('type', 'AR')
            ->where('balance_amount', '>', 0)
            ->where('invoice_date', '<=', $periodTo)
            ->when($officeId, fn($q) => $q->where('office_id', $officeId))
            ->with('currency')
            ->get();

        foreach ($openForeignAR as $inv) {
            $cCode = $inv->currency?->code ?: 'USD';
            if ($cCode === 'USD') continue;
            $openBal = (float) $inv->balance_amount;
            $invRate = (float) ($inv->exchange_rate ?: 1.0);
            $isPrior = $inv->invoice_date < $periodFrom;
            $invYear = (int) date('Y', strtotime($inv->invoice_date));
            $isYearClosed = in_array($invYear, $activeClosedYears, true) && !$ignoreClosing;

            $bookedUSD = $toUSD($openBal, $cCode, $invRate);

            if ($isPrior) {
                // Prior revaluation up to periodFrom
                $priorRate = $getRateAsOf($cCode, $periodFrom);
                if ($priorRate > 0) {
                    $priorRevaluedUSD = round($openBal / $priorRate, 2);
                    $priorDiff = round($priorRevaluedUSD - $bookedUSD, 2);
                    if (abs($priorDiff) > 0.001) {
                        $accounts[AccountingAccountMap::AR_TRADE]['opening_balance'] += $priorDiff;
                        if (!$isYearClosed) {
                            $accounts[AccountingAccountMap::RETAINED_EARNINGS]['opening_balance'] += $priorDiff;
                        }
                    }
                    $bookedUSD = $priorRevaluedUSD;
                }
            }

            // Current period revaluation (from opening to periodTo)
            $closeRate = $getRateAsOf($cCode, $periodTo);
            if ($closeRate <= 0) continue;

            $currentRevaluedUSD = round($openBal / $closeRate, 2);
            $diff = round($currentRevaluedUSD - $bookedUSD, 2);

            if (abs($diff) > 0.001) {
                if ($diff > 0) {
                    $accounts[AccountingAccountMap::AR_TRADE]['debit'] += $diff;
                    $accounts[AccountingAccountMap::REV_OTHER]['credit'] += $diff; // Unrealised FX Gain
                } else {
                    $accounts[AccountingAccountMap::AR_TRADE]['credit'] += abs($diff);
                    $accounts[AccountingAccountMap::EXP_OTHER]['debit'] += abs($diff); // Unrealised FX Loss
                }
            }
        }

        $openForeignAP = Invoice::reportable()
            ->where('company_id', $companyId)
            ->where('type', 'AP')
            ->where('balance_amount', '>', 0)
            ->where('invoice_date', '<=', $periodTo)
            ->when($officeId, fn($q) => $q->where('office_id', $officeId))
            ->with('currency')
            ->get();

        foreach ($openForeignAP as $inv) {
            $cCode = $inv->currency?->code ?: 'USD';
            if ($cCode === 'USD') continue;
            $openBal = (float) $inv->balance_amount;
            $invRate = (float) ($inv->exchange_rate ?: 1.0);
            $isPrior = $inv->invoice_date < $periodFrom;
            $invYear = (int) date('Y', strtotime($inv->invoice_date));
            $isYearClosed = in_array($invYear, $activeClosedYears, true) && !$ignoreClosing;

            $bookedUSD = $toUSD($openBal, $cCode, $invRate);

            if ($isPrior) {
                $priorRate = $getRateAsOf($cCode, $periodFrom);
                if ($priorRate > 0) {
                    $priorRevaluedUSD = round($openBal / $priorRate, 2);
                    $priorDiff = round($bookedUSD - $priorRevaluedUSD, 2); // If booked was more, liability reduced => Gain
                    if (abs($priorDiff) > 0.001) {
                        $accounts[AccountingAccountMap::AP_TRADE]['opening_balance'] -= $priorDiff;
                        if (!$isYearClosed) {
                            $accounts[AccountingAccountMap::RETAINED_EARNINGS]['opening_balance'] += $priorDiff;
                        }
                    }
                    $bookedUSD = $priorRevaluedUSD;
                }
            }

            $closeRate = $getRateAsOf($cCode, $periodTo);
            if ($closeRate <= 0) continue;

            $currentRevaluedUSD = round($openBal / $closeRate, 2);
            $diff = round($bookedUSD - $currentRevaluedUSD, 2); // If booked was more, liability reduced => Gain

            if (abs($diff) > 0.001) {
                if ($diff > 0) {
                    $accounts[AccountingAccountMap::AP_TRADE]['debit'] += $diff;
                    $accounts[AccountingAccountMap::REV_OTHER]['credit'] += $diff; // Unrealised FX Gain
                } else {
                    $accounts[AccountingAccountMap::AP_TRADE]['credit'] += abs($diff);
                    $accounts[AccountingAccountMap::EXP_OTHER]['debit'] += abs($diff); // Unrealised FX Loss
                }
            }
        }

        // ── 6. Compute Closing Balances For All 46 Official Accounts ──
        foreach ($accounts as &$acc) {
            $isDeb = ($acc['type'] === 'debit');
            $activity = $isDeb ? ($acc['debit'] - $acc['credit']) : ($acc['credit'] - $acc['debit']);
            if (in_array($acc['group'], ['Revenue', 'Expenses'])) {
                // Nominal account closing balance reflects period activity
                $acc['closing_balance'] = round($activity, 2);
            } else {
                $acc['closing_balance'] = round($acc['opening_balance'] + $activity, 2);
            }
            $acc['opening_balance'] = round($acc['opening_balance'], 2);
            $acc['debit']           = round($acc['debit'], 2);
            $acc['credit']          = round($acc['credit'], 2);
        }
        unset($acc);

        // ── 7. Calculate Totals & Master Equations ──
        $totalDebits = 0.0;
        $totalCredits = 0.0;
        $totalOpeningDebits = 0.0;
        $totalOpeningCredits = 0.0;
        $totalClosingDebits = 0.0;
        $totalClosingCredits = 0.0;

        foreach ($accounts as $acc) {
            $totalDebits += $acc['debit'];
            $totalCredits += $acc['credit'];

            $opVal = $acc['opening_balance'];
            if ($acc['type'] === 'debit') {
                if ($opVal >= 0) $totalOpeningDebits += $opVal; else $totalOpeningCredits += abs($opVal);
            } else {
                if ($opVal >= 0) $totalOpeningCredits += $opVal; else $totalOpeningDebits += abs($opVal);
            }

            $clVal = $acc['closing_balance'];
            if ($acc['type'] === 'debit') {
                if ($clVal >= 0) $totalClosingDebits += $clVal; else $totalClosingCredits += abs($clVal);
            } else {
                if ($clVal >= 0) $totalClosingCredits += $clVal; else $totalClosingDebits += abs($clVal);
            }
        }

        // Total Revenue & Expenses (USD only, excluding taxes)
        $totalRevenueUSD = 0.0;
        $totalExpensesUSD = 0.0;
        foreach ($accounts as $acc) {
            if ($acc['group'] === 'Revenue') {
                $totalRevenueUSD += $acc['closing_balance'];
            } elseif ($acc['group'] === 'Expenses') {
                $totalExpensesUSD += $acc['closing_balance'];
            }
        }
        $netIncomeUSD = round($totalRevenueUSD - $totalExpensesUSD, 2);

        // Total Cash & Cash Equivalents (10201 Cash on Hand + 10202 Local Bank + 10203 Foreign Bank)
        $cashTotalUSD = round(
            $accounts[AccountingAccountMap::CASH_ON_HAND]['closing_balance'] +
            $accounts[AccountingAccountMap::BANK_LOCAL]['closing_balance'] +
            $accounts[AccountingAccountMap::BANK_FOREIGN]['closing_balance'],
            2
        );

        // Total Assets
        $assetsTotalUSD = 0.0;
        foreach ($accounts as $acc) {
            if ($acc['group'] === 'Assets') {
                // Handle contra-asset (e.g. 10502 Accumulated Depreciation)
                $assetsTotalUSD += ($acc['type'] === 'debit') ? $acc['closing_balance'] : -$acc['closing_balance'];
            }
        }
        $assetsTotalUSD = round($assetsTotalUSD, 2);

        // Total Liabilities
        $liabilitiesTotalUSD = 0.0;
        foreach ($accounts as $acc) {
            if ($acc['group'] === 'Liabilities') {
                $liabilitiesTotalUSD += $acc['closing_balance'];
            }
        }
        $liabilitiesTotalUSD = round($liabilitiesTotalUSD, 2);

        // Total Equity = 30101 (Capital) + 30102 (Retained Earnings) + Net Income (Current Year Earnings)
        $equityTotalUSD = round(
            $accounts[AccountingAccountMap::PAID_IN_CAPITAL]['closing_balance'] +
            $accounts[AccountingAccountMap::RETAINED_EARNINGS]['closing_balance'] +
            $netIncomeUSD,
            2
        );

        $variance = round($assetsTotalUSD - ($liabilitiesTotalUSD + $equityTotalUSD), 2);

        return [
            'period_from'               => $periodFrom,
            'period_to'                 => $periodTo,
            'company_id'                => $companyId,
            'office_id'                 => $officeId,
            'accounts'                  => array_values($accounts),
            'bank_accounts'             => $bankAccountsDetailed,
            'undeposited_cash'          => $accounts[AccountingAccountMap::CASH_ON_HAND],
            'ar_account'                => $accounts[AccountingAccountMap::AR_TRADE],
            'tds_rec_account'           => $accounts[AccountingAccountMap::OTHER_AR_INPUT_TAX],
            'vat_payable_account'       => $accounts[AccountingAccountMap::VAT_PAYABLE],
            'ap_account'                => $accounts[AccountingAccountMap::AP_TRADE],
            'tds_pay_account'           => $accounts[AccountingAccountMap::TAXES_PAYABLE],
            'equity_account'            => $accounts[AccountingAccountMap::PAID_IN_CAPITAL],
            'retained_earnings_account' => $accounts[AccountingAccountMap::RETAINED_EARNINGS],
            'cash_total_usd'            => $cashTotalUSD,
            'assets_total_usd'          => $assetsTotalUSD,
            'liabilities_total_usd'      => $liabilitiesTotalUSD,
            'equity_total_usd'           => $equityTotalUSD,
            'net_income_usd'            => $netIncomeUSD,
            'total_revenue_usd'         => round($totalRevenueUSD, 2),
            'total_expenses_usd'        => round($totalExpensesUSD, 2),
            'total_debits'              => round($totalDebits, 2),
            'total_credits'             => round($totalCredits, 2),
            'total_opening_debits'      => round($totalOpeningDebits, 2),
            'total_opening_credits'     => round($totalOpeningCredits, 2),
            'total_closing_debits'      => round($totalClosingDebits, 2),
            'total_closing_credits'     => round($totalClosingCredits, 2),
            'unmatched_charge_codes'    => array_values(array_unique($unmatchedCodes)),
            'variance'                  => $variance,
            'is_balanced'               => (abs($variance) < 0.005),
        ];
    }

    /**
     * Distribute invoice subtotal across invoice lines and map to official 5-digit GL accounts.
     * Guarantees exact sum matching subtotalUSD with zero cent rounding drift.
     */
    protected function allocateInvoiceLinesToGl($invoice, float $subtotalUSD, string $invType, array &$accounts, string $side, array &$unmatchedCollector): void
    {
        $lines = $invoice->lines ?? collect();
        $isAR = ($invType === 'AR');
        $defaultGl = $isAR ? AccountingAccountMap::REV_OTHER : AccountingAccountMap::EXP_OTHER;

        if ($lines->isEmpty() || abs($subtotalUSD) < 0.001) {
            $accounts[$defaultGl][$side] += $subtotalUSD;
            return;
        }

        $lineSum = $lines->sum('amount');
        if (abs($lineSum) < 0.001) {
            $count = $lines->count();
            $allocated = 0.0;
            foreach ($lines as $idx => $line) {
                if ($idx === $count - 1) {
                    $share = round($subtotalUSD - $allocated, 2);
                } else {
                    $share = round($subtotalUSD / $count, 2);
                    $allocated += $share;
                }
                $gl = AccountingAccountMap::mapChargeCodeToGl($line->charge_code, $invType, $unmatchedCollector);
                $accounts[$gl][$side] += $share;
            }
            return;
        }

        $count = $lines->count();
        $allocated = 0.0;
        foreach ($lines as $idx => $line) {
            if ($idx === $count - 1) {
                $share = round($subtotalUSD - $allocated, 2);
            } else {
                $lineAmount = (float) $line->amount;
                $share = round(($lineAmount / $lineSum) * $subtotalUSD, 2);
                $allocated += $share;
            }
            $gl = AccountingAccountMap::mapChargeCodeToGl($line->charge_code, $invType, $unmatchedCollector);
            $accounts[$gl][$side] += $share;
        }
    }
}
