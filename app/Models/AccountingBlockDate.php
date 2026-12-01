<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;
use App\Traits\BelongsToTenant;

class AccountingBlockDate extends Model
{
    use BelongsToTenant;

    protected $table = 'accounting_block_dates';

    protected $fillable = [
        'company_id',
        'office_id',
        'block_date',
        'action',
        'created_by',
    ];

    protected $casts = [
        'block_date' => 'date',
    ];

    public function office()
    {
        return $this->belongsTo(Office::class, 'office_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Determine if a given transaction date is blocked for an office (or globally) for a specific company.
     */
    public static function isDateBlocked(?string $date, ?int $officeId = null, ?int $companyId = null): bool
    {
        if (!$date) return false;

        $companyId = $companyId ?? (auth()->check() ? auth()->user()->company_id : null);
        $targetDate = Carbon::parse($date)->toDateString();

        $latestGlobal = static::withoutGlobalScopes()
            ->when($companyId, fn($q) => $q->where('company_id', $companyId), fn($q) => $q->whereNull('company_id'))
            ->whereNull('office_id')
            ->orderByDesc('id')
            ->first();

        // 1. Check for specific office block / unblock (takes precedence when newer than global rule)
        if ($officeId) {
            $latestOffice = static::withoutGlobalScopes()
                ->when($companyId, fn($q) => $q->where('company_id', $companyId), fn($q) => $q->whereNull('company_id'))
                ->where('office_id', $officeId)
                ->orderByDesc('id')
                ->first();
            if ($latestOffice) {
                if ($latestOffice->action === 'BLOCK' && $latestOffice->block_date?->toDateString() >= $targetDate) {
                    return true;
                }
                if ($latestOffice->action === 'UNBLOCK' && (!$latestGlobal || $latestOffice->id > $latestGlobal->id)) {
                    return false;
                }
            }
        }

        // 2. Check for global all-offices block (office_id is null)
        if ($latestGlobal && $latestGlobal->action === 'BLOCK' && $latestGlobal->block_date?->toDateString() >= $targetDate) {
            return true;
        }

        return false;
    }
}
