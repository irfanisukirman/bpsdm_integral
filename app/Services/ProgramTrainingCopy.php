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
    public function create(Training $source, string $destination, ?string $name, int $createdBy): Training
    {
        $files = [];

        try {
            return DB::transaction(function () use ($source, $destination, $name, $createdBy, &$files) {
                $source = Training::lockForUpdate()->findOrFail($source->id);
                $copy = new Training($source->only([
                    'bidang', 'program_evaluasi', 'model', 'metode', 'lokasi', 'angkatan',
                    'kerjasama', 'sumber_anggaran', 'is_pemdi', 'jumlah_peserta', 'jp', 'tgl_mulai', 'tgl_selesai',
                ]));
                $copy->forceFill([
                    'nama_pelatihan' => $name ?? Str::limit($source->nama_pelatihan, 245, '').' (Salinan)',
                    'program_space' => $destination,
                    'learning_organizer_id' => $source->learning_organizer_id,
                    'registration_mode' => 'private',
                    'learning_published' => false,
                    'learning_sequential' => $source->learning_sequential,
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

                $activities = LearningActivity::where('training_id', $source->id)->with('projectGroups')->orderBy('id')->get();
                $copies = [];
                foreach ($activities as $activity) {
                    $item = new LearningActivity($activity->only([
                        'type', 'title', 'body', 'position', 'required', 'filename', 'video_url',
                        'due_at', 'quiz', 'completion_mode', 'quiz_phase',
                    ]));
                    $item->training()->associate($copy);
                    $item->path = $this->copyFile('local', $activity->path, 'learning/materials', $files);
                    $item->save();
                    $copies[$activity->id] = $item;
                    if ($activity->type === 'mini_project') {
                        $item->projectGroups()->createMany($activity->projectGroups->map(fn ($group) => [
                            'name' => $group->name,
                            'participant_ids' => [],
                        ])->all());
                    }
                }

                foreach ($activities->whereNotNull('parent_id') as $activity) {
                    $parent = $copies[$activity->parent_id] ?? null;
                    if (!$parent) {
                        throw ValidationException::withMessages(['duplicate' => 'Susunan ruang belajar sumber tidak lengkap. Periksa bagian aktivitas sebelum menduplikat.']);
                    }
                    $copies[$activity->id]->update(['parent_id' => $parent->id]);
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
