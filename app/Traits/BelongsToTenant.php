<?php

namespace App\Traits;

use App\Models\Scopes\TenantScope;
use App\Models\Company;
use Illuminate\Database\Eloquent\Builder;

trait BelongsToTenant
{
    /**
     * Boot the trait to attach global tenant scoping and auto-assignment.
     */
    protected static function bootBelongsToTenant()
    {
        static::addGlobalScope(new TenantScope());

        static::creating(function ($model) {
            if (empty($model->company_id) && auth()->check() && auth()->user()->company_id) {
                $model->company_id = auth()->user()->company_id;
            }
        });
    }

    /**
     * Scope a query to exclude tenant global scope (for system-wide background jobs).
     */
    public function scopeWithoutTenant(Builder $query): Builder
    {
        return $query->withoutGlobalScope(TenantScope::class);
    }

    /**
     * Scope a query to a specific tenant company_id explicitly.
     */
    public function scopeForTenant(Builder $query, int $companyId): Builder
    {
        return $query->withoutGlobalScope(TenantScope::class)->where($this->getTable() . '.company_id', $companyId);
    }

    /**
     * Relationship to Company.
     */
    public function company()
    {
        return $this->belongsTo(Company::class);
    }
}
