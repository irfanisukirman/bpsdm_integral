<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InstitutionExternalOption extends Model
{
    public const KINDS = [
        'ministry' => 'Kementerian',
        'outside_province' => 'Luar Jawa Barat',
    ];

    protected $fillable = ['kind', 'name', 'is_active'];
    protected $casts = ['is_active' => 'boolean'];

    public function users()
    {
        return $this->hasMany(User::class);
    }
}
