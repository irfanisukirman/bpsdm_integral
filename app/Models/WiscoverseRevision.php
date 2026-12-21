<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\UsesWiscoverseDatabase;

class WiscoverseRevision extends Model
{
    use UsesWiscoverseDatabase;

    protected $guarded = ['id'];
    protected $casts = ['snapshot' => 'array'];
    public function actor() { return $this->belongsTo(User::class, 'user_id'); }
}
