<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Office extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id',
        'code',
        'name',
        'address',
        'phone',
        'email',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function isSystemDefault(): bool
    {
        return is_null($this->company_id);
    }

    /**
     * Scope offices to current tenant (system defaults + company's custom offices).
     */
    public function scopeForCurrentTenant($query, ?int $companyId = null)
    {
        $user = auth()->user();
        if ($user && $user->isSuperAdmin() && !$companyId) {
            return $query;
        }

        $cid = $companyId ?: ($user?->company_id ?? null);
        if (!$cid) {
            return $query->whereNull('company_id');
        }

        return $query->where(function ($q) use ($cid) {
            $q->whereNull('company_id')->orWhere('company_id', $cid);
        });
    }

    public function tradePartners()
    {
        return $this->hasMany(TradePartner::class, 'sales_office_id');
    }

    public function oceanImports()
    {
        return $this->hasMany(OceanImport::class);
    }

    public function oceanExports()
    {
        return $this->hasMany(OceanExport::class);
    }
}
