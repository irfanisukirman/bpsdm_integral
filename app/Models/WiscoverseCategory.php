<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\UsesWiscoverseDatabase;

class WiscoverseCategory extends Model
{
    use UsesWiscoverseDatabase;

    protected $guarded = ['id'];
}
