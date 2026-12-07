<?php

namespace App\Models;

use App\Models\Concerns\UsesLearningDatabase;
use Illuminate\Database\Eloquent\Model;

class LearningProgress extends Model
{
    use UsesLearningDatabase;

    protected $table = 'learning_progress';
    protected $guarded = ['id', 'learning_activity_id'];
    protected $casts = [
        'result' => 'array',
        'summary_scores' => 'array',
        'submission_reset' => 'array',
        'automatic_completed_at' => 'datetime',
        'manual_completed_at' => 'datetime',
    ];

    public function markAutomaticCompletion(): void
    {
        $this->automatic_completed_at ??= $this->automatic_checked ? ($this->created_at ?? now()) : now();
        $this->automatic_checked = true;
    }

    public function markManualCompletion(): void
    {
        $this->manual_completed_at ??= $this->manual_checked ? ($this->updated_at ?? now()) : now();
        $this->manual_checked = true;
    }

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
