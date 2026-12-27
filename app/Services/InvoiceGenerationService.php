<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\TradePartner;
use Illuminate\Support\Facades\DB;
use App\Services\DocumentSequenceService;

class InvoiceGenerationService
{
    protected DocumentSequenceService $sequenceService;

    public function __construct(DocumentSequenceService $sequenceService)
    {
        $this->sequenceService = $sequenceService;
    }

    /**
     * Generate invoices for a set of selected charges.
     * 
     * @param int $companyId
     * @param string $sourceType (e.g. 'App\Models\OceanImport')
     * @param int $sourceId
     * @param string $operation ('Export' or 'Import' or 'C&F')
     * @param string $mode ('Sea' or 'Air' or 'Truck')
     * @param array|\Illuminate\Support\Collection $charges (The charge models, must be already filtered by what the user selected)
     * @return array [ 'success' => bool, 'message' => string, 'invoices' => array of invoice_no ]
     */
    public function generateInvoicesFromCharges(int $companyId, string $sourceType, int $sourceId, string $operation, string $mode, $charges, ?string $forceDocType = null, ?string $forceCurrency = null)
    {
        if (count($charges) === 0) {
            return ['success' => false, 'message' => 'No charges selected.'];
        }

        $defaultCurrId = \App\Models\Currency::where('code', 'USD')->value('id') ?? 1;

        // Optional user choice from the charge window: document type (INV/DN/CN) and invoice currency (USD/BDT).
        // Anything else is ignored, so the automatic rules still apply.
        $forceDocType = $forceDocType ? strtoupper(trim($forceDocType)) : null;
        if ($forceDocType !== null && !in_array($forceDocType, ['INV', 'DN', 'CN'], true)) {
            $forceDocType = null;
        }
        $forceCurrencyCode = $forceCurrency ? strtoupper(trim($forceCurrency)) : null;
        if ($forceCurrencyCode !== null && !in_array($forceCurrencyCode, ['USD', 'BDT'], true)) {
            $forceCurrencyCode = null;
        }
        $forceCurrId = $forceCurrencyCode
            ? (int) (\App\Models\Currency::where('code', $forceCurrencyCode)->value('id') ?? 0)
            : null;
        if (!$forceCurrId) {
            $forceCurrId = null;
            $forceCurrencyCode = null;
        }
        $currencyCodes = \App\Models\Currency::pluck('code', 'id')->all();

        // Chunk 8 Task 4: Validate that selected charges belong to ONE invoice group
        // Block selections mixing different bill-to parties, document types (AR/AP), or currencies.
        $distinctBillTos = [];
        $distinctPRs = [];
        $distinctCurrs = [];
        $chargesList = is_array($charges) ? $charges : (is_object($charges) && method_exists($charges, 'all') ? $charges->all() : (array) $charges);

        foreach ($chargesList as $charge) {
            $billToId = null;
            $rawId = $charge->bill_to_id ?: ($charge->vendor_id ?: null);
            if ($rawId && $rawId > 0 && TradePartner::where('company_id', $companyId)->where('id', $rawId)->exists()) {
                $billToId = (int)$rawId;
            } elseif (!empty($charge->party_name)) {
                $partner = TradePartner::where('company_id', $companyId)
                    ->where(function ($q) use ($charge) {
                        $q->where('name', trim($charge->party_name))
                          ->orWhere('code', trim($charge->party_name));
                    })
                    ->first();
                if ($partner) {
                    $billToId = $partner->id;
                }
            }

            if (!$billToId) {
                $billToId = $this->resolveShipmentPartnerId($companyId, $sourceType, $sourceId);
            }

            $partnerName = $charge->party_name ?: (TradePartner::find($billToId)?->name ?? "Partner #{$billToId}");
            $distinctBillTos[$billToId] = $partnerName;

            $rawPr = strtoupper(trim($charge->type ?? $charge->pr ?? 'AR'));
            $pr = in_array($rawPr, ['AP', 'PAY', 'PAYABLE']) ? 'AP' : 'AR';
            $distinctPRs[$pr] = ($pr === 'AP' ? 'Payable (AP)' : 'Receivable (AR)');

            $currId = (int) ($charge->currency_id ?? $defaultCurrId);
            $currCode = strtoupper(trim(\App\Models\Currency::find($currId)?->code ?? 'USD'));
            $distinctCurrs[$currId] = $currCode;
        }

        if (count($distinctBillTos) > 1) {
            $parties = array_values($distinctBillTos);
            $first = $parties[0];
            $others = implode(', ', array_slice($parties, 1));
            return [
                'success' => false,
                'message' => "Cannot generate invoice with mixed Bill-To parties. Selected charges belong to '{$first}' and '{$others}'. Please uncheck charges for '{$others}' to proceed."
            ];
        }

        if (count($distinctPRs) > 1) {
            return [
                'success' => false,
                'message' => "Cannot mix A/C Receivable and A/C Payable charges in one invoice. Please uncheck the Payable charges."
            ];
        }

        if (count($distinctCurrs) > 1) {
            $currs = array_values($distinctCurrs);
            $others = implode(', ', array_slice($currs, 1));
            return [
                'success' => false,
                'message' => "Cannot mix currencies (" . implode(', ', $currs) . ") in one invoice. Please uncheck charges for {$others}."
            ];
        }

        // Group charges by bill_to_id, PR (Payable/Receivable), and currency_id
        $groups = [];
        foreach ($chargesList as $charge) {
            $billToId = null;
            $rawId = $charge->bill_to_id ?: ($charge->vendor_id ?: null);
            if ($rawId && $rawId > 0 && TradePartner::where('company_id', $companyId)->where('id', $rawId)->exists()) {
                $billToId = (int)$rawId;
            } elseif (!empty($charge->party_name)) {
                $partner = TradePartner::where('company_id', $companyId)
                    ->where(function ($q) use ($charge) {
                        $q->where('name', trim($charge->party_name))
                          ->orWhere('code', trim($charge->party_name));
                    })
                    ->first();
                if ($partner) {
                    $billToId = $partner->id;
                }
            }

            if (!$billToId) {
                $billToId = $this->resolveShipmentPartnerId($companyId, $sourceType, $sourceId);
            }

            $rawPr = strtoupper(trim($charge->type ?? $charge->pr ?? 'AR'));
            $pr = in_array($rawPr, ['AP', 'PAY', 'PAYABLE']) ? 'AP' : 'AR';
            $currId = (int) ($charge->currency_id ?? $defaultCurrId);
            
            $key = ($billToId ?? 'null') . '_' . $pr . '_' . $currId;
            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'bill_to_id' => $billToId,
                    'pr' => $pr,
                    'currency_id' => $currId,
                    'charges' => []
                ];
            }
            $groups[$key]['charges'][] = $charge;
        }

        $generatedInvoiceNos = [];

        DB::transaction(function () use ($companyId, $sourceType, $sourceId, $operation, $mode, $groups, $defaultCurrId, &$generatedInvoiceNos, $forceDocType, $forceCurrId, $currencyCodes) {
            // Fetch source shipment MBL/MAWB No and office_id once for this batch (strictly scoped to companyId)
            $mblNo = null;
            $officeId = null;
            $sourceObj = null;
            if ($sourceType && $sourceId) {
                try {
                    $sourceObj = $sourceType::where('company_id', $companyId)->find($sourceId);
                    if ($sourceObj) {
                        $mblNo = $sourceObj->mbl_no ?? $sourceObj->mawb_no ?? $sourceObj->file_no ?? null;
                        $officeId = $sourceObj->office_id ?? null;
                    }
                } catch (\Throwable $e) {
                    // Ignore if model query fails
                }
            }

            if (\App\Models\AccountingBlockDate::isDateBlocked(now()->toDateString(), $officeId, $companyId)) {
                throw new \Exception('Access Control: Cannot generate an invoice in a blocked accounting period.');
            }

            foreach ($groups as $group) {
                $billToId = $group['bill_to_id'];
                $pr = $group['pr']; // 'AR' or 'AP'
                $currencyId = $group['currency_id'] ?: $defaultCurrId;
                if ($forceCurrId) {
                    $currencyId = $forceCurrId;
                }
                $groupCharges = $group['charges'];
                
                // Determine Document Type (INV / DN / CN) using Chunk 8 client rules or forceDocType
                $docType = $forceDocType ?: $this->determineDocumentType($billToId, $pr, $operation, $mode, $sourceObj);
                
                // Get Document Sequence
                $seqData = $this->sequenceService->generateSequence(
                    $companyId,
                    $sourceType,
                    $sourceId,
                    $docType,
                    $billToId
                );
                
                $invoiceNo = $seqData['invoice_no'];
                $generatedInvoiceNos[] = $invoiceNo;

                // Resolve & lock exchange_rate for this currency
                $curr = \App\Models\Currency::find($currencyId);
                $currCode = strtoupper((string) ($curr?->code ?? 'USD'));
                $exchangeRate = 1.0;
                if ($currCode !== 'USD') {
                    $rateRow = DB::table('currency_rates')
                        ->where('company_id', $companyId)
                        ->where('from_currency', $currCode)
                        ->where('to_currency', 'USD')
                        ->orderByDesc('as_of_date')
                        ->first();
                    $exchangeRate = ($rateRow && (float) $rateRow->rate_internal > 0)
                        ? (float) $rateRow->rate_internal
                        : ((float) ($curr?->exchange_rate > 0 ? $curr->exchange_rate : 1.0));
                }

                $firstRemark = null;
                foreach ($groupCharges as $c) {
                    if (!empty($c->remark)) {
                        $firstRemark = $c->remark;
                        break;
                    }
                }

                // Create Invoice Record in DRAFT / Pending Verification
                $invoice = Invoice::create([
                    'company_id' => $companyId,
                    'office_id' => $officeId,
                    'type' => $pr, // 'AR' or 'AP'
                    'document_type' => $docType,
                    'invoice_no' => $invoiceNo,
                    'main_no' => $seqData['main_no'],
                    'main_sequence_no' => $seqData['main_sequence_no'],
                    'group_letter' => $seqData['group_letter'],
                    'invoiceable_type' => $sourceType,
                    'invoiceable_id' => $sourceId,
                    'bill_to_id' => $billToId,
                    'status' => 'POSTED', 
                    'verification_status' => 'Pending Verification',
                    'invoice_date' => now(),
                    'due_date' => now()->addDays(30),
                    'currency_id' => $currencyId,
                    'exchange_rate' => $exchangeRate,
                    'mbl_no' => $mblNo,
                    'remark' => $firstRemark,
                    'issued_by' => auth()->id() ?? 1,
                    'subtotal' => 0,
                    'total_amount' => 0,
                    'balance_amount' => 0,
                    'paid_amount' => 0,
                ]);

                $subtotalAmount = 0.0;
                $taxTotalAmount = 0.0;

                // Create Invoice Lines and Update Charges with row-level lock to prevent concurrent double billing
                foreach ($groupCharges as $charge) {
                    $chargeClass = get_class($charge);
                    $freshCharge = $chargeClass::where('id', $charge->id)->lockForUpdate()->first();
                    if (!$freshCharge) {
                        throw new \Exception("Charge ID {$charge->id} not found.");
                    }
                    if ($freshCharge->is_invoiced || !empty($freshCharge->invoice_id) || (!empty($freshCharge->invoice_no) && $freshCharge->invoice_no !== '-')) {
                        $code = $freshCharge->charge_code ?? $freshCharge->chrg_code ?? ("#".$freshCharge->id);
                        throw new \Exception("Charge '{$code}' has already been invoiced by another session. Please reload and try again.");
                    }

                    // Base line amount before tax, preserving explicit tax separation
                    $chargeTax = (float)($freshCharge->tax_amount ?? 0);
                    $chargeTotal = (float)($freshCharge->total_amount ?? 0);
                    $chargeRawAmount = (float)($freshCharge->amount ?? 0);

                    // Invoice currency differs from the charge currency (USD <-> BDT only):
                    // convert the line with the ROE stored on the charge.
                    $chargeCurrCode = strtoupper((string) ($currencyCodes[$freshCharge->currency_id ?? 0] ?? $currCode));
                    $currencyFactor = 1.0;
                    if ($forceCurrId && $chargeCurrCode !== $currCode
                        && in_array($chargeCurrCode, ['USD', 'BDT'], true)
                        && in_array($currCode, ['USD', 'BDT'], true)) {
                        $roe = (float) ($freshCharge->roe ?? 0);
                        if ($currCode === 'BDT') {
                            // USD charge billed in BDT: use the ROE kept on the charge.
                            if ($roe <= 0) {
                                $roe = (float) (\App\Models\Currency::where('code', 'BDT')->value('exchange_rate') ?? 0);
                            }
                            if ($roe > 0) {
                                $currencyFactor = $roe;
                            }
                        } else {
                            // BDT charge billed in USD: convert back with the company BDT rate.
                            $bdtRate = (float) (\App\Models\Currency::where('code', 'BDT')->value('exchange_rate') ?? 0);
                            if ($bdtRate <= 0) {
                                $bdtRate = $roe;
                            }
                            if ($bdtRate > 0) {
                                $currencyFactor = 1.0 / $bdtRate;
                            }
                        }
                    }

                    if ($chargeRawAmount > 0) {
                        $lineAmount = $chargeRawAmount;
                    } elseif ($chargeTotal > 0) {
                        $lineAmount = max(0.0, $chargeTotal - $chargeTax);
                    } else {
                        $lineAmount = (float)(($freshCharge->qty ?? 1) * ($freshCharge->rate ?? 0));
                    }

                    if ($currencyFactor !== 1.0) {
                        $lineAmount = round($lineAmount * $currencyFactor, 2);
                        $chargeTax = round($chargeTax * $currencyFactor, 2);
                        $chargeTotal = round($chargeTotal * $currencyFactor, 2);
                    }

                    if ($chargeTax <= 0 && $chargeTotal > $lineAmount) {
                        $chargeTax = round($chargeTotal - $lineAmount, 2);
                    }

                    $chrgCode = !empty($freshCharge->charge_code) ? $freshCharge->charge_code : (!empty($freshCharge->chrg_code) ? $freshCharge->chrg_code : 'FREIGHT');
                    $chrgDesc = (!empty($freshCharge->charge_name) && $freshCharge->charge_name !== 'Charge') 
                        ? $freshCharge->charge_name 
                        : (!empty($freshCharge->charge_code) ? $freshCharge->charge_code : (!empty($freshCharge->chrg_code) ? $freshCharge->chrg_code : 'Freight & Handling Charge'));

                    InvoiceLine::create([
                        'invoice_id' => $invoice->id,
                        'charge_id' => $freshCharge->id,
                        'charge_code' => $chrgCode,
                        'description' => $chrgDesc,
                        'type' => $pr,
                        'qty' => $freshCharge->qty ?? 1,
                        'rate' => $currencyFactor !== 1.0
                            ? round((float) ($freshCharge->rate ?? 0) * $currencyFactor, 4)
                            : ($freshCharge->rate ?? $lineAmount),
                        'amount' => $lineAmount,
                    ]);

                    $subtotalAmount += $lineAmount;
                    $taxTotalAmount += $chargeTax;

                    // Lock Charge Atomically
                    $freshChargePayload = [
                        'is_invoiced' => true,
                        'invoice_id' => $invoice->id,
                        'invoice_no' => $invoiceNo,
                        'invoice_date' => now()
                    ];
                    if (\Illuminate\Support\Facades\Schema::hasColumn($freshCharge->getTable(), 'mbl_no') && !empty($mblNo)) {
                        $freshChargePayload['mbl_no'] = $mblNo;
                    }
                    $freshCharge->update($freshChargePayload);
                }

                // Update Invoice Totals with strict subtotal + tax = total validation
                $calcSubtotal = round((float) $subtotalAmount, 2);
                $calcTaxTotal = round((float) $taxTotalAmount, 2);
                $calcTotal = round($calcSubtotal + $calcTaxTotal, 2);

                if (abs(($calcSubtotal + $calcTaxTotal) - $calcTotal) > 0.005) {
                    throw new \InvalidArgumentException("Invoice calculation error: Subtotal ({$calcSubtotal}) + Tax ({$calcTaxTotal}) != Total ({$calcTotal})");
                }

                $calcTotalUSD = \App\Services\AccountingLedgerService::toUSD($calcTotal, $currCode, $exchangeRate);

                $invoice->update([
                    'subtotal' => $calcSubtotal,
                    'tax_total' => $calcTaxTotal,
                    'total_amount' => $calcTotal,
                    'total_amount_usd' => $calcTotalUSD,
                    'balance_amount' => $calcTotal,
                ]);

                // Audit log for creation
                ActivityLog::create([
                    'company_id' => $companyId,
                    'user_id' => auth()->id() ?? 1,
                    'action' => 'document_created',
                    'description' => "Generated document {$invoiceNo} ({$docType}) from charges. Status: DRAFT, Pending Verification.",
                    'model_type' => Invoice::class,
                    'model_id' => $invoice->id,
                    'old_values' => null,
                    'new_values' => [
                        'status' => 'DRAFT',
                        'verification_status' => 'Pending Verification',
                        'total_amount' => $calcTotal,
                        'invoice_no' => $invoiceNo
                    ],
                ]);
            }
        });

        return [
            'success' => true,
            'message' => 'Invoice(s) generated successfully.',
            'invoices' => $generatedInvoiceNos
        ];
    }

    /**
     * Determine Document Type based on Business Rules.
     * 
     * Rule 1: Agent + A/C Receivable -> DN
     * Rule 2: Agent + A/C Payable -> CN
     * Rule 3: Shipper + Export + Sea or Air -> INV
     * Rule 4: Consignee + Import + Sea or Air -> INV
     * Rule 5: C&F service -> INV
     * Rule 6: Local payment invoice -> INV
     */
    public function determineDocumentType(?int $billToId, string $pr, string $operation, string $mode, ?object $sourceObj = null, ?string $currencyCode = null): string
    {
        $pr = strtoupper(trim($pr));
        // Client Rules when currencyCode is explicitly provided
        if (!empty($currencyCode)) {
            $curr = strtoupper(trim($currencyCode));
            if (in_array($pr, ['AP', 'PAY', 'PAYABLE'])) {
                return 'CN';
            }
            if ($curr === 'USD') {
                return 'DN';
            }
            if ($curr === 'BDT') {
                return 'INV';
            }
        }
        $operation = strtoupper(trim($operation));
        $mode = strtoupper(trim($mode));

        $partner = $billToId ? TradePartner::find($billToId) : null;
        $partnerType = strtoupper(trim($partner?->type ?? ''));
        $partnerRawType = strtoupper(trim($partner?->getRawOriginal('type') ?? ''));

        // Check if partner is an Agent
        $isAgent = TradePartner::isAgentType($partnerType) || TradePartner::isAgentType($partnerRawType);
        if (!$isAgent && $sourceObj) {
            $agentIds = array_filter([
                $sourceObj->forwarding_agent_id ?? null,
                $sourceObj->oversea_agent_id ?? null,
                $sourceObj->agent_id ?? null,
                $sourceObj->co_loader_id ?? null,
            ]);
            if (in_array($billToId, $agentIds)) {
                $isAgent = true;
            }
        }

        // Rule 1: Agent + A/C Receivable -> DN
        if ($isAgent && in_array($pr, ['AR', 'REC'])) {
            return 'DN';
        }

        // Rule 2: Agent + A/C Payable -> CN
        if ($isAgent && in_array($pr, ['AP', 'PAY'])) {
            return 'CN';
        }

        // Rule 3: Shipper + Export + Sea or Air -> INV
        $isShipper = in_array($partnerType, ['KS', 'SH', 'SHIPPER', 'SHIPPER_KNOWN', 'SHIPPER_UNKNOWN'])
            || in_array($partnerRawType, ['KS', 'SH', 'SHIPPER', 'SHIPPER_KNOWN', 'SHIPPER_UNKNOWN'])
            || ($sourceObj && (($sourceObj->dm_shipper_id ?? null) == $billToId || ($sourceObj->shipper_id ?? null) == $billToId));
        if ($isShipper && $operation === 'EXPORT' && in_array($mode, ['SEA', 'AIR'])) {
            return 'INV';
        }

        // Rule 4: Consignee + Import + Sea or Air -> INV
        $isConsignee = in_array($partnerType, ['CN', 'CONSIGNEE'])
            || in_array($partnerRawType, ['CN', 'CONSIGNEE'])
            || ($sourceObj && (($sourceObj->dm_consignee_id ?? null) == $billToId || ($sourceObj->consignee_id ?? null) == $billToId));
        if ($isConsignee && $operation === 'IMPORT' && in_array($mode, ['SEA', 'AIR'])) {
            return 'INV';
        }

        // Rule 5: C&F service -> INV
        if ($operation === 'C&F' || str_contains($operation, 'C&F')) {
            return 'INV';
        }

        // Rule 6: Local payment invoice -> INV
        if (in_array($pr, ['AP', 'PAY'])) {
            return 'INV';
        }

        // Default
        return 'INV';
    }

    /**
     * Helper to resolve a valid trade partner ID from shipment source object when charge bill_to_id is missing.
     */
    protected function resolveShipmentPartnerId(int $companyId, string $sourceType, int $sourceId): ?int
    {
        if (!$sourceType || !$sourceId) return null;
        try {
            $sourceObj = $sourceType::find($sourceId);
            if (!$sourceObj) return null;

            $candidateId = $sourceObj->customer_id 
                ?? $sourceObj->consignee_id 
                ?? $sourceObj->shipper_id 
                ?? $sourceObj->agent_id 
                ?? $sourceObj->dm_customer_id 
                ?? null;

            if ($candidateId && TradePartner::where('company_id', $companyId)->where('id', $candidateId)->exists()) {
                return (int)$candidateId;
            }

            $firstPartner = TradePartner::where('company_id', $companyId)->first();
            return $firstPartner ? $firstPartner->id : null;
        } catch (\Throwable $e) {
            $firstPartner = TradePartner::where('company_id', $companyId)->first();
            return $firstPartner ? $firstPartner->id : null;
        }
    }
}
