<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;

use App\Traits\BelongsToTenant;

class AccountingPayment extends Model
{
    use HasFactory, SoftDeletes, BelongsToTenant;

    protected $table = 'payments';

    protected $fillable = [
        'company_id',
        'payment_no',
        'payment_date',
        'trade_partner_id',
        'currency_id',
        'exchange_rate',
        'amount',
        'amount_usd',
        'tds_tax',
        'discount',
        'payment_method',
        'reference_no',
        'remark',
        'type',
        'invoice_id',
        'bank_id',
        'is_advance',
        'payment_level',
        'show_party_on_check',
        'check_no',
        'clear_date',
        'void_date',
        'office_id',
        'bank_name',
        'bank_currency_id',
        'color',
        'cancelled_by',
        'cancelled_at',
        'cancellation_reason',
    ];

    protected $casts = [
        'payment_date' => 'date',
        'clear_date' => 'date',
        'void_date' => 'date',
        'cancelled_at' => 'datetime',
        'show_party_on_check' => 'boolean',
        'tds_tax' => 'decimal:2',
        'discount' => 'decimal:2',
    ];

    public function tradePartner()
    {
        return $this->belongsTo(TradePartner::class, 'trade_partner_id');
    }

    public function currency()
    {
        return $this->belongsTo(Currency::class, 'currency_id');
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class, 'invoice_id');
    }

    public function bank()
    {
        return $this->belongsTo(Bank::class, 'bank_id');
    }

    protected static function booted(): void
    {
        static::saving(function ($payment) {
            if ($payment->isDirty(['amount', 'currency_id', 'exchange_rate']) || is_null($payment->amount_usd)) {
                $currCode = $payment->currency?->code ?: \Illuminate\Support\Facades\DB::table('currencies')->where('id', $payment->currency_id)->value('code');
                $payment->amount_usd = \App\Services\AccountingLedgerService::toUSD($payment->amount, $currCode, $payment->exchange_rate);
            }

            // Auto-resolve bank_id strictly within the payment's company
            if (!empty($payment->bank_name) && empty($payment->bank_id)) {
                $name = trim($payment->bank_name);
                $companyId = $payment->company_id ?: auth()->user()?->company_id;

                if ($companyId) {
                    $bId = \Illuminate\Support\Facades\DB::table('banks')
                        ->where('company_id', $companyId)
                        ->where(function($q) use ($name) {
                            $q->where('bank_name', $name)->orWhere('gl_no', $name);
                        })->value('id');

                    if (!$bId) {
                        $bId = \Illuminate\Support\Facades\DB::table('banks')
                            ->where('company_id', $companyId)
                            ->where(function($q) use ($name) {
                                $q->where('bank_name', 'like', "%{$name}%")->orWhere('gl_no', 'like', "%{$name}%");
                            })->value('id');
                    }

                    if ($bId) {
                        $payment->bank_id = $bId;
                    }
                }
            }
        });
    }

    public function documents()
    {
        return $this->hasMany(PaymentDocument::class, 'payment_id');
    }

    public function memos()
    {
        return $this->hasMany(PaymentMemo::class, 'payment_id');
    }

    public function office()
    {
        return $this->belongsTo(Office::class, 'office_id');
    }

    public function bankCurrency()
    {
        return $this->belongsTo(Currency::class, 'bank_currency_id');
    }

    public function canceller()
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }
}
