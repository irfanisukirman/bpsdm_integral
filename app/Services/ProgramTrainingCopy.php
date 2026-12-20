<?php

namespace App\Services;

use App\Models\Folder;
use App\Models\LearningActivity;
use App\Models\Training;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class ProgramTrainingCopy
{
    public function create(Training $source, string $destination, ?string $name, int $createdBy, ?int $organizerId, string $bidang): Training
    {
        $files = [];

        try {
            return DB::transaction(function () use ($source, $destination, $name, $createdBy, $organizerId, $bidang, &$files) {
                $source = Training::lockForUpdate()->findOrFail($source->id);
                $copy = new Training($source->only([
                    'bidang', 'program_evaluasi', 'model', 'metode', 'lokasi', 'angkatan',
                    'kerjasama', 'sumber_anggaran', 'is_pemdi', 'special_audience', 'jumlah_peserta', 'jp', 'tgl_mulai', 'tgl_selesai',
                ]));
                if ($destination !== $source->program_space) {
                    if ($destination === 'pelatihan') {
                        $copy->model = 'standar';
                        $copy->metode = 'daring';
                        $copy->special_audience = $source->program_space === 'sistapraja' ? 'asn' : 'public';
                    } elseif (!$source->isPublicProgram()) {
                        $copy->model = 'standar';
                        $copy->metode = 'mooc';
                    }
                }
                $copy->forceFill([
                    'nama_pelatihan' => $name ?? Str::limit($source->nama_pelatihan, 245, '').' (Salinan)',
                    'program_space' => $destination,
                    'learning_organizer_id' => $organizerId,
                    'bidang' => $bidang,
                    'registration_mode' => 'private',
                    'learning_published' => false,
                    'learning_sequential' => $source->learning_sequential,
                    'forum_enabled' => $source->forum_enabled,
                    'thumbnail_path' => $this->copyFile('public', $source->thumbnail_path, 'trainings/thumbnails', $files),
                    'created_by' => $createdBy,
                ])->save();

                Folder::create([
                    'training_id' => $copy->id,
                    'name' => Str::limit($copy->nama_pelatihan.' - Angkatan '.$copy->angkatan, 255, ''),
                    'bidang' => $copy->bidang,
                    'user_id' => $createdBy,
                    'parent_id' => null,
                    'is_public' => false,
                ]);

                foreach ($source->stages as $stage) {
                    $copy->stages()->create($stage->only(['nama_tahapan', 'metode', 'tgl_mulai', 'tgl_selesai']));
                }

                foreach ($source->schedules as $schedule) {
                    $fields = array_diff($schedule->getFillable(), ['training_id']);
                    $copy->schedules()->create($schedule->only($fields))->forceFill($schedule->only(['attendance_open', 'attendance_close']))->save();
                }

                $activities = LearningActivity::where('training_id', $source->id)->when($destination === 'pelatihan', fn ($query) => $query->where('type', '!=', 'certificate'))
                    ->with('projectGroups')->orderBy('id')->get();
                $copies = [];
                foreach ($activities as $activity) {
                    $item = new LearningActivity($activity->only([
                        'type', 'title', 'body', 'position', 'required', 'filename', 'video_url',
                        'due_at', 'quiz', 'completion_mode', 'quiz_phase', 'link_url', 'active_from', 'active_until', 'coaching_dates', 'coaching_requires_approval',
                        'attendance_date', 'attendance_open', 'attendance_close',
                    ]));
                    if ($activity->type === 'attendance' && $activity->attendance_date) {
                        $window = app(LearningAttendance::class)->window($activity, $source);
                        $item->attendance_open = $window['open'] ?? $activity->attendance_open;
                        $item->attendance_close = $window['close'] ?? $activity->attendance_close;
                        if (!$copy->isPublicProgram() && $source->isPublicProgram()) {
                            $copy->schedules()->where('date', $activity->attendance_date->toDateString())
                                ->update(['attendance_open' => $item->attendance_open, 'attendance_close' => $item->attendance_close]);
                        }
                    }
                    $item->grader_user_id = $destination === 'pelatihan' ? $activity->grader_user_id : null;
                    $item->training()->associate($copy);
                    $item->path = $this->copyFile('local', $activity->path, 'learning/materials', $files);
                    $item->save();
                    $copies[$activity->id] = $item;
                    if (in_array($activity->type, ['mini_project', 'coaching'], true)) {
                        $item->projectGroups()->createMany($activity->projectGroups->map(fn ($group) => [
                            'name' => $group->name,
                            'grader_user_id' => $destination === 'pelatihan' ? $group->grader_user_id : null,
                            'participant_ids' => [],
                        ])->all());
                    }
                }

                foreach ($activities->whereNotNull('parent_id') as $activity) {
                    $parent = $copies[$activity->parent_id] ?? null;
                    if (!$parent) {
                        throw ValidationException::withMessages(['duplicate' => 'Susunan ruang belajar sumber tidak lengkap. Periksa bagian aktivitas sebelum menduplikat.']);
                    }
                    $copies[$activity->id]->update([
                        'parent_id' => $parent->id,
                        'prerequisite_activity_id' => $copies[$activity->prerequisite_activity_id]->id ?? null,
                    ]);
                }

                if ($destination === 'pelatihan') {
                    $technical = $source->technical_l2_recap;
                    if (isset($technical['weights'])) {
                        $weights = [];
                        foreach ($technical['weights'] as $key => $weight) {
                            if (preg_match('/^(activity|field_study|mastery)_([0-9]+)$/D', $key, $match)) {
                                if (isset($copies[$match[2]])) {
                                    $weights[$match[1].'_'.$copies[$match[2]]->id] = $weight;
                                }
                            } else {
                                $weights[$key] = $weight;
                            }
                        }
                        $technical['weights'] = $weights;
                    }

                    $academic = collect($source->pkp_level2['academic'] ?? [])
                        ->map(fn ($id) => $copies[$id]->id ?? null)->filter()->all();
                    $copy->forceFill([
                        'technical_l2_recap' => $technical,
                        'pkp_level2' => $academic ? ['academic' => $academic] : null,
                    ])->save();
                }

                return $copy;
            });
        } catch (Throwable $error) {
            foreach ($files as [$disk, $path]) {
                Storage::disk($disk)->delete($path);
            }

            throw $error;
        }
    }

    private function copyFile(string $disk, ?string $source, string $directory, array &$files): ?string
    {
        if (!$source) {
            return null;
        }

        $extension = pathinfo($source, PATHINFO_EXTENSION);
        $target = $directory.'/'.Str::uuid().($extension === '' ? '' : '.'.$extension);
        $files[] = [$disk, $target];
        $storage = Storage::disk($disk);
        if (!$storage->exists($source) || !$storage->copy($source, $target)) {
            throw ValidationException::withMessages(['duplicate' => 'Berkas pelatihan sumber tidak dapat disalin. Periksa thumbnail dan lampiran ruang belajar.']);
        }

        return $target;
    }
}
