<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\LearningActivity;
use App\Models\LearningProgress;
use App\Models\Participant;
use App\Models\Training;
use App\Support\AttendanceGrade;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Carbon;

class LearningAttendance
{
    public function validate(Request $request): array
    {
        return $request->validate([
            'status' => ['required', 'in:hadir,izin,sakit'],
            'keterangan' => ['exclude_if:status,hadir', 'nullable', 'required_if:status,izin,sakit', 'string', 'min:10', 'max:500'],
        ], ['keterangan.required_if' => 'Isi alasan izin atau sakit.', 'keterangan.min' => 'Keterangan minimal 10 karakter.']);
    }

    public static function status(?LearningProgress $entry): ?string
    {
        return $entry?->result['attendance_status'] ?? ($entry?->automatic_checked ? 'hadir' : null);
    }

    public function recapColumns(Training $training): Collection
    {
        if (!$training->isPublicProgram()) {
            return $training->schedules()->orderBy('date')->pluck('date')->unique()->values()
                ->map(fn ($date) => ['key' => $date, 'label' => Carbon::parse($date)->format('d/m/Y')]);
        }

        return LearningActivity::where('training_id', $training->id)->where('type', 'attendance')
            ->orderBy('attendance_date')->orderBy('id')->get()
            ->map(fn ($item) => ['key' => $item->id, 'label' => $item->title.' ('.$item->attendance_date?->format('d/m/Y').')']);
    }

    public function recapRows(Training $training, Collection $participants, Collection $columns): Collection
    {
        if ($training->isPublicProgram()) {
            $entries = LearningProgress::whereIn('learning_activity_id', $columns->pluck('key'))
                ->whereIn('participant_id', $participants->pluck('id'))->get()->groupBy('participant_id');
            $statusByParticipant = $entries->map(fn ($rows) => $rows->mapWithKeys(fn ($entry) => [$entry->learning_activity_id => self::status($entry)]));
        } else {
            $schedules = $training->schedules()->orderBy('id')->pluck('date', 'id');
            $records = Attendance::whereIn('schedule_id', $schedules->keys())->whereIn('participant_id', $participants->pluck('id'))
                ->orderBy('schedule_id')->orderBy('id')->get()->groupBy('participant_id');
            $statusByParticipant = $records->map(fn ($rows) => $rows->unique(fn ($record) => $schedules->get($record->schedule_id))
                ->mapWithKeys(fn ($record) => [$schedules->get($record->schedule_id) => $record->status]));
        }

        return $participants->mapWithKeys(function ($participant) use ($statusByParticipant, $columns) {
            $recorded = $statusByParticipant->get($participant->id, collect());
            $statuses = $columns->mapWithKeys(fn ($column) => [$column['key'] => $recorded->get($column['key'])]);
            $present = $statuses->filter(fn ($status) => $status === 'hadir')->count();
            $score = AttendanceGrade::score($present, $columns->count());
            return [$participant->id => ['statuses' => $statuses, 'present' => $present, 'score' => $score, 'predicate' => AttendanceGrade::predicate($score)]];
        });
    }

    public function window(LearningActivity $activity, Training $training): array
    {
        $date = $activity->attendance_date?->toDateString();
        $open = $activity->attendance_open;
        $close = $activity->attendance_close;
        if (!$training->isPublicProgram()) {
            $schedule = $training->schedules()->where('date', $date)->orderBy('id')->first();
            $open = $schedule?->attendance_open;
            $close = $schedule?->attendance_close;
        }
        $now = now('Asia/Jakarta');
        $status = 'not_set';
        if ($date && $open && $close) {
            $start = Carbon::parse($date.' '.$open, 'Asia/Jakarta');
            $end = Carbon::parse($date.' '.$close, 'Asia/Jakarta');
            $status = $now->lt($start) ? 'upcoming' : ($now->gt($end) ? 'closed' : 'open');
        }

        return compact('date', 'open', 'close', 'status');
    }

    public function mark(LearningActivity $activity, int $participantId, mixed $at, string $status, ?string $reason): void
    {
        $entry = $activity->progress()->firstOrNew(['participant_id' => $participantId]);
        $entry->automatic_checked = true;
        $entry->automatic_completed_at = $at;
        $entry->result = ['attendance_status' => $status, 'keterangan' => $reason];
        if ($entry->isDirty()) $entry->save();
    }

    public function syncDaily(Training $training, string $date, ?int $participantId = null): void
    {
        if ($training->isPublicProgram()) return;
        $activities = LearningActivity::where('training_id', $training->id)->where('type', 'attendance')
            ->whereDate('attendance_date', $date)->get();
        if ($activities->isEmpty()) return;

        $records = Attendance::whereIn('schedule_id', $training->schedules()->where('date', $date)->pluck('id'))
            ->when($participantId, fn ($query) => $query->where('participant_id', $participantId))
            ->orderBy('schedule_id')->orderBy('id')->get()->unique('participant_id');
        foreach ($activities as $activity) {
            $activity->progress()->when($participantId, fn ($query) => $query->where('participant_id', $participantId))
                ->whereNotIn('participant_id', $records->pluck('participant_id'))->delete();
            foreach ($records as $record) {
                $this->mark($activity, $record->participant_id, $record->check_in_at ?? $record->created_at, $record->status, $record->keterangan);
            }
        }
    }

    public function submit(Training $training, LearningActivity $activity, Participant $participant, array $data): void
    {
        $date = $activity->attendance_date->toDateString();
        $now = now('Asia/Jakarta');
        $status = $data['status'];
        $reason = $status === 'hadir' ? null : $data['keterangan'];
        if ($training->isPublicProgram()) {
            $this->mark($activity, $participant->id, $now, $status, $reason);
            return;
        }

        $schedules = $training->schedules()->where('date', $date)
            ->orderByRaw("CASE WHEN schedule_type = 'learning' THEN 0 ELSE 1 END")->orderBy('id')->get();
        $record = Attendance::whereIn('schedule_id', $schedules->pluck('id'))->where('participant_id', $participant->id)
            ->orderBy('schedule_id')->orderBy('id')->first();
        if (!$record) {
            Attendance::create(['schedule_id' => $schedules->firstOrFail()->id, 'participant_id' => $participant->id,
                'status' => $status, 'check_in_at' => $now, 'timezone_label' => 'WIB', 'keterangan' => $reason,
            ]);
        }
        $this->syncDaily($training, $date, $participant->id);
    }

    public function reset(Training $training, LearningActivity $activity, Participant $participant): void
    {
        if ($training->isPublicProgram()) {
            $activity->progress()->where('participant_id', $participant->id)->delete();
            return;
        }

        $date = $activity->attendance_date?->toDateString();
        Attendance::whereIn('schedule_id', $training->schedules()->where('date', $date)->select('id'))
            ->where('participant_id', $participant->id)->delete();
        if ($date) {
            $this->syncDaily($training, $date, $participant->id);
        } else {
            $activity->progress()->where('participant_id', $participant->id)->delete();
        }
    }
}
