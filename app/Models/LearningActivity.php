<?php

namespace App\Models;

use App\Models\Concerns\UsesLearningDatabase;
use Illuminate\Database\Eloquent\Model;

class LearningActivity extends Model
{
    use UsesLearningDatabase;

    public const TYPES = [
        'file' => 'File Materi', 'video' => 'Video', 'interactive_video' => 'Video Interactive', 'quiz' => 'Kuis',
        'certificate' => 'Sertifikat', 'assignment' => 'Penugasan', 'mini_project' => 'Mini Project', 'label' => 'Label',
        'link' => 'Link', 'coaching' => 'Coaching', 'attendance' => 'Absensi',
    ];
    public const TRACKED = ['file', 'video', 'interactive_video', 'quiz', 'assignment', 'mini_project', 'coaching', 'attendance'];
    public const MIN_VIDEO_QUESTIONS = 1;
    public const MAX_VIDEO_ANSWER_OPTIONS = 26;
    public const QUIZ_PHASES = ['pretest' => 'Pretest', 'posttest' => 'Posttest'];
    public const QUIZ_GRADES = ['highest' => 'Nilai Tertinggi', 'average' => 'Rata-rata', 'latest' => 'Percobaan Terakhir'];

    protected $guarded = ['id', 'training_id'];
    protected $casts = [
        'body_is_html' => 'boolean', 'required' => 'boolean', 'quiz' => 'array', 'due_at' => 'datetime',
        'coaching_dates' => 'array',
        'coaching_requires_approval' => 'boolean',
        'active_from' => 'date', 'active_until' => 'date',
        'attendance_date' => 'date',
    ];

    public function isActiveOn(string $date): bool
    {
        return (!$this->active_from || $this->active_from->toDateString() <= $date)
            && (!$this->active_until || $date <= $this->active_until->toDateString());
    }

    public function requiresCoachingApproval(): bool
    {
        return $this->coaching_requires_approval ?? true;
    }

    public function coachingComplete(array $reports): bool
    {
        return !empty($this->coaching_dates) && collect($this->coaching_dates)
            ->keys()->every(fn ($index) => ($reports[$index + 1]['status'] ?? null) === 'approved');
    }

    public function isAvailableOn(string $date): bool
    {
        $section = self::where('training_id', $this->training_id)->where('type', 'section')->find($this->parent_id);

        return $this->isActiveOn($date) && $section?->isActiveOn($date);
    }

    public function completionMode(): string
    {
        if (!$this->countsTowardProgress()) return 'none';
        return $this->type === 'certificate' || in_array($this->type, self::TRACKED, true) ? 'auto' : 'manual';
    }

    public function countsTowardCompletion(): bool
    {
        return $this->countsTowardProgress() && $this->type !== 'mini_project';
    }

    public function countsTowardProgress(): bool
    {
        return !in_array($this->type, ['section', 'label'], true);
    }

    public function isChecked(?LearningProgress $entry, ?ParticipantCertificate $certificate = null): bool
    {
        if ($this->type === 'certificate') return $certificate?->downloaded_at !== null;

        return match ($this->completionMode()) {
            'manual' => (bool) $entry?->manual_checked,
            'auto' => $entry !== null && ($entry->automatic_checked || $entry->manual_checked
                || (in_array($this->type, ['assignment', 'mini_project'], true) && filled($entry->path))
                || ($this->type === 'quiz' && isset($entry->result['score']))),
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
