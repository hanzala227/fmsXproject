<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInvoiceRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Prepare inputs for validation.
     * Task 6: The user can never type an invoice number; ignore any invoice_no sent in a request.
     * Financial Integrity: New invoices cannot accept client-supplied paid_amount or balance_amount.
     */
    protected function prepareForValidation(): void
    {
        $this->offsetUnset('invoice_no');
        $this->offsetUnset('paid_amount');
        $this->offsetUnset('balance_amount');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $companyId = auth()->user()?->company_id;
        $billToRule = ['required', 'integer'];
        if ($companyId) {
            $billToRule[] = Rule::exists('trade_partners', 'id')->where('company_id', $companyId);
        } else {
            $billToRule[] = 'exists:trade_partners,id';
        }

        $relatedInvRule = ['nullable', 'integer'];
        if ($companyId) {
            $relatedInvRule[] = Rule::exists('invoices', 'id')->where('company_id', $companyId);
        } else {
            $relatedInvRule[] = 'exists:invoices,id';
        }

        return [
            'invoice_date' => 'required|date',
            'due_date' => 'nullable|date',
            'bill_to_id' => $billToRule,
            'billing_address' => 'nullable|string',
            'invoiceable_type' => 'nullable|string',
            'invoiceable_id' => 'nullable|integer',
            'currency_id' => 'required|exists:currencies,id',
            'subtotal' => 'nullable|numeric|min:0',
            'tax_total' => 'nullable|numeric|min:0',
            'total_amount' => 'required|numeric|min:0',
            'status' => 'nullable|in:DRAFT,POSTED',
            'document_type' => 'nullable|string|in:INV,CN,DN',
            'related_invoice_id' => $relatedInvRule,
            'lines' => 'nullable|array',
            'lines.*.description' => 'nullable|string',
            'lines.*.amount' => 'nullable|numeric',
            'lines.*.rate' => 'nullable|numeric',
            'lines.*.qty' => 'nullable|numeric',
            'lines.*.charge_code' => 'nullable|string',
            'lines.*.type' => 'nullable|string',
            'exchange_rate' => 'nullable|numeric|min:0.000001',
            'type' => 'required|in:AR,AP',
            'payable_to' => 'nullable|string|max:50',
            'office_id' => 'nullable|exists:offices,id',
            'issued_by' => 'nullable|exists:users,id',
            'discount_pct' => 'nullable|numeric|min:0|max:100',
            'tax_pct' => 'nullable|numeric|min:0|max:100',
            'shipping_amount' => 'nullable|numeric|min:0',
            'mbl_no' => 'nullable|string',
            'remark' => 'nullable|string',
            'internal_remark' => 'nullable|string',
            'lines_json' => 'nullable|json',
            'charge_ids' => 'nullable|array',
            'charge_ids.*' => 'exists:charges,id',
            'idempotency_key' => 'nullable|string|max:64',
        ];
    }

    /**
     * Configure the validator instance.
     * Enforce Chunk 3 Rule: subtotal + tax_total must equal total_amount (tolerance 0.005).
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            $subtotal = (float) $this->input('subtotal', 0);
            $taxTotal = (float) $this->input('tax_total', 0);
            $totalAmount = (float) $this->input('total_amount', 0);

            // If subtotal or tax_total are specified, enforce subtotal + tax = total
            if ($this->has('subtotal') || $this->has('tax_total')) {
                if (abs(($subtotal + $taxTotal) - $totalAmount) > 0.005) {
                    $v->errors()->add(
                        'total_amount',
                        "Subtotal (" . number_format($subtotal, 2) . ") + Tax (" . number_format($taxTotal, 2) . ") does not equal Total Amount (" . number_format($totalAmount, 2) . "). Variance: " . round(abs(($subtotal + $taxTotal) - $totalAmount), 2)
                    );
                }
            }

            // Enforce Chunk 5 Task 6: Non-USD documents must have valid exchange rate and cannot be 1.000000
            $currId = (int) $this->input('currency_id');
            if ($currId && $currId !== 1) {
                $rate = (float) $this->input('exchange_rate');
                if (empty($this->input('exchange_rate')) || $rate <= 0 || abs($rate - 1.0) < 0.000001) {
                    $v->errors()->add(
                        'exchange_rate',
                        'Non-USD documents must specify a valid exchange rate and cannot be 1.000000.'
                    );
                }
            }
        });
    }
}
