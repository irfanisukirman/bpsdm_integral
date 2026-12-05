<?php

namespace App\Services;

use App\Models\EvaluationResultL2;
use App\Models\Training;
use Illuminate\Support\Collection;

class ActivityReportLevelTwo
{
    public function __construct(
        private TechnicalLevel2Recap $technical,
        private PkpLevel2Recap $pkp,
    ) {}

    public function build(Training $training, Collection $participants): array
    {
        $program = $training->program_evaluasi;
        $components = collect();

        if ($program === 'Teknis') {
            $activities = $this->technical->activities($training);
            $weights = $this->technical->weights($training, $activities);
            $source = $this->technical->rows($training, $activities, $weights, $training->technical_l2_recap['pass_score'] ?? null);
            $components = collect($this->technical->components($activities))->map(
                fn ($label, $key) => ['label' => $label, 'weight' => $weights[$key] ?? null, 'scores' => $source->pluck('scores.'.$key)]
            );
            $pretests = $source->pluck('pretest');
            $posttests = $source->pluck('scores.posttest');
            $rows = $source->map(fn ($row) => [
                'name' => $row['participant']->name, 'final' => $row['final'],
                'status' => match ($row['passed']) {
                    true => 'Lulus · '.$row['predicate'],
                    false => 'Tidak lulus · '.$row['predicate'],
                    default => $row['predicate'] ?? '-',
                },
                'rank' => null, 'scores' => $row['scores'],
            ]);
            $status = 'Rekap teknis dari Ruang Belajar dan penilaian keaktifan.';
        } else {
            $tests = EvaluationResultL2::whereIn('participant_id', $participants->pluck('id'))->get()->keyBy('participant_id');
            $pretests = $tests->pluck('pretest');
            $posttests = $tests->pluck('postest');
        }

        if ($program === 'PKP') {
            $source = $this->pkp->reportRows($training);
            $official = !empty($training->pkp_level2['meeting']);
            $components = collect($this->pkp->sections())->map(fn ($definition, $key) => [
                'label' => $definition['label'],
                'weight' => array_sum(array_column($definition['fields'], 1)),
                'scores' => $source->pluck('totals.'.$key),
            ]);
            $rows = $source->map(fn ($row) => [
                'name' => $row['name'], 'final' => $row['final'], 'status' => $row['predicate'] ?: '-',
                'rank' => $official ? $row['final_rank'] : null, 'scores' => $row['totals'],
            ]);
            $status = $official ? 'Nilai dan peringkat akhir dari Hasil Rapat PKP.' : 'Rekap sementara PKP. Peringkat akhir menunggu penetapan Hasil Rapat.';
        } elseif ($program !== 'Teknis') {
            $components = collect([
                'pretest' => ['label' => 'Pretest', 'weight' => null, 'scores' => $pretests],
                'postest' => ['label' => 'Posttest', 'weight' => null, 'scores' => $posttests],
            ]);
            $rows = $participants->map(fn ($participant) => [
                'name' => $participant->name, 'final' => null, 'status' => '-', 'rank' => null,
                'scores' => ['pretest' => $tests->get($participant->id)?->pretest, 'postest' => $tests->get($participant->id)?->postest],
            ]);
            $status = 'Rekap penilaian akhir '.$program.' belum tersedia di sistem. Nilai pretest dan posttest yang tercatat ditampilkan sebagai hasil tes.';
        }

        $components = $components->map(fn ($component) => [
            'label' => $component['label'], 'weight' => $component['weight'],
            'average' => $component['scores']->avg(), 'count' => $component['scores']->whereNotNull()->count(),
        ]);
        $differences = $pretests->map(fn ($pre, $index) => $pre !== null && $posttests->get($index) !== null ? $posttests[$index] - $pre : null);
        $final = $rows->pluck('final');

        return [
            'rows' => $rows, 'components' => $components, 'status' => $status,
            'final' => $final->avg(), 'final_count' => $final->whereNotNull()->count(),
            'count' => $rows->filter(fn ($row, $index) => $row['final'] !== null || ($program === 'Teknis' && $pretests->get($index) !== null)
                || collect($row['scores'])->whereNotNull()->isNotEmpty())->count(),
            'pre' => $pretests->avg(), 'post' => $posttests->avg(), 'gain' => $differences->avg(),
        ];
    }
}
