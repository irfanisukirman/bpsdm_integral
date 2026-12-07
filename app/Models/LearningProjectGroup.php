<?php

namespace App\Models;

use App\Models\Concerns\UsesLearningDatabase;
use Illuminate\Database\Eloquent\Model;

class LearningProjectGroup extends Model
{
    use UsesLearningDatabase;

    protected $fillable = ['name', 'grader_user_id', 'participant_ids'];

    protected $casts = ['participant_ids' => 'array'];

    public function grader()
    {
        return $this->belongsTo(User::class, 'grader_user_id');
    }
}
