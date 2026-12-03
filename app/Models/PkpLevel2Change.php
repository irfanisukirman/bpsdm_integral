<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PkpLevel2Change extends Model
{
    protected $table = 'pkp_level2_changes';
    protected $guarded = ['id'];
    protected $casts = ['changes' => 'array'];
}
