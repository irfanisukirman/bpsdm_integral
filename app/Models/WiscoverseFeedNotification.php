<?php

namespace App\Models;

use App\Models\Concerns\UsesWiscoverseDatabase;
use Illuminate\Database\Eloquent\Model;

class WiscoverseFeedNotification extends Model
{
    use UsesWiscoverseDatabase;

    protected $guarded = ['id'];
    protected $casts = ['read_at'=>'datetime'];

    public function post() { return $this->belongsTo(WiscoversePost::class); }
    public function actor() { return $this->belongsTo(User::class,'actor_id'); }

    public function scopeUnreadFor($query, User $user)
    {
        return $query->where('recipient_id',$user->id)->whereNull('read_at');
    }
}