<?php

namespace App\Models;

use App\Models\Concerns\UsesLearningDatabase;
use Illuminate\Database\Eloquent\Model;

class LearningActivity extends Model
{
    use UsesLearningDatabase;

    public const TYPES = [
        'file' => 'File Materi', 'video' => 'Video Embed', 'quiz' => 'Kuis',
        'certificate' => 'Sertifikat', 'assignment' => 'Penugasan', 'mini_project' => 'Mini Project', 'label' => 'Label', 'announcement' => 'Pengumuman', 'image' => 'Gambar',
        'link' => 'Link',
    ];
    public const TRACKED = ['file', 'video', 'quiz', 'assignment', 'mini_project'];
    public const QUIZ_PHASES = ['pretest' => 'Pretest', 'posttest' => 'Posttest'];
    public const QUIZ_GRADES = ['highest' => 'Nilai Tertinggi', 'average' => 'Rata-rata', 'latest' => 'Percobaan Terakhir'];

    protected $guarded = ['id', 'training_id'];
    protected $casts = [
        'required' => 'boolean', 'quiz' => 'array', 'due_at' => 'datetime',
        'active_from' => 'date', 'active_until' => 'date',
    ];

    public function isActiveOn(string $date): bool
    {
        return (!$this->active_from || $this->active_from->toDateString() <= $date)
            && (!$this->active_until || $date <= $this->active_until->toDateString());
    }

    public function isAvailableOn(string $date): bool
    {
        $section = self::where('training_id', $this->training_id)->where('type', 'section')->find($this->parent_id);

        return $this->isActiveOn($date) && $section?->isActiveOn($date);
    }

    public function completionMode(): string
    {
        if ($this->type === 'section') return 'none';
        if ($this->type === 'certificate') return 'auto';
        if (in_array($this->completion_mode, ['auto', 'manual'], true)) return $this->completion_mode;

        return in_array($this->type, self::TRACKED, true) ? 'auto' : 'manual';
    }

    public function countsTowardCompletion(): bool
    {
        return !in_array($this->type, ['section', 'mini_project'], true);
    }

    public function countsTowardProgress(): bool
    {
        return $this->type !== 'section';
    }

    public function isChecked(?LearningProgress $entry, ?ParticipantCertificate $certificate = null): bool
    {
        if ($this->type === 'certificate') return $certificate?->downloaded_at !== null;

        return match ($this->completionMode()) {
            'manual' => (bool) $entry?->manual_checked,
            'auto' => $entry !== null && ($entry->automatic_checked || ($this->type === 'mini_project' && filled($entry->path))),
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

    public function projectGroups()
    {
        return $this->hasMany(LearningProjectGroup::class);
    }

    public function progress()
    {
        return $this->hasMany(LearningProgress::class);
    }
}
