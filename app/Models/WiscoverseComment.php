<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\UsesWiscoverseDatabase;

class WiscoverseComment extends Model
{
    use UsesWiscoverseDatabase;

    protected $guarded = ['id'];
    public function author() { return $this->belongsTo(User::class, 'user_id'); }
}
