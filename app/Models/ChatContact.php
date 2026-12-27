<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ChatContact extends Model
{
    use HasFactory, BelongsToTenant;

    protected $fillable = [
        'company_id',
        'owner_id',
        'contact_id',
        'nickname',
    ];

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function contact()
    {
        return $this->belongsTo(User::class, 'contact_id');
    }
}