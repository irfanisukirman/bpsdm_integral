<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\UsesWiscoverseDatabase;

class WiscoverseComment extends Model
{
    use UsesWiscoverseDatabase;

    protected $guarded = ['id'];
    public function replies() { return $this->hasMany(self::class, 'parent_id'); }
    public function likes() { return $this->belongsToMany(User::class, $this->wiscoverseTable('wiscoverse_comment_likes'), 'comment_id', 'user_id'); }
    public function author() { return $this->belongsTo(User::class, 'user_id'); }
}
