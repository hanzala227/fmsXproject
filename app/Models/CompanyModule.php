<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\BelongsToTenant;

class CompanyModule extends Model
{
    use BelongsToTenant;

    protected $fillable = ['company_id', 'module_key'];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }
}
