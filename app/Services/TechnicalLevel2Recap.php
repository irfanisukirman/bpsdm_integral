<?php

namespace App\Services;

use App\Models\LearningActivity;
use App\Models\LearningProgress;
use App\Models\Participant;
use App\Models\Training;
use Illuminate\Support\Collection;

class TechnicalLevel2Recap
{
    public function activities(Training $training): Collection
    {
        return LearningActivity::query()->where('training_id', $training->id)->where('type', 'section')
            ->orderBy('position')->orderBy('id')
            ->with(['children' => fn ($query) => $query->whereIn('type', ['quiz', 'assignment', 'mini_project'])])
            ->get()->flatMap->children;
    }

    public function components(Collection $activities): array
    {
        $hasMultipleProjects = $activities->where('type', 'mini_project')->count() > 1;
        $columns = ['posttest' => 'Posttest', 'participation' => 'Keaktifan'];
        foreach ($activities->whereNull('quiz_phase') as $activity) {
            if ($activity->type === 'mini_project') {
                $suffix = $hasMultipleProjects ? ' / '.$activity->title : '';
                $columns['field_study_'.$activity->id] = 'Presentasi Studi Lapang'.$suffix;
                $columns['mastery_'.$activity->id] = 'Penguasaan Materi'.$suffix;
                $columns['activity_'.$activity->id] = 'Nilai Mini Project'.$suffix;
            } else {
                $columns['activity_'.$activity->id] = $activity->title;
            }
        }
        return $columns;
    }

    public function weights(Training $training, Collection $activities): array
    {
        $components = $this->components($activities);
        $stored = $training->technical_l2_recap['weights'] ?? null;
        if ($stored !== null) return array_intersect_key($stored, $components);

        $weights = ['posttest' => 20, 'participation' => 5];
        $projects = $activities->where('type', 'mini_project');
        if ($projects->count() === 1) {
            $project = $projects->first();
            $weights += [
                'field_study_'.$project->id => 25,
                'mastery_'.$project->id => 10,
                'activity_'.$project->id => 40,
            ];
        }
        return $weights;
    }

    public function rows(Training $training, Collection $activities, array $weights, ?int $passScore): Collection
    {
        $participants = $training->participants()->where('registration_status', 'approved')
            ->with('evaluationL2')->orderBy('name')->orderBy('id')->get();
        $progress = LearningProgress::query()->whereIn('participant_id', $participants->modelKeys())
            ->whereIn('learning_activity_id', $activities->pluck('id'))
            ->get(['participant_id', 'learning_activity_id', 'result', 'summary_scores'])->groupBy('participant_id');
        $weighted = array_filter($weights, fn ($weight) => $weight > 0);

        return $participants->map(function (Participant $participant) use ($progress, $activities, $weighted, $passScore) {
            $entries = $progress->get($participant->id)?->keyBy('learning_activity_id') ?? collect();
            $pretest = $participant->evaluationL2?->pretest;
            $scores = [
                'posttest' => $participant->evaluationL2?->postest,
                'participation' => $participant->participation_score,
            ];
            foreach ($activities as $activity) {
                $entry = $entries->get($activity->id);
                $score = $entry?->result['score'] ?? null;
                if ($activity->type === 'mini_project') {
                    $scores['field_study_'.$activity->id] = $entry?->summary_scores['field_study'] ?? null;
                    $scores['mastery_'.$activity->id] = $entry?->summary_scores['mastery'] ?? null;
                }
                if ($score !== null && $activity->type === 'quiz') {
                    $score = $entry->quizGrade($activity->quiz['grade_method'] ?? 'highest');
                }
                if ($activity->quiz_phase === 'pretest') {
                    $pretest = $score;
                } else {
                    $scores[$activity->quiz_phase ?? 'activity_'.$activity->id] = $score;
                }
            }
            $final = null;
            if (array_sum($weighted) === 100) {
                $total = 0;
                foreach ($weighted as $key => $weight) {
                    if ($scores[$key] === null) {
                        $total = null;
                        break;
                    }
                    $total += (float) $scores[$key] * $weight;
                }
                if ($total !== null) $final = round($total / 100, 2);
            }

            return [
                'participant' => $participant,
                'pretest' => $pretest,
                'scores' => $scores,
                'final' => $final,
                'passed' => $final === null || $passScore === null ? null : $final >= $passScore,
                'predicate' => match (true) {
                    $final === null => null,
                    $final >= 90 => 'Sangat Memuaskan',
                    $final >= 80 => 'Memuaskan',
                    $final >= 70 => 'Cukup Memuaskan',
                    $final >= 60 => 'Kurang Memuaskan',
                    default => 'Tidak Memuaskan',
                },
            ];
        });
    }
}
