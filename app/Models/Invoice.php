<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

use Illuminate\Database\Eloquent\SoftDeletes;

use App\Traits\BelongsToTenant;

class Invoice extends Model
{
    use HasFactory, SoftDeletes, BelongsToTenant;

    protected $fillable = [
        'company_id',
        'invoice_no',
        'invoice_date',
        'due_date',
        'bill_to_id',
        'billing_address',
        'invoiceable_type',
        'invoiceable_id',
        'related_invoice_id',
        'currency_id',
        'exchange_rate',
        'subtotal',
        'tax_total',
        'total_amount',
        'total_amount_usd',
        'paid_amount',
        'balance_amount',
        'status',
        'type',
        'payable_to',
        'office_id',
        'issued_by',
        'discount_pct',
        'tax_pct',
        'shipping_amount',
        'color',
        'internal_remark',
        'verification_status',
        'verified_by',
        'verified_at',
        'rejected_by',
        'rejected_at',
        'reject_reason',
        'cancelled_by',
        'cancelled_at',
        'cancellation_reason',
        'main_no',
        'main_sequence_no',
        'group_letter',
        'document_type',
        'idempotency_key',
        'mbl_no',
        'remark',
        'is_locked',
    ];

    protected $appends = [
        'master_bl_no',
        'house_bl_no',
    ];

    protected $casts = [
        'invoice_date' => 'date',
        'due_date' => 'date',
        'discount_pct' => 'decimal:2',
        'tax_pct' => 'decimal:2',
        'shipping_amount' => 'decimal:2',
        'color' => 'string',
        'cancelled_at' => 'datetime',
        'is_locked' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function ($invoice) {
            if (is_null($invoice->balance_amount) && !is_null($invoice->total_amount)) {
                $invoice->balance_amount = round((float) $invoice->total_amount - (float) ($invoice->paid_amount ?? 0), 2);
            }
        });

