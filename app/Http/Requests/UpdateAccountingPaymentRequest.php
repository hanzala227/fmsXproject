<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAccountingPaymentRequest extends FormRequest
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
        $id = $this->route('accounting_payment') ? $this->route('accounting_payment')->id : null;
        $companyId = auth()->user()?->company_id ?? 1;
        $cleanMethod = strtoupper(str_replace([' ', '_', '-'], '', (string)$this->input('payment_method')));
        $isCash = $cleanMethod === 'CASH';

        return [
            'payment_no' => [
                'required',
                'string',
                'max:255',
                Rule::unique('payments', 'payment_no')->where('company_id', $companyId)->ignore($id),
            ],
            'payment_date' => 'required|date',
            'trade_partner_id' => 'required|exists:trade_partners,id',
            'currency_id' => 'required|exists:currencies,id',
            'exchange_rate' => 'nullable|numeric|min:0.000001',
            'amount' => 'required|numeric|min:0',
            'payment_method' => 'required|string|max:50',
            'reference_no' => 'nullable|string|max:255',
            'remark' => 'nullable|string',
            'type' => 'required|in:RECEIVED,MADE',
            'invoice_id' => 'nullable|exists:invoices,id',
            'bank_id' => ['nullable', 'integer', Rule::exists('banks', 'id')->where('company_id', $companyId)],
            'is_advance' => 'nullable|boolean',
            // Payment Make specific fields
            'payment_level' => 'nullable|string|max:20',
            'show_party_on_check' => 'nullable|boolean',
            'check_no' => 'nullable|string|max:100',
            'clear_date' => 'nullable|date',
            'void_date' => 'nullable|date',
            'office_id' => 'nullable|exists:offices,id',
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

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            $companyId = auth()->user()?->company_id ?? 1;
            $currId = (int) $this->input('currency_id');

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
            $hasInvoices = !empty($this->input('invoice_id'));
            $isAdvance = filter_var($this->input('is_advance', false), FILTER_VALIDATE_BOOLEAN);
            if (!$hasInvoices && !$isAdvance) {
                $v->errors()->add(
                    'is_advance',
                    'Unallocated payments with no invoice must be explicitly marked as an Advance payment (Customer Advance or Vendor Advance).'
                );
            }
        });
    }
}

