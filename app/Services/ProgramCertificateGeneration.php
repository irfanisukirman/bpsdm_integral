<?php

namespace App\Services;

use App\Jobs\GenerateProgramCertificate;
use App\Models\LearningActivity;
use App\Models\Participant;
use App\Models\ParticipantCertificate;
use App\Models\Training;
use App\Models\TrainingCertificateSetting;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProgramCertificateGeneration
{
    public function participant(Training $training, LearningActivity $activity, User $user): Participant
    {
        abort_unless($training->isPublicProgram() && $activity->type === 'certificate'
            && (int) $activity->training_id === (int) $training->id, 404);
        abort_unless($training->learning_published && (!$training->learning_organizer_id || $training->learningOrganizer?->portal_active), 403);

        $approved = $training->participants()->where('registration_status', 'approved');
        $participant = (clone $approved)->where('user_id', $user->id)->first();
        if (!$participant && filled($user->nip_nik)) {
            $matches = $approved->whereNull('user_id')->where('nip_nik', $user->nip_nik)->limit(2)->get();
            $participant = $matches->count() === 1 ? $matches->first() : null;
        }

        abort_unless($participant, 403);

        return $participant;
    }

    public function enqueue(Training $training, LearningActivity $activity, User $user): void
    {
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            try {
                DB::transaction(function () use ($training, $activity, $user) {
                    $room = Training::lockForUpdate()->findOrFail($training->id);
                    $item = LearningActivity::findOrFail($activity->id);
                    $participant = $this->participant($room, $item, $user);
                    abort_unless($item->isAvailableOn(today('Asia/Jakarta')->toDateString()), 403, 'Bagian ini sedang di luar masa aktif.');

                    $certificate = $participant->certificate;
                    if ($certificate?->generation_status === 'queued' || $certificate?->generated_file_path || $certificate?->final_file_path) {
                        return;
                    }
                    $setting = $this->readySetting($room, $participant);
                    $certificate ??= new ParticipantCertificate(['training_id' => $room->id, 'participant_id' => $participant->id]);
                    if (!$certificate->exists) {
                        $sequence = max((int) $setting->start_sequence, (int) ParticipantCertificate::where('training_id', $room->id)->max('sequence_number') + 1);
                        do {
                            $number = TrainingCertificateDelivery::formatNumber($setting->number_format, $sequence, $setting->issued_at->year);
                            $sequence++;
                        } while (ParticipantCertificate::where('certificate_number', $number)->exists());

                        $certificate->fill(['sequence_number' => $sequence - 1, 'certificate_number' => $number]);
                    }

                    $token = (string) Str::uuid();
                    $certificate->forceFill([
                        'training_certificate_setting_id' => $setting->id,
                        'generation_status' => 'queued',
                        'generation_token' => $token,
                        'generation_requires_signature' => $setting->requires_signature,
                    ])->save();

                    // The database queue shares this transaction with the reservation.
                    Bus::dispatch(new GenerateProgramCertificate($certificate->id, $token, $item->id, $user->id));
                }, 3);

                return;
            } catch (UniqueConstraintViolationException $exception) {
                if ($attempt === 3) {
                    throw $exception;
                }
            }
        }
    }

    public function invalidateForTemplateChange(Training $training): void
    {
        $certificates = ParticipantCertificate::where('training_id', $training->id);
        $documents = \App\Models\ElectronicSignatureDocument::whereIn(
            'participant_certificate_id', (clone $certificates)->select('id')
        );
        \App\Models\ElectronicSignatureAction::whereIn(
            'electronic_signature_document_id', (clone $documents)->select('id')
        )->whereIn('status', ['waiting', 'pending', 'processing'])->update(['status' => 'superseded']);
        $documents->where('status', '!=', 'superseded')->update(['status' => 'superseded']);

        \App\Models\ElectronicSignatureRequest::where('training_id', $training->id)
            ->where('source_type', 'training_certificates')
            ->whereHas('documents', fn ($query) => $query->where('status', 'superseded'))
            ->whereDoesntHave('documents', fn ($query) => $query->where('status', '!=', 'superseded'))
            ->update(['status' => 'superseded']);

        $certificates->update([
            'generation_status' => 'template_changed',
            'generation_token' => null,
            'generation_requires_signature' => null,
            'generated_file_path' => null,
            'generated_at' => null,
            'verification_token' => null,
            'final_file_path' => null,
            'uploaded_at' => null,
            'uploaded_by' => null,
            'sent_at' => null,
            'sent_by' => null,
            'downloaded_at' => null,
        ]);
    }

    public function generate(int $certificateId, string $token, int $activityId, int $userId): void
    {
        $certificate = ParticipantCertificate::with('training')->whereKey($certificateId)
            ->where('generation_token', $token)->where('generation_status', 'queued')->first();
        if (!$certificate || $certificate->generated_file_path || $certificate->final_file_path) {
            return;
        }

        $training = $certificate->training;
        $activity = LearningActivity::findOrFail($activityId);
        $user = User::findOrFail($userId);
        $participant = $this->participant($training, $activity, $user);
        abort_unless((int) $participant->id === (int) $certificate->participant_id, 403);
        $participant->loadMissing(['user', 'pasFotoFile']);
        $setting = $this->readySetting($training, $participant);

        $verificationToken = $setting->requires_signature ? null : (string) Str::uuid();
        $verificationUrl = $verificationToken ? route('program-certificates.verify', $verificationToken) : null;
        $tmp = tempnam(sys_get_temp_dir(), 'certificate-');
        abort_unless($tmp, 500, 'Folder sementara sertifikat tidak dapat ditulis.');
        $path = 'certificates/generated/'.$training->id.'/'.Str::uuid().'.pdf';
        $disk = Storage::disk('local');
        $saved = false;
        try {
            // Keep rendering and filesystem writes outside the training lock.
            app(TrainingCertificateDocxService::class)->render(
                $disk->path($setting->template_path), $tmp, $training, $participant, $setting,
                $certificate->certificate_number, $verificationUrl
            );
            abort_unless(is_file($tmp) && filesize($tmp) > 0, 422, 'PDF sertifikat kosong.');
            $pdf = fopen($tmp, 'rb');
            abort_unless($pdf, 500, 'PDF sertifikat tidak dapat dibaca.');
            try {
                abort_unless($disk->put($path, $pdf), 500, 'PDF sertifikat tidak dapat disimpan.');
            } finally {
                if (is_resource($pdf)) {
                    fclose($pdf);
                }
            }

            $saved = DB::transaction(function () use ($training, $activity, $user, $certificateId, $token, $setting, $verificationToken, $path) {
                $room = Training::lockForUpdate()->findOrFail($training->id);
                $current = ParticipantCertificate::lockForUpdate()->findOrFail($certificateId);
                if ($current->generation_token !== $token || $current->generation_status !== 'queued'
                    || $current->generated_file_path || $current->final_file_path) {
                    return false;
                }
                $participant = $this->participant($room, LearningActivity::findOrFail($activity->id), $user);
                abort_unless((int) $participant->id === (int) $current->participant_id, 403);
                $settingNow = $this->readySetting($room, $participant);
                abort_unless($settingNow->getAttributes() === $setting->getAttributes(), 409, 'Pengaturan sertifikat berubah saat pembuatan.');

                $current->forceFill([
                    'training_certificate_setting_id' => $setting->id,
                    'generated_file_path' => $path,
                    'generated_at' => now(),
                    'verification_token' => $verificationToken,
                    'final_file_path' => $setting->requires_signature ? null : $path,
                    'uploaded_at' => $setting->requires_signature ? null : now(),
                    'sent_at' => $setting->requires_signature ? null : now(),
                    'sent_by' => $setting->requires_signature ? null : $setting->created_by,
                    'generation_status' => 'completed',
                    'generation_requires_signature' => $setting->requires_signature,
                ])->save();

                if ($setting->requires_signature) {
                    $current->setRelation('participant', $participant);
                    TrainingCertificateDelivery::requestSignature($room, collect([$current]), ['signer_id' => $setting->signer_user_id], $setting->created_by);
                }

                return true;
            }, 3);
        } finally {
            @unlink($tmp);
            if (!$saved) {
                $disk->delete($path);
            }
        }
    }

    private function readySetting(Training $training, Participant $participant): TrainingCertificateSetting
    {
        if (!app(LearningCompletion::class)->forParticipant($participant)['learning_complete']) {
            throw ValidationException::withMessages(['certificate' => 'Selesaikan aktivitas pembelajaran sebelum membuat sertifikat.']);
        }
        abort_if(blank($participant->nip_nik), 422, 'NIP/NIK peserta belum tersedia.');
        $setting = TrainingCertificateSetting::where('training_id', $training->id)->first();
        if (!$setting?->readyForParticipant()) {
            throw ValidationException::withMessages(['certificate' => 'Pengaturan sertifikat belum lengkap. Hubungi pengelola pelatihan.']);
        }

        return $setting;
    }
}
