<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ContainerType extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_id',
        'code',
        'name',
        'description',
        'ams_type_code',
        'type',
        'teu',
        'is_active',
    ];

    protected $casts = [
        'teu' => 'decimal:2',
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

    public function scopeForCurrentTenant($query, ?int $companyId = null)
    {
        $user = auth()->user();
        if ($user && $user->isSuperAdmin()) {
            $filter = $companyId ?: (request('tenant_id') ?: (request('company_id') ?: session('active_tenant_id')));
            return $filter
                ? $query->where(fn($q) => $q->whereNull('company_id')->orWhere('company_id', (int) $filter))
                : $query;
        }

        $cid = $companyId ?: ($user?->company_id ?? null);
        if ($cid) {
            return $query->where(fn($q) => $q->whereNull('company_id')->orWhere('company_id', (int) $cid));
        }

        // Fail-closed: only system defaults, never other tenants' custom container types
        return $query->whereNull('company_id');
    }
}
