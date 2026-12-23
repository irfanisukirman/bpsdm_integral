<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\UsesWiscoverseDatabase;

class WiscoversePost extends Model
{
    use UsesWiscoverseDatabase;

    protected $guarded = ['id'];
    protected $casts = ['responsibility_accepted_at' => 'datetime', 'inline_images' => 'array'];
    public function author() { return $this->belongsTo(User::class, 'user_id'); }
    public function knowledge() { return $this->belongsTo(WiscoverseKnowledge::class); }
    public function comments() { return $this->hasMany(WiscoverseComment::class, 'post_id'); }
    public function likes() { return $this->belongsToMany(User::class, $this->wiscoverseTable('wiscoverse_likes'), 'post_id', 'user_id'); }
    public function saves() { return $this->belongsToMany(User::class, $this->wiscoverseTable('wiscoverse_post_saves'), 'post_id', 'user_id'); }
}
