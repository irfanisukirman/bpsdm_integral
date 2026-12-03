<?php

namespace App\Services;

use App\Models\LearningActivity;
use App\Models\LearningProgress;
use App\Models\Training;
use Illuminate\Support\Collection;

class PkpLevel2Recap
{
    public function sections(): array
    {
        return config('pkp-level2');
    }

    public function activities(Training $training): Collection
    {
        return LearningActivity::where('training_id', $training->id)
            ->whereIn('type', ['quiz', 'assignment'])->orderBy('position')->orderBy('id')->get();
    }

    public function reportRows(Training $training): Collection
    {
        $meeting = $training->pkp_level2['meeting'] ?? null;

        return $meeting ? collect($meeting['rows'])->keyBy('id') : $this->rows($training);
    }

    public function rows(Training $training): Collection
    {
        $participants = $training->participants()->where('registration_status', 'approved')
            ->with('pkpLevel2Assessment.coach')->orderBy('name')->orderBy('id')->get();
        $activities = $this->activities($training)->keyBy('id');
        $mapping = $training->pkp_level2['academic'] ?? [];
        $progress = LearningProgress::whereIn('participant_id', $participants->modelKeys())
            ->whereIn('learning_activity_id', array_values($mapping))->get(['participant_id', 'learning_activity_id', 'result'])
            ->groupBy('participant_id');
        $sections = $this->sections();
        $rows = $participants->map(function ($participant) use ($sections, $progress, $activities, $mapping) {
            $assessment = $participant->pkpLevel2Assessment;
            $manual = $assessment?->scores ?? [];
            $submitted = $assessment?->submitted_sections ?? [];
            $entries = $progress->get($participant->id)?->keyBy('learning_activity_id') ?? collect();
            $scores = [];
            $totals = [];
            foreach ($sections as $section => $definition) {
                $sum = 0;
                $complete = $section === 'academic' || in_array($section, $submitted, true);
                foreach ($definition['fields'] as $key => [, $weight]) {
                    $score = $manual[$key] ?? null;
                    if ($section === 'academic') {
                        $activity = $activities->get($mapping[$key] ?? null);
                        $entry = $activity ? $entries->get($activity->id) : null;
                        $score = $entry?->result['score'] ?? null;
                        if ($score !== null && $activity->type === 'quiz') {
                            $score = $entry->quizGrade($activity->quiz['grade_method'] ?? 'highest');
                        }
                        $override = $manual['academic_overrides'][$key] ?? null;
                        if ($activity && (int) ($override['activity_id'] ?? 0) === $activity->id) {
                            $score = $override['score'];
                        }
                    }
                    $scores[$key] = $score;
                    if ($score === null) $complete = false;
                    $sum += (float) $score * $weight / 100;
                }
                $totals[$section] = $complete ? round($sum, 2) : null;
            }
            $final = in_array(null, $totals, true) ? null : round(array_sum($totals), 2);

            return [
                'id' => $participant->id, 'name' => $participant->name, 'ndh' => $assessment?->ndh,
                'coach' => $assessment?->coach?->name, 'sociometry_rank' => $assessment?->sociometry_rank,
                'scores' => $scores, 'totals' => $totals, 'final' => $final,
                'predicate' => match (true) {
                    $final === null => null,
                    $final > 90 => 'Sangat Memuaskan',
                    $final > 80 => 'Memuaskan',
                    $final > 70 => 'Baik',
                    $final > 60 => 'Kurang Baik',
                    default => 'Tidak Lulus',
                },
                'rank' => null, 'final_rank' => null,
            ];
        })->keyBy('id');

        $ranked = $rows->whereNotNull('final')->sort(fn ($a, $b) =>
            ($b['final'] <=> $a['final'])
                ?: ((float) ($a['sociometry_rank'] ?? INF) <=> (float) ($b['sociometry_rank'] ?? INF))
                ?: ($a['id'] <=> $b['id'])
        )->values();
        foreach ($ranked as $index => $row) {
            $row['rank'] = $row['final_rank'] = $index + 1;
            $rows->put($row['id'], $row);
        }

        return $rows;
    }

    public function meetingRanks(Collection $ranked, array $top): Collection
    {
        $positions = array_flip($top);

        return $ranked->sortBy(fn ($row) => $positions[$row['id']] ?? (count($top) + $row['rank']))
            ->values()->map(fn ($row, $index) => array_replace($row, ['final_rank' => $index + 1]));
    }
}
