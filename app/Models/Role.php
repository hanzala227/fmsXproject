<?php

namespace App\Models;

use BackedEnum;
use Spatie\Permission\Models\Role as SpatieRole;
use Spatie\Permission\Contracts\Role as RoleContract;
use Spatie\Permission\Exceptions\RoleAlreadyExists;
use Spatie\Permission\Exceptions\RoleDoesNotExist;
use Spatie\Permission\Guard;
use function Illuminate\Support\enum_value;

class Role extends SpatieRole
{
    protected $table = 'roles';

    protected $guard_name = 'web';

    protected $fillable = [
        'name',
        'guard_name',
        'company_id',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public static function create(array $attributes = [])
    {
        $attributes['guard_name'] ??= Guard::getDefaultName(static::class);
        $attributes['name'] = enum_value($attributes['name']);

        if (!array_key_exists('company_id', $attributes) && auth()->check() && !auth()->user()->isSuperAdmin()) {
            $attributes['company_id'] = auth()->user()->company_id;
        }

        $companyId = $attributes['company_id'] ?? null;

        $exists = static::where('name', $attributes['name'])
            ->where('guard_name', $attributes['guard_name'])
            ->where(function ($q) use ($companyId) {
                if ($companyId === null) {
                    $q->whereNull('company_id');
                } else {
                    $q->where('company_id', $companyId);
                }
            })
            ->exists();

        if ($exists) {
            throw RoleAlreadyExists::create($attributes['name'], $attributes['guard_name']);
        }

        return static::query()->create($attributes);
    }

    public static function findByName(string|BackedEnum $name, ?string $guardName = null, ?int $companyId = null): RoleContract
    {
        $guardName ??= Guard::getDefaultName(static::class);
        $targetCompanyId = $companyId ?? (auth()->check() ? auth()->user()->company_id : null);

        $query = static::where('name', enum_value($name))
            ->where('guard_name', $guardName);

        if ($targetCompanyId) {
            $role = (clone $query)->where('company_id', $targetCompanyId)->first();
            if ($role) {
                return $role;
            }
        }

        $role = (clone $query)->whereNull('company_id')->first();
        if ($role) {
            return $role;
        }

        $role = (clone $query)->first();
        if ($role) {
            return $role;
        }

        throw RoleDoesNotExist::named(enum_value($name), $guardName);
    }

    public static function firstOrCreate(array $attributes = [], array $values = [])
    {
        if (!array_key_exists('company_id', $attributes) && !array_key_exists('company_id', $values)) {
            $companyId = auth()->check() ? auth()->user()->company_id : null;
            if ($companyId) {
                $attributes['company_id'] = $companyId;
            }
        }

        return static::query()->firstOrCreate($attributes, $values);
    }
}
