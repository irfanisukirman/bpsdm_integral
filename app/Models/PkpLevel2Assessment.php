<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PkpLevel2Assessment extends Model
{
    protected $table = 'pkp_level2_assessments';
    protected $guarded = ['id'];
    protected $casts = ['scores' => 'array', 'submitted_sections' => 'array'];

    public function participant()
    {
        return $this->belongsTo(Participant::class);
    }

    public function coach()
    {
        return $this->belongsTo(User::class, 'coach_user_id');
    }
}