        static::saving(function ($invoice) {
            if ($invoice->isDirty(['total_amount', 'currency_id', 'exchange_rate']) || is_null($invoice->total_amount_usd)) {
                $currCode = $invoice->currency?->code ?: \Illuminate\Support\Facades\DB::table('currencies')->where('id', $invoice->currency_id)->value('code');
                $invoice->total_amount_usd = \App\Services\AccountingLedgerService::toUSD($invoice->total_amount, $currCode, $invoice->exchange_rate);
            }
        });
    }

    protected function casts(): array
    {
        return array_merge($this->casts, []);
    }

    public function getInvoiceNoAttribute($value)
    {
        if (empty($value) || $value === 'DRAFT' || ($this->status === 'DRAFT' && empty($this->attributes['main_no']))) {
            return 'DRAFT';
        }
        return $value;
    }

    /**
     * Atomically allocate and assign sequence numbers when an invoice is finalized/generated/posted.
     */
    public function generateFinalNumber(): array
    {
        if (!empty($this->attributes['main_no']) && !empty($this->attributes['invoice_no']) && $this->attributes['invoice_no'] !== 'DRAFT') {
            return [
                'main_no' => $this->attributes['main_no'],
                'main_sequence_no' => $this->main_sequence_no,
                'group_letter' => $this->group_letter,
                'invoice_no' => $this->attributes['invoice_no'],
            ];
        }

        $sequenceService = app(\App\Services\DocumentSequenceService::class);
        $seqData = $sequenceService->generateSequence(
            (int) ($this->company_id ?? auth()->user()?->company_id ?? 1),
            $this->invoiceable_type,
            $this->invoiceable_id ? (int) $this->invoiceable_id : null,
            $this->document_type ?? 'INV',
            $this->bill_to_id ? (int) $this->bill_to_id : null
        );

        $this->updateQuietly([
            'main_no' => $seqData['main_no'],
            'main_sequence_no' => $seqData['main_sequence_no'],
            'group_letter' => $seqData['group_letter'],
            'invoice_no' => $seqData['invoice_no'],
        ]);

        return $seqData;
    }

    public function billTo()
    {
        return $this->belongsTo(TradePartner::class, 'bill_to_id');
    }

    public function currency()
    {
        return $this->belongsTo(Currency::class, 'currency_id');
    }

    public function relatedInvoice()
    {
        return $this->belongsTo(self::class, 'related_invoice_id');
    }

    public function creditNotes()
    {
        return $this->hasMany(self::class, 'related_invoice_id');
    }

    public function getInvoiceableTypeAttribute($value)
    {
        if (empty($value)) {
            return $value;
        }

        // If backslashes were stripped: e.g. AppModelsOceanImport -> App\Models\OceanImport
        if (str_starts_with($value, 'AppModels')) {
            $class = 'App\\Models\\' . substr($value, 9);
            if (class_exists($class)) {
                return $class;
            }
        }

        // If simple class name without namespace: e.g. OceanImport -> App\Models\OceanImport
        if (!str_contains($value, '\\')) {
            $class = 'App\\Models\\' . $value;
            if (class_exists($class)) {
                return $class;
            }
        }

        // If class does not exist, return null to avoid fatal error during morph resolution
        if (!class_exists($value)) {
            return null;
        }

        return $value;
    }

    public function setInvoiceableTypeAttribute($value)
    {
        if (!empty($value) && str_starts_with($value, 'AppModels')) {
            $class = 'App\\Models\\' . substr($value, 9);
            if (class_exists($class)) {
                $value = $class;
            }
        }
        $this->attributes['invoiceable_type'] = $value;
    }

    public function invoiceable()
    {
        return $this->morphTo();
    }

    public function office()
    {
        return $this->belongsTo(Office::class, 'office_id');
    }

    public function issuer()
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function rejecter()
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    public function canceller()
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function lines()
    {
        return $this->hasMany(InvoiceLine::class, 'invoice_id');
    }

    public function payments()
    {
        return $this->hasMany(AccountingPayment::class, 'invoice_id');
    }

    public function hasActiveSettlements(): bool
    {
        return (float)($this->paid_amount ?? 0) > 0 
            || in_array(strtoupper($this->status ?? ''), ['PAID', 'PARTIAL'])
            || $this->payments()->whereNull('void_date')->whereNull('cancelled_at')->exists();
    }

    public function documents()
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    public function getMasterBlNoAttribute()
    {
        if (!empty($this->mbl_no)) {
            return $this->mbl_no;
        }

        try {
            $shipment = $this->invoiceable;
            if ($shipment) {
                return $shipment->mbl_no ?? $shipment->mawb_no ?? null;
            }
        } catch (\Throwable $e) {
            return null;
        }

        return null;
    }

    public function getHouseBlNoAttribute()
    {
        try {
            $shipment = $this->invoiceable;
            if (!$shipment) return null;

            if (isset($shipment->hbl_no)) return $shipment->hbl_no;
            if (isset($shipment->hawb_no)) return $shipment->hawb_no;

            if (method_exists($shipment, 'hbls') && $shipment->relationLoaded('hbls')) {
                $hblNos = $shipment->hbls->map(fn($h) => $h->hbl_no ?? $h->hawb_no ?? null)->filter()->unique()->values();
                if ($hblNos->isNotEmpty()) {
                    return $hblNos->join(', ');
                }
            } elseif (method_exists($shipment, 'hbls')) {
                $hblNos = $shipment->hbls()->get()->map(fn($h) => $h->hbl_no ?? $h->hawb_no ?? null)->filter()->unique()->values();
                if ($hblNos->isNotEmpty()) {
                    return $hblNos->join(', ');
                }
            }
        } catch (\Throwable $e) {
            return null;
        }

        return null;
    }

    public function getShipmentUrlAttribute(): ?string
    {
        try {
            $type = $this->invoiceable_type;
            $id = $this->invoiceable_id;

            if (!$id) {
                $shipment = $this->invoiceable;
                if ($shipment) {
                    $id = $shipment->id;
                    $type = get_class($shipment);
                }
            }

            if (!$id || !$type) {
                $ref = $this->mbl_no ?? $this->master_bl_no ?? null;
                if ($ref) {
                    $oe = \App\Models\OceanExport::where('mbl_no', $ref)->orWhere('file_no', $ref)->orWhere('booking_no', $ref)->first();
                    if ($oe) return route('ocean-export.edit', $oe->id);
                    $oi = \App\Models\OceanImport::where('mbl_no', $ref)->orWhere('file_no', $ref)->first();
                    if ($oi) return route('ocean-import.edit', $oi->id);
                    $ae = \App\Models\AirExport::where('mawb_no', $ref)->orWhere('file_no', $ref)->orWhere('booking_no', $ref)->first();
                    if ($ae) return route('air-export.edit', $ae->id);
                    $ai = \App\Models\AirImport::where('mawb_no', $ref)->orWhere('file_no', $ref)->first();
                    if ($ai) return route('air-import.edit', $ai->id);
                }
                return null;
            }

            if (str_contains($type, 'OceanImport')) {
                return route('ocean-import.edit', $id);
            }
            if (str_contains($type, 'OceanExport')) {
                return route('ocean-export.edit', $id);
            }
            if (str_contains($type, 'AirImport')) {
                return route('air-import.edit', $id);
            }
            if (str_contains($type, 'AirExport')) {
                return route('air-export.edit', $id);
            }
            if (str_contains($type, 'TruckShipment') || str_contains($type, 'Truck')) {
                return route('truck.edit', $id);
            }
            if (str_contains($type, 'OceanBooking')) {
                return route('ocean-bookings.edit', $id);
            }
            if (str_contains($type, 'AirBooking')) {
                return route('air-bookings.edit', $id);
            }
            if (str_contains($type, 'Quotation')) {
                return route('sales.quotations.edit', $id);
            }
            if (str_contains($type, 'WarehouseReceipt')) {
                return route('warehouse.receipts.edit', $id);
            }
            if (str_contains($type, 'WarehouseReceiving')) {
                return route('receiving.edit', $id);
            }
            if (str_contains($type, 'WarehouseShipping')) {
                return route('shipping.edit', $id);
            }
        } catch (\Throwable $e) {
            return null;
        }

        return null;
    }

    public function scopeReportable($query)
    {
        return $query->whereIn('status', ['POSTED', 'PARTIAL', 'PAID'])
            ->where('verification_status', 'Verified')
            ->whereNull('deleted_at')
            ->whereNull('cancelled_at');
    }

    /**
     * Determine if the document has received final approval or is posted/settled.
     */
    public function isApproved(): bool
    {
        return in_array(strtoupper($this->status ?? ''), ['POSTED', 'PARTIAL', 'PAID', 'VOID'])
            || in_array($this->verification_status, ['Verified', 'Cancelled']);
    }

    /**
     * Determine if the document is cancelled or voided.
     */
    public function isCancelled(): bool
    {
        return strtoupper($this->status ?? '') === 'VOID'
            || $this->verification_status === 'Cancelled'
            || !empty($this->cancelled_at);
    }
}
