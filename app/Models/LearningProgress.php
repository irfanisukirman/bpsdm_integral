<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LearningProgress extends Model
{
    protected $table = 'learning_progress';
    protected $guarded = ['id', 'learning_activity_id'];
    protected $casts = ['result' => 'array'];

    public function quizScores(): array
    {
        return $this->result['scores'] ?? [(float) $this->result['score']];
    }

    public function quizGrade(string $method): float
    {
        $scores = $this->quizScores();

        return match ($method) {
            'average' => round(array_sum($scores) / count($scores), 2),
            'latest' => (float) end($scores),
            default => (float) max($scores),
        };
    }

    public function participant()
    {
        return $this->belongsTo(Participant::class);
    }
}
