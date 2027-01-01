<?php

namespace App\Exports;

use App\Models\LearningOrganizer;
use App\Models\Participant;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

class OrganizerParticipantSummary extends StringValueBinder implements FromQuery, WithCustomValueBinder, WithHeadings, WithMapping
{
    public function __construct(private LearningOrganizer $organizer) {}

    public static function enrollments(LearningOrganizer $organizer): Builder
    {
        return Participant::whereNotNull('participants.user_id')
            ->whereIn('participants.training_id', $organizer->trainings()->select('trainings.id'));
    }

    public static function withActivity(Builder $query): Builder
    {
        return $query->where('participants.registration_status', 'approved')
            ->whereExists(function ($activity) {
                $activity->selectRaw('1')->from((new \App\Models\LearningProgress)->getTable().' as learning_progress')
                    ->join((new \App\Models\LearningActivity)->getTable().' as learning_activities', 'learning_activities.id', '=', 'learning_progress.learning_activity_id')
                    ->whereColumn('learning_progress.participant_id', 'participants.id')
                    ->whereColumn('learning_activities.training_id', 'participants.training_id')
                    ->where('learning_activities.type', '!=', 'label')
                    ->where(fn ($progress) => $progress->where('learning_progress.manual_checked', true)
                        ->orWhere('learning_progress.automatic_checked', true)
                        ->orWhereNotNull('learning_progress.path')
                        ->orWhereNotNull('learning_progress.result'));
            });
    }

    public function query(): Builder
    {
        $enrollments = self::enrollments($this->organizer)->whereColumn('participants.user_id', 'users.id');
        $countTrainings = fn (Builder $query) => $query->selectRaw('COUNT(DISTINCT participants.training_id)');

        return $this->organizer->participantDirectory()->select(['users.id', 'users.name', 'users.nip', 'users.instansi'])
            ->with('institutionMunicipality:id,name')
            ->addSelect('users.institution_municipality_id')
            ->addSelect([
                'registered_trainings' => $countTrainings(clone $enrollments),
                'attended_trainings' => $countTrainings(self::withActivity(clone $enrollments)),
            ])->orderBy('users.name')->orderBy('users.id');
    }

    public function headings(): array
    {
        return ['Nama Peserta', 'NIP', 'Instansi', 'Kabupaten/Kota Instansi', 'Pelatihan Terdaftar', 'Pelatihan dengan Aktivitas'];
    }

    public function map($user): array
    {
        return [$user->name, $user->nip, $user->instansi, $user->institutionMunicipality?->name,
            $user->registered_trainings, $user->attended_trainings];
    }
}
