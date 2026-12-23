<?php

namespace App\Exports;

use App\Models\LearningActivity;
use App\Models\InstitutionUnit;
use App\Models\LearningProgress;
use App\Models\ParticipantCertificate;
use App\Models\Training;
use Generator;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class LearningProgressSheet extends DefaultValueBinder implements FromGenerator, WithColumnFormatting, WithColumnWidths, WithCustomValueBinder, WithHeadings, WithStrictNullComparison, WithStyles, WithTitle
{
    private const WORKPLACE = "COALESCE(NULLIF(institutions.name, ''), NULLIF(users.instansi, ''), NULLIF(participants.instansi, ''), 'Belum tercatat')";
    private const MUNICIPALITY = "COALESCE(NULLIF(institution_municipalities.name, ''), 'Belum tercatat')";

    private Collection $activities;
    private Collection $activityHeadings;
    private Collection $countedActivities;

    public function __construct(
        private Training $training,
        Collection $sections,
        private bool $byMunicipality,
        private ?string $selectedGroup = null,
        private bool $grades = false,
    )
    {
        $this->activities = $sections->flatMap->children;
        $this->activityHeadings = $sections->flatMap(fn ($section) => $section->children
            ->map(fn (LearningActivity $activity) => $section->title.' / '.$activity->title
                .($activity->countsTowardCompletion() ? '' : ' (Opsional)')));
        $this->countedActivities = $this->activities->filter(fn (LearningActivity $activity) => $activity->countsTowardProgress());
    }

    public static function groupOptions(Training $training, bool $byMunicipality): Collection
    {
        $groupColumn = $byMunicipality ? self::MUNICIPALITY : self::WORKPLACE;

        return self::participants($training)->selectRaw($groupColumn.' AS export_group')
            ->distinct()->orderBy('export_group')->pluck('export_group');
    }

    private static function participants(Training $training)
    {
        return $training->participants()
            ->where('participants.registration_status', 'approved')
            ->leftJoin('users', 'users.id', '=', 'participants.user_id')
            ->leftJoin('institutions', 'institutions.id', '=', 'users.institution_id')
            ->leftJoin('institution_municipalities', 'institution_municipalities.id', '=', 'users.institution_municipality_id');
    }

    public function generator(): Generator
    {
        $groupColumn = $this->byMunicipality ? self::MUNICIPALITY : self::WORKPLACE;
        $participants = self::participants($this->training)
            ->select('participants.id', 'participants.name', 'participants.nip_nik', 'users.institution_id', 'users.institution_unit_id')
            ->selectRaw(self::WORKPLACE.' AS workplace')
            ->selectRaw(self::MUNICIPALITY.' AS workplace_municipality')
            ->orderBy($this->byMunicipality ? 'workplace_municipality' : 'workplace')
            ->orderBy('participants.name')->orderBy('participants.id');
        if ($this->selectedGroup !== null) {
            $participants->whereRaw($groupColumn.' = ?', [$this->selectedGroup]);
        }

        $includesCertificate = $this->activities->contains('type', 'certificate');
        foreach ($participants->lazy(500)->chunk(500) as $batch) {
            $units = InstitutionUnit::whereIn('institution_id', $batch->whereNotNull('institution_unit_id')->pluck('institution_id')->filter()->unique())->get()->keyBy('id');
            $certificates = $includesCertificate ? ParticipantCertificate::whereIn('participant_id', $batch->pluck('id'))
                ->get(['participant_id', 'downloaded_at'])->keyBy('participant_id') : collect();
            $progress = LearningProgress::whereIn('participant_id', $batch->pluck('id'))
                ->whereIn('learning_activity_id', $this->activities->pluck('id'))
                ->get(['participant_id', 'learning_activity_id', 'manual_checked', 'automatic_checked',
                    'manual_completed_at', 'automatic_completed_at', 'created_at', 'updated_at', 'path', 'result'])
                ->groupBy('participant_id');

            foreach ($batch as $participant) {
                $entries = $progress->get($participant->id)?->keyBy('learning_activity_id') ?? collect();
                $certificate = $certificates->get($participant->id);
                $unit = $units->get($participant->institution_unit_id);
                $unitPath = $unit && (int) $unit->institution_id === (int) $participant->institution_id ? $unit->pathNames($units) : [];
                $identity = [
                    $participant->name, $participant->nip_nik,
                    ...($this->byMunicipality
                        ? [$participant->workplace_municipality, $participant->workplace]
                        : [$participant->workplace, $participant->workplace_municipality]),
                    $unitPath[0] ?? null,
                    count($unitPath) > 1 ? implode(' / ', array_slice($unitPath, 1)) : null,
                ];

                if ($this->grades) {
                    yield [...$identity, ...$this->activities->map(
                        fn (LearningActivity $activity) => $this->grade($activity, $entries->get($activity->id), $certificate)
                    )->all()];
                    continue;
                }

                $checked = $this->countedActivities->filter(fn (LearningActivity $activity) => $activity->isChecked($entries->get($activity->id), $certificate));
                $total = $this->countedActivities->count();

                yield [
                    ...$identity,
                    $checked->count(), $total, $total ? $checked->count() / $total : 0,
                    ...$this->activities->map(fn (LearningActivity $activity) =>
                        $this->completionDate($activity, $entries->get($activity->id), $certificate))->all(),
                ];
            }
        }
    }

    private function grade(LearningActivity $activity, ?LearningProgress $entry, ?ParticipantCertificate $certificate): int|float
    {
        return match ($activity->type) {
            'quiz' => isset($entry?->result['score']) ? $entry->quizGrade($activity->quiz['grade_method'] ?? 'highest') : 0,
            'assignment', 'mini_project' => (float) ($entry?->result['score'] ?? 0),
            'attendance' => \App\Services\LearningAttendance::status($entry) === 'hadir' ? 100 : 0,
            default => $activity->isChecked($entry, $certificate) ? 100 : 0,
        };
    }

    private function completionDate(LearningActivity $activity, ?LearningProgress $entry, ?ParticipantCertificate $certificate): ?float
    {
        if (!$activity->isChecked($entry, $certificate)) return null;

        if ($activity->type === 'certificate') {
            return Date::dateTimeToExcel($certificate->downloaded_at->copy()->setTimezone('Asia/Jakarta'));
        }

        $time = $activity->completionMode() === 'manual'
            ? ($entry->manual_completed_at ?? $entry->updated_at)
            : ($entry->automatic_completed_at ?? ($entry->automatic_checked ? $entry->created_at : ($entry->manual_completed_at ?? $entry->updated_at)));

        return $time ? Date::dateTimeToExcel($time->copy()->setTimezone('Asia/Jakarta')) : null;
    }

    public function title(): string
    {
        return $this->grades ? 'Nilai' : 'Penyelesaian';
    }

    public function headings(): array
    {
        return [
            'Nama Peserta', 'NIP/NIK',
            ...($this->byMunicipality
                ? ['Kabupaten/Kota Instansi', 'Perangkat Daerah / Instansi']
                : ['Perangkat Daerah / Instansi', 'Kabupaten/Kota Instansi']),
            'Unit Kerja / Cabang', 'Subunit Kerja',
            ...($this->grades ? [] : [
                'Aktivitas Selesai', 'Total Aktivitas', 'Progres Penyelesaian',
            ]),
            ...$this->activityHeadings->all(),
        ];
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (!is_string($value)) return parent::bindValue($cell, $value);
        $cell->setValueExplicit($value, DataType::TYPE_STRING);

        return true;
    }

    public function columnFormats(): array
    {
        if ($this->grades) return [];

        $formats = ['I' => '0%'];
        foreach ($this->activities->values()->keys() as $index) {
            $formats[Coordinate::stringFromColumnIndex(10 + $index)] = 'dd/mm/yyyy hh:mm "WIB"';
        }
        return $formats;
    }

    public function columnWidths(): array
    {
        $widths = ['A' => 30, 'B' => 23, 'C' => 32, 'D' => 32, 'E' => 30, 'F' => 40];
        if (!$this->grades) $widths += ['G' => 17, 'H' => 17, 'I' => 19];
        $offset = $this->grades ? 7 : 10;
        foreach ($this->activities->values()->keys() as $index) {
            $widths[Coordinate::stringFromColumnIndex($offset + $index)] = 28;
        }
        return $widths;
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->freezePane('G2');
        $sheet->setAutoFilter($sheet->calculateWorksheetDimension());
        $sheet->getStyle('A1:'.$sheet->getHighestColumn().'1')->getAlignment()->setWrapText(true);
        $sheet->getRowDimension(1)->setRowHeight(36);

        return [1 => ['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '176548']]]];
    }
}
