<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LearningActivity extends Model
{
    public const TYPES = [
        'file' => 'File Materi', 'video' => 'Video Embed', 'quiz' => 'Kuis',
        'assignment' => 'Penugasan', 'label' => 'Label', 'announcement' => 'Pengumuman', 'image' => 'Gambar',
    ];
    public const TRACKED = ['file', 'video', 'quiz', 'assignment'];
    public const QUIZ_GRADES = ['highest' => 'Nilai Tertinggi', 'average' => 'Rata-rata', 'latest' => 'Percobaan Terakhir'];

    protected $guarded = ['id', 'training_id'];
    protected $casts = ['required' => 'boolean', 'quiz' => 'array', 'due_at' => 'datetime'];

    public function completionMode(): string
    {
        return $this->completion_mode ?? (in_array($this->type, self::TRACKED, true) ? 'auto' : 'none');
    }

    public function isChecked(?LearningProgress $entry): bool
    {
        return match ($this->completionMode()) {
            'manual' => (bool) $entry?->manual_checked,
            'auto' => (bool) $entry?->automatic_checked,
            default => false,
        };
    }

    public function quizAttemptLimit(): ?int
    {
        return !empty($this->quiz['unlimited_attempts']) ? null : (int) ($this->quiz['attempt_limit'] ?? 1);
    }

    public function training()
    {
        return $this->belongsTo(Training::class);
    }

    public function children()
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('position')->orderBy('id');
    }

    public function progress()
    {
        return $this->hasMany(LearningProgress::class);
    }
}
