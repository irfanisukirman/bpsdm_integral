<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LearningProjectGroup extends Model
{
    protected $fillable = ['name', 'grader_user_id', 'participant_ids'];

    protected $casts = ['participant_ids' => 'array'];

    public function grader()
    {
        return $this->belongsTo(User::class, 'grader_user_id');
    }
}
