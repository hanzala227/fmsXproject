<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAccountingPaymentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $companyId = auth()->user()?->company_id ?? 1;
        $cleanMethod = strtoupper(str_replace([' ', '_', '-'], '', (string)$this->input('payment_method')));
        $isCash = $cleanMethod === 'CASH';

        return [
            'payment_no' => [
                'required',
                'string',
                'max:255',
                Rule::unique('payments', 'payment_no')->where('company_id', $companyId),
            ],
            'payment_date' => 'required|date',
            'trade_partner_id' => 'required|exists:trade_partners,id',
            'currency_id' => 'required|exists:currencies,id',
            'exchange_rate' => 'nullable|numeric|min:0.000001',
            'amount' => [
                'required',
                'numeric',
                'min:0.01',
                function ($attribute, $value, $fail) use ($companyId) {
                    $paymentType = $this->input('type');
                    $allocations = collect($this->input('allocations', []))
                        ->filter(fn ($row) => !empty($row['invoice_id']));

                    if ($allocations->count() > 1) {
                        $sumAllocAmount = 0.0;
                        foreach ($allocations as $row) {
                            $allocAmt = (float) ($row['amount'] ?? 0);
                            $allocTds = (float) ($row['tds_tax'] ?? 0);
                            $allocDisc = (float) ($row['discount'] ?? 0);
                            $sumAllocAmount += $allocAmt;

                            if ($allocAmt + $allocTds + $allocDisc <= 0) {
                                $fail('Each selected invoice must have a positive payment, TDS, or discount allocation.');
                                return;
                            }

                            $inv = \App\Models\Invoice::where('company_id', $companyId)->find($row['invoice_id']);
                            if (!$inv) {
                                $fail('Selected invoice does not belong to your company.');
                                return;
                            }

                            if (!in_array(strtoupper($inv->status), ['POSTED', 'PARTIAL', 'PARTIALLY_PAID']) || $inv->verification_status !== 'Verified') {
                                $fail("This document requires verification before payment can be processed.");
                                return;
                            }

                            if ($paymentType === 'RECEIVED' && $inv->type === 'AP') {
                                $fail("Cannot record a RECEIVED payment against an Accounts Payable bill ({$inv->invoice_no}). Use Payment Make instead.");
                                return;
                            }
                            if ($paymentType === 'MADE' && $inv->type === 'AR') {
                                $fail("Cannot record a MADE payment against an Accounts Receivable invoice ({$inv->invoice_no}). Use Payment Receive instead.");
                                return;
                            }

                            if ((float) $inv->total_amount > 0) {
                                $remaining = max(0, round((float) $inv->balance_amount, 2));
                                $payCurrId = (int) ($this->input('currency_id') ?? $inv->currency_id);
                                $nominal = $allocAmt + $allocTds + $allocDisc;

                                if ($payCurrId === (int) $inv->currency_id) {
                                    $rowTotal = $nominal;
                                } else {
                                    $invCurrCode = $inv->currency?->code ?: \Illuminate\Support\Facades\DB::table('currencies')->where('id', $inv->currency_id)->value('code') ?: 'USD';
                                    $payCurrCode = \Illuminate\Support\Facades\DB::table('currencies')->where('id', $payCurrId)->value('code') ?: 'USD';
                                    $effectiveInvRate = ($invCurrCode === 'USD') ? 1.0 : (float) ($inv->exchange_rate ?: 1.0);
                                    $effectivePayRate = ($payCurrCode === 'USD') ? 1.0 : (float) ($this->input('exchange_rate') ?: 1.0);

                                    $rowUsd = $nominal / max(0.000001, $effectivePayRate);
                                    $rowTotal = round($rowUsd * $effectiveInvRate, 2);
                                }

                                if ($rowTotal > $remaining + 0.05) {
                                    $fail("Allocation for invoice {$inv->invoice_no} ({$rowTotal}) exceeds remaining balance ({$remaining}).");
                                    return;
                                }
                            }
                        }

                        if (abs($sumAllocAmount - (float) $value) > 0.02) {
                            $fail("Total payment amount (\${$value}) must equal the sum of invoice allocations (\${$sumAllocAmount}).");
                        }
                        return;
                    }

                    $firstAlloc = $allocations->first();
                    $invoiceId = $firstAlloc['invoice_id'] ?? $this->input('invoice_id');
                    if ($invoiceId) {
                        $invoice = \App\Models\Invoice::where('company_id', $companyId)->find($invoiceId);
                        if (!$invoice) {
                            $fail('Selected invoice does not belong to your company.');
                            return;
                        }

                        if (!in_array(strtoupper($invoice->status), ['POSTED', 'PARTIAL', 'PARTIALLY_PAID']) || $invoice->verification_status !== 'Verified') {
                            $fail("This document requires verification before payment can be processed.");
                            return;
                        }

                        if ($paymentType === 'RECEIVED' && $invoice->type === 'AP') {
                            $fail("Cannot record a RECEIVED payment against an Accounts Payable bill ({$invoice->invoice_no}). Use Payment Make instead.");
                            return;
                        }
                        if ($paymentType === 'MADE' && $invoice->type === 'AR') {
                            $fail("Cannot record a MADE payment against an Accounts Receivable invoice ({$invoice->invoice_no}). Use Payment Receive instead.");
                            return;
                        }

                        if ((float) $invoice->total_amount > 0) {
                            $remaining = max(0, round((float) $invoice->balance_amount, 2));
                            $tds = (float) ($firstAlloc['tds_tax'] ?? $this->input('tds_tax', 0));
                            $discount = (float) ($firstAlloc['discount'] ?? $this->input('discount', 0));
                            $nominalSettlement = (float) $value + $tds + $discount;

                            $payCurrId = (int) ($this->input('currency_id') ?? $invoice->currency_id);

                            if ($payCurrId === (int) $invoice->currency_id) {
                                $totalSettlement = $nominalSettlement;
                            } else {
                                $invCurrCode = $invoice->currency?->code ?: \Illuminate\Support\Facades\DB::table('currencies')->where('id', $invoice->currency_id)->value('code') ?: 'USD';
                                $payCurrCode = \Illuminate\Support\Facades\DB::table('currencies')->where('id', $payCurrId)->value('code') ?: 'USD';
                                $effectiveInvRate = ($invCurrCode === 'USD') ? 1.0 : (float) ($invoice->exchange_rate ?: 1.0);
                                $effectivePayRate = ($payCurrCode === 'USD') ? 1.0 : (float) ($this->input('exchange_rate') ?: 1.0);

                                $currentUsd = $nominalSettlement / max(0.000001, $effectivePayRate);
                                $totalSettlement = round($currentUsd * $effectiveInvRate, 2);
                            }

                            if ($totalSettlement > $remaining + 0.05) {
                                $fail("Total settlement (Payment \${$value} + TDS \${$tds} + Discount \${$discount} = {$totalSettlement} normalized) exceeds remaining invoice balance ({$remaining}). Overpayments must be logged as Customer Advance.");
                            }
                        }
                    }
                }
            ],
            'tds_tax' => 'nullable|numeric|min:0',
            'discount' => 'nullable|numeric|min:0',
            'payment_method' => 'required|string|max:50',
            'reference_no' => 'nullable|string|max:255',
            'remark' => 'nullable|string',
            'type' => 'required|in:RECEIVED,MADE',
            'invoice_id' => [
                'nullable',
                Rule::exists('invoices', 'id')->where(fn($q) => $q->where('company_id', $companyId)),
            ],
            'allocations' => 'nullable|array',
            'allocations.*.invoice_id' => [
                'required_with:allocations',
                Rule::exists('invoices', 'id')->where(fn($q) => $q->where('company_id', $companyId)),
            ],
            'allocations.*.amount' => 'required_with:allocations|numeric|min:0',
            'allocations.*.tds_tax' => 'nullable|numeric|min:0',
            'allocations.*.discount' => 'nullable|numeric|min:0',
            // Payment Make specific fields
            'payment_level' => 'nullable|string|max:20',
            'show_party_on_check' => 'nullable|boolean',
            'check_no' => 'nullable|string|max:100',
            'clear_date' => 'nullable|date',
            'void_date' => 'nullable|date',
            'office_id' => 'nullable|exists:offices,id',
            'bank_id' => ['nullable', 'integer', Rule::exists('banks', 'id')->where('company_id', $companyId)],
            'is_advance' => 'nullable|boolean',
            'bank_name' => [
                $isCash ? 'nullable' : 'required',
                'string',
                'max:200',
                Rule::exists('banks', 'bank_name')->where(function ($q) use ($companyId) {
                    $q->where('company_id', $companyId);
                }),
            ],
            'bank_currency_id' => 'nullable|exists:currencies,id',
        ];
    }

    public function messages(): array
    {
        return [
            'bank_name.required' => 'Bank selection is mandatory from Settings for this payment method.',
            'bank_name.exists' => 'The selected Bank is invalid or not registered in Settings. Please select a valid bank.',
        ];
    }

    /**
     * Enforce Chunk 5 & Chunk 6 Validation Rules:
     * - Chunk 5 Task 6: Non-USD payment requires valid exchange rate and cannot be 1.000000.
     * - Chunk 6 Task 3: Unallocated payments (no invoice) must have is_advance flag set.
     * - Chunk 6 Task 4: Block payments that would make bank or cash account negative (measured in USD).
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            $companyId = auth()->user()?->company_id ?? 1;
            $currId = (int) $this->input('currency_id');
            $currCode = \Illuminate\Support\Facades\DB::table('currencies')->where('id', $currId)->value('code') ?: 'USD';

            // 1. Non-USD exchange rate validation (Chunk 5 Task 6)
            if ($currId && $currId !== 1) {
                $rate = (float) $this->input('exchange_rate');
                if (empty($this->input('exchange_rate')) || $rate <= 0 || abs($rate - 1.0) < 0.000001) {
                    $v->errors()->add(
                        'exchange_rate',
                        'Non-USD payments must specify a valid exchange rate and cannot be 1.000000.'
                    );
                }
            }

            // 2. Unallocated payment requires advance flag (Chunk 6 Task 3)
            $hasInvoices = !empty($this->input('invoice_id')) || collect($this->input('allocations', []))->filter(fn($r) => !empty($r['invoice_id']))->isNotEmpty();
            $isAdvance = filter_var($this->input('is_advance', false), FILTER_VALIDATE_BOOLEAN);
            if (!$hasInvoices && !$isAdvance) {
                $v->errors()->add(
                    'is_advance',
                    'Unallocated payments with no invoice must be explicitly marked as an Advance payment (Customer Advance or Vendor Advance).'
                );
            }

            // 3. Block negative bank/cash balance for MADE payments (Chunk 6 Task 4)
            if ($this->input('type') === 'MADE') {
                $payAmt = (float) $this->input('amount', 0);
                $rate = (float) ($this->input('exchange_rate') ?: 1.0);
                $payAmtUSD = \App\Services\AccountingLedgerService::toUSD($payAmt, $currCode, $rate);

                $cleanMethod = strtoupper(str_replace([' ', '_', '-'], '', (string)$this->input('payment_method')));
                $isCash = $cleanMethod === 'CASH';

                if ($isCash) {
                    $ledger = app(\App\Services\AccountingLedgerService::class)->getLedgerBalances($companyId, now()->toDateString());
                    $cashAvail = 0.0;
                    foreach ($ledger['accounts'] as $acc) {
                        if ($acc['code'] === '10201') {
                            $cashAvail = (float) $acc['closing_balance'];
                            break;
                        }
                    }
                    if ($payAmtUSD > ($cashAvail + 0.005)) {
                        $v->errors()->add(
                            'amount',
                            "Payment of \$" . number_format($payAmtUSD, 2) . " USD exceeds available Cash on Hand (\$" . number_format($cashAvail, 2) . " USD). Negative cash balance is not permitted."
                        );
                    }
                } else {
                    $bankId = $this->input('bank_id');
                    $bankName = $this->input('bank_name');
                    $bank = null;
                    if ($bankId) {
                        $bank = \Illuminate\Support\Facades\DB::table('banks')->where('company_id', $companyId)->where('id', $bankId)->first();
                    } elseif ($bankName) {
                        $bank = \Illuminate\Support\Facades\DB::table('banks')->where('company_id', $companyId)->where('bank_name', trim($bankName))->first();
                    }

                    if ($bank) {
                        $openingUSD = \App\Services\AccountingLedgerService::toUSD($bank->initial_amount, $bank->currency);
                        $recUSD = (float) \Illuminate\Support\Facades\DB::table('payments')
                            ->where('bank_id', $bank->id)
                            ->where('type', 'RECEIVED')
                            ->whereNull('void_date')->whereNull('cancelled_at')->whereNull('deleted_at')
                            ->sum('amount_usd');
                        $priorPayUSD = (float) \Illuminate\Support\Facades\DB::table('payments')
                            ->where('bank_id', $bank->id)
                            ->where('type', 'MADE')
                            ->whereNull('void_date')->whereNull('cancelled_at')->whereNull('deleted_at')
                            ->sum('amount_usd');
                        $availUSD = round($openingUSD + $recUSD - $priorPayUSD, 2);

                        if ($payAmtUSD > ($availUSD + 0.005)) {
                            $v->errors()->add(
                                'amount',
                                "Payment of \$" . number_format($payAmtUSD, 2) . " USD exceeds available balance (\$" . number_format($availUSD, 2) . " USD) of bank account '{$bank->bank_name}'. Negative bank balance is not permitted."
                            );
                        }
                    }
                }
            }
        });
    }
}

