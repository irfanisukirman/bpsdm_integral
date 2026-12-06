<?php

namespace App\Services;

use App\Models\LearningActivity;
use App\Models\LearningProgress;
use App\Models\Participant;
use Illuminate\Support\Collection;

class LearningCompletion
{
    public function forParticipant(Participant $participant): array
    {
        $sections = LearningActivity::where('training_id', $participant->training_id)->where('type', 'section')->select('id');
        $activities = LearningActivity::whereIn('parent_id', $sections)->get(['id', 'type', 'completion_mode']);
        $progress = LearningProgress::where('participant_id', $participant->id)
            ->whereIn('learning_activity_id', $activities->pluck('id'))->get()->keyBy('learning_activity_id');

        return $this->summarize($activities, $progress);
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
        $byTraining = $activities->groupBy('training_id');

        return $participants->mapWithKeys(fn (Participant $participant) => [
            $participant->id => $this->summarize(
                $byTraining->get($participant->training_id, collect()),
                $progress->get($participant->id, collect())->keyBy('learning_activity_id')
            ),
        ]);
    }

    public function summarize(Collection $activities, Collection $progress): array
    {
        $counted = $activities->filter(fn (LearningActivity $activity) => $activity->countsTowardProgress());
        $total = $counted->count();
        $finished = $counted->filter(fn (LearningActivity $activity) => $activity->isChecked($progress->get($activity->id)))->count();

        return [
            'counted' => $counted, 'total' => $total, 'finished' => $finished,
            'complete' => $total > 0 && $finished === $total,
            'percent' => $total ? intdiv(100 * $finished, $total) : 0,
        ];
    }
}
