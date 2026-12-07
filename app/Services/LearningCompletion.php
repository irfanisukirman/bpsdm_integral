<?php

namespace App\Services;

use App\Models\LearningActivity;
use App\Models\LearningProgress;
use App\Models\Participant;
use App\Models\ParticipantCertificate;
use Illuminate\Support\Collection;

class LearningCompletion
{
    public function forParticipant(Participant $participant): array
    {
        $sections = LearningActivity::where('training_id', $participant->training_id)->where('type', 'section')->select('id');
        $activities = LearningActivity::whereIn('parent_id', $sections)->get(['id', 'type', 'completion_mode']);
        $progress = LearningProgress::where('participant_id', $participant->id)
            ->whereIn('learning_activity_id', $activities->pluck('id'))->get()->keyBy('learning_activity_id');

        return $this->summarize($activities, $progress, $participant->certificate);
    }

    public function completedParticipantIds(Collection $participants): Collection
    {
        return $this->byParticipant($participants)->filter(fn ($completion) => $completion['complete'])->keys();
    }

    public function byParticipant(Collection $participants): Collection
    {
        if ($participants->isEmpty()) {
            return collect();
        }

        $activities = LearningActivity::whereIn('training_id', $participants->pluck('training_id')->unique()->all())
            ->whereNotNull('parent_id')->get(['id', 'training_id', 'type', 'completion_mode']);
        $progress = LearningProgress::whereIn('participant_id', $participants->pluck('id')->all())
            ->whereIn('learning_activity_id', $activities->modelKeys())->get()->groupBy('participant_id');
        $participants->loadMissing('certificate');
        $byTraining = $activities->groupBy('training_id');

        return $participants->mapWithKeys(fn (Participant $participant) => [
            $participant->id => $this->summarize(
                $byTraining->get($participant->training_id, collect()),
                $progress->get($participant->id, collect())->keyBy('learning_activity_id'),
                $participant->certificate,
            ),
        ]);
    }

    public function summarize(Collection $activities, Collection $progress, ?ParticipantCertificate $certificate = null): array
    {
        $counted = $activities->filter(fn (LearningActivity $activity) => $activity->countsTowardProgress());
        $total = $counted->count();
        $checked = $counted->filter(fn (LearningActivity $activity) => $activity->isChecked($progress->get($activity->id), $certificate));
        $finished = $checked->count();
        $learningTotal = $counted->where('type', '!=', 'certificate')->count();
        $learningFinished = $checked->where('type', '!=', 'certificate')->count();

        return [
            'counted' => $counted, 'total' => $total, 'finished' => $finished,
            'learning_complete' => $learningTotal > 0 && $learningTotal === $learningFinished,
            'complete' => $total > 0 && $finished === $total,
            'percent' => $total ? intdiv(100 * $finished, $total) : 0,
        ];
    }
}
