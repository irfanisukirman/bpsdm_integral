<?php

namespace App\Http\Controllers;

use App\Models\LearningActivity;
use App\Models\Participant;
use App\Models\ParticipantCertificate;
use App\Models\ElectronicSignatureDocument;
use App\Models\User;
use App\Models\Training;
use App\Models\TrainingCertificateSetting;
use App\Services\TrainingCertificateDocxService;
use App\Services\TrainingCertificateDelivery;
use App\Services\ProgramCertificateGeneration;
use App\Services\LearningCompletion;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TrainingCertificateController extends Controller
{
    public function index(Training $training, TrainingCertificateDocxService $docxService)
    {
        $this->authorizeTraining($training);
        $setting = TrainingCertificateSetting::where('training_id',$training->id)->first();
        $participants = Participant::with(['user','pasFotoFile'])
            ->where('training_id',$training->id)->where('registration_status','approved')->orderBy('name')->get();
        if ($training->isPublicProgram()) {
            $eligibleIds = app(LearningCompletion::class)->byParticipant($participants)->filter(fn ($progress) => $progress['learning_complete'])->keys()->flip();
            $participants = $participants->filter(fn ($participant) => $eligibleIds->has($participant->id));
        }
        $certificates = ParticipantCertificate::with(['electronicSignatureDocuments.actions'])->where('training_id',$training->id)->get()->keyBy('participant_id');
        $signers = User::withRoles(['penandatangan'])->withTteNik()->orderBy('name')->get(['id','name','nik','jabatan','profile_photo','avatar']);
        $preview = $participants->take(5)->values()->map(fn($p,$i)=>TrainingCertificateDelivery::formatNumber($setting?->number_format ?: '222.{X}/KPG.03.01.03/BPSDM/{TAHUN}',($setting?->start_sequence ?: 1)+$i,$setting?->issued_at?->year ?: now()->year));
        $libreOfficeAvailable = $docxService->libreOfficeAvailable();
        return view('trainings.certificates.index',compact('training','setting','participants','certificates','preview','signers','libreOfficeAvailable'));
    }

    public function storeSetting(Request $request, Training $training, TrainingCertificateDocxService $docxService, ProgramCertificateGeneration $generation)
    {
        $this->authorizeTraining($training);
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'number_format' => ['required', 'string', 'max:255', 'regex:/\{X(?::[1-9][0-9]?)?\}/'],
            'start_sequence' => 'required|integer|min:0|max:999999',
            'issued_at' => 'required|date',
            'photo_size' => 'required|in:2x3,3x4',
            'requires_signature' => 'sometimes|boolean',
            'include_photo' => 'sometimes|boolean',
            'signer_user_id' => [Rule::excludeIf(!$training->isPublicProgram() || !$request->boolean('requires_signature', true)),
                'nullable', 'integer', \App\Support\UserRoles::tteSignerRule()],
            'template' => 'nullable|file|mimes:docx|max:20480',
        ], ['number_format.regex' => 'Format nomor wajib memuat {X} atau {X:3}.']);
        $setting = TrainingCertificateSetting::firstOrNew(['training_id' => $training->id]);
        $oldPath = $setting->template_path;
        $requiresSignature = !$training->isPublicProgram() || $request->boolean('requires_signature', $setting->requires_signature ?? true);
        $signerId = $training->isPublicProgram() && $requiresSignature
            ? ($request->has('signer_user_id') ? ($data['signer_user_id'] ?? null) : $setting->signer_user_id)
            : null;
        $includePhoto = !$training->isPublicProgram() || $request->boolean('include_photo', $setting->include_photo ?? true);
        $upload = $request->file('template');
        $disk = Storage::disk('local');
        if ($upload || ($oldPath && !$requiresSignature)) {
            $docxService->validateTemplate($upload ? $upload->getRealPath() : $disk->path($oldPath), !$requiresSignature);
        }

        // An identical upload keeps the current template and issued certificates.
        $replace = $upload && (!$oldPath || !$disk->exists($oldPath)
            || hash_file('sha256', $upload->getRealPath()) !== hash_file('sha256', $disk->path($oldPath)));
        $newPath = $replace ? $upload->store('certificate-templates', 'local') : null;
        abort_if($replace && !$newPath, 422, 'Template sertifikat gagal disimpan.');
        $requiresRegeneration = $training->isPublicProgram() && filled($oldPath) && filled($newPath);
        try {
            DB::transaction(function () use ($training, $setting, $data, $requiresSignature, $includePhoto, $signerId, $newPath, $oldPath, $requiresRegeneration, $generation) {
                $room = Training::lockForUpdate()->findOrFail($training->id);
                $current = TrainingCertificateSetting::firstOrNew(['training_id' => $room->id]);
                if ($current->getAttributes() !== $setting->getAttributes()) {
                    throw ValidationException::withMessages(['template' => 'Pengaturan sertifikat baru saja berubah. Muat ulang halaman lalu coba lagi.']);
                }
                $current->fill(collect($data)->except(['template', 'requires_signature', 'include_photo', 'signer_user_id'])->all() + [
                    'requires_signature' => $requiresSignature,
                    'include_photo' => $includePhoto,
                    'signer_user_id' => $signerId,
                    'created_by' => Auth::id(),
                    'template_path' => $newPath ?? $oldPath,
                ])->save();

                if ($requiresRegeneration) {
                    $generation->invalidateForTemplateChange($room);
                }
            }, 3);
        } catch (\Throwable $error) {
            if ($newPath) $disk->delete($newPath);
            throw $error;
        }
        if ($newPath && $oldPath) $disk->delete($oldPath);

        return back()->with('success', $requiresRegeneration
            ? 'Template baru disimpan. Peserta perlu membuat ulang sertifikat dari ruang belajar.'
            : 'Pengaturan dan template DOCX A4 Landscape berhasil disimpan.');
    }

    public function sampleTemplate(Training $training, TrainingCertificateDocxService $docxService)
    {
        $this->authorizeTraining($training);
        $path = tempnam(sys_get_temp_dir(), 'certificate-template-');
        try {
            $docxService->writeSampleTemplate($path);
        } catch (\Throwable $error) {
            @unlink($path);
            throw $error;
        }

        return response()->download($path, 'Template-Sertifikat-A4-Landscape.docx')->deleteFileAfterSend(true);
    }

    public function verifyProgramCertificate(string $token)
    {
        $certificate = ParticipantCertificate::with(['participant', 'training'])
            ->where('verification_token', $token)->whereNotNull('final_file_path')->whereNotNull('sent_at')
            ->firstOrFail();
        abort_unless($certificate->training->isPublicProgram(), 404);

        return response()->view('trainings.certificates.verify-program', compact('certificate'))
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'private, no-store');
    }

    public function preview(Training $training, TrainingCertificateDocxService $docxService)
    {
        $this->authorizeTraining($training);
        $setting = TrainingCertificateSetting::where('training_id', $training->id)->firstOrFail();
        abort_unless($setting->template_path && Storage::disk('local')->exists($setting->template_path), 422, 'Template DOCX belum diunggah.');
        $participant = Participant::with(['user','pasFotoFile'])->where('training_id', $training->id)->where('registration_status', 'approved')->orderBy('name')->firstOrFail();
        $certificate = ParticipantCertificate::where('training_id', $training->id)->where('participant_id', $participant->id)->first();
        $number = $certificate?->certificate_number ?: TrainingCertificateDelivery::formatNumber($setting->number_format, $setting->start_sequence, $setting->issued_at->year);
        $path = tempnam(sys_get_temp_dir(), 'certificate-preview-');
        $qrUrl = $training->isPublicProgram() && !$setting->requires_signature
            ? route('program-certificates.verify', $certificate?->verification_token ?? Str::uuid()->toString()) : null;
        try {
            $docxService->render(Storage::disk('local')->path($setting->template_path), $path, $training, $participant, $setting, $number, $qrUrl);
        } catch (\Throwable $error) {
            @unlink($path);
            throw $error;
        }
        return response()->file($path, ['Content-Type'=>'application/pdf','Content-Disposition'=>'inline; filename="preview-sertifikat.pdf"'])->deleteFileAfterSend(true);
    }

    public function generate(Request $request, Training $training)
    {
        $this->authorizeTraining($training);
        abort_if($training->isPublicProgram(), 403, 'Peserta membuat sertifikat melalui ruang belajar.');
        $setting = TrainingCertificateSetting::where('training_id', $training->id)->firstOrFail();
        $data = $request->validate([
            'participant_ids' => 'nullable|array',
            'participant_ids.*' => 'integer|exists:participants,id',
            'reviewer_ids' => 'nullable|array|max:10',
            'reviewer_ids.*' => ['integer', 'distinct', \App\Support\UserRoles::tteSignerRule()],
            'signer_id' => ['required', 'integer', \App\Support\UserRoles::tteSignerRule(), Rule::notIn($request->input('reviewer_ids', []))],
        ], ['signer_id.required' => 'Pilih penandatangan akhir sebelum generate sertifikat.']);

        abort_unless($setting->template_path && Storage::disk('local')->exists($setting->template_path), 422, 'Template DOCX belum diunggah.');

        $ids = collect($data['participant_ids'] ?? [])->map(fn ($id) => (int) $id)->filter();
        $query = Participant::with(['user', 'pasFotoFile'])->where('training_id', $training->id)->where('registration_status', 'approved');
        if ($ids->isNotEmpty()) $query->whereIn('id', $ids);
        $participants = $query->orderBy('name')->get();
        abort_if($participants->isEmpty(), 422, 'Tidak ada peserta yang dipilih.');

        [$count, $signatureRequest] = $this->issue($training, $participants, $setting, $data, Auth::id());

        return to_route('electronic-signatures.show', $signatureRequest)
            ->with('success', $count.' sertifikat dibuat dan masuk antrean TTE Integral.');
    }

    public function requestProgramCertificate(Request $request, Training $training, LearningActivity $activity, ProgramCertificateGeneration $generation)
    {
        try {
            $generation->enqueue($training, $activity, $request->user());
        } catch (ValidationException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) {
            throw $error;
        } catch (\Throwable $error) {
            report($error);

            return back()->withErrors(['certificate' => 'Permintaan belum bisa masuk antrean. Silakan coba lagi.']);
        }

        return to_route('participant.learning.room', $training)
            ->withFragment('aktivitas-'.$activity->id)
            ->with('success', 'Permintaan sertifikat sudah diterima.');
    }

    public function programCertificateStatus(Request $request, Training $training, LearningActivity $activity, ProgramCertificateGeneration $generation)
    {
        $participant = $generation->participant($training, $activity, $request->user());
        $certificate = $participant->certificate;

        return response()->json([
            'status' => $certificate?->generation_status,
            'requires_signature' => (bool) $certificate?->generation_requires_signature,
        ])->header('Cache-Control', 'private, no-store');
    }

    private function issue(Training $training, Collection $participants, ?TrainingCertificateSetting $setting,
        array $data, ?int $issuedBy): array
    {
        $temporaryFiles = [];
        $storedFiles = [];

        try {
            return DB::transaction(function () use ($participants, $training, $setting, $data, $issuedBy, &$temporaryFiles, &$storedFiles) {
                $training = Training::lockForUpdate()->findOrFail($training->id);
                $requiresSignature = !$training->isPublicProgram() || $setting->requires_signature;
                $hasPendingSignatures = ParticipantCertificate::where('training_id', $training->id)
                    ->whereIn('participant_id', $participants->pluck('id'))
                    ->whereHas('electronicSignatureDocuments', fn ($query) => $query->where('status', '!=', 'completed'))
                    ->exists();
                abort_if($hasPendingSignatures, 422, 'Sebagian sertifikat masih dalam proses TTE. Selesaikan pengajuan sebelumnya sebelum membuat ulang.');

                $generated = collect();
                $next = max((int) $setting->start_sequence, (int) ParticipantCertificate::where('training_id', $training->id)->max('sequence_number') + 1);

                foreach ($participants as $participant) {
                    abort_if(blank($participant->nip_nik), 422, 'NIP/NIK peserta '.$participant->name.' belum tersedia.');
                    $certificate = ParticipantCertificate::firstOrNew(['training_id' => $training->id, 'participant_id' => $participant->id]);
                    if (! $certificate->exists) {
                        do {
                            $sequence = $next++;
                            $certificateNumber = TrainingCertificateDelivery::formatNumber(
                                $setting->number_format,
                                $sequence,
                                $setting->issued_at->year
                            );
                        } while (ParticipantCertificate::where('certificate_number', $certificateNumber)->exists());

                        $certificate->fill([
                            'training_certificate_setting_id' => $setting->id,
                            'sequence_number' => $sequence,
                            'certificate_number' => $certificateNumber,
                        ]);
                    }

                    $safeNip = TrainingCertificateDelivery::safeNip($participant->nip_nik);
                    $verificationToken = $requiresSignature ? null : ($certificate->verification_token ?? Str::uuid()->toString());
                    $qrUrl = $verificationToken ? route('program-certificates.verify', $verificationToken) : null;
                    $tmpPdf = tempnam(sys_get_temp_dir(), 'certificate-');
                    $temporaryFiles[] = $tmpPdf;
                    app(TrainingCertificateDocxService::class)->render(
                        Storage::disk('local')->path($setting->template_path),
                        $tmpPdf, $training, $participant, $setting, $certificate->certificate_number, $qrUrl
                    );
                    abort_unless(is_file($tmpPdf) && filesize($tmpPdf) > 0, 422, 'PDF gagal dibuat untuk peserta '.$participant->name.'.');

                    $stored = 'certificates/generated/'.$training->id.'/'.Str::uuid().'-'.$safeNip.'.pdf';
                    $storedFiles[] = $stored;
                    abort_unless(Storage::disk('local')->put($stored, file_get_contents($tmpPdf)), 422, 'PDF gagal disimpan.');
                    $certificate->fill([
                        'generated_file_path' => $stored,
                        'generated_at' => now(),
                        'verification_token' => $verificationToken,
                        'final_file_path' => $requiresSignature ? null : $stored,
                        'uploaded_at' => $requiresSignature ? null : now(),
                        'sent_at' => $requiresSignature ? null : now(),
                        'sent_by' => $requiresSignature ? null : $issuedBy,
                        'downloaded_at' => null,
                        'uploaded_by' => null,
                    ])->save();
                    $certificate->setRelation('participant', $participant);
                    $generated->push($certificate);
                }

                if (!$requiresSignature) {
                    return [$generated->count(), null];
                }

                $signatureRequest = TrainingCertificateDelivery::requestSignature($training, $generated, $data, $issuedBy);
                return [$generated->count(), $signatureRequest];
            });
        } catch (\Throwable $error) {
            if ($storedFiles !== []) Storage::disk('local')->delete($storedFiles);
            throw $error;
        } finally {
            foreach ($temporaryFiles as $temporaryFile) if (is_file($temporaryFile)) @unlink($temporaryFile);
        }
    }

    public function send(ParticipantCertificate $certificate)
    {
        $certificate->load(['training', 'participant']);
        $this->authorizeTraining($certificate->training);
        abort_unless($certificate->final_file_path && Storage::disk('local')->exists($certificate->final_file_path), 422, 'Sertifikat belum selesai ditandatangani.');
        $certificate->update(['sent_at' => now(), 'sent_by' => Auth::id(), 'downloaded_at' => null]);

        return back()->with('success', 'Sertifikat '.$certificate->participant->name.' berhasil dikirim ke akun peserta.');
    }

    public function sendReady(Training $training)
    {
        $this->authorizeTraining($training);
        $certificates = ParticipantCertificate::where('training_id', $training->id)
            ->whereNotNull('final_file_path')->whereNull('sent_at')->get()
            ->filter(fn ($certificate) => Storage::disk('local')->exists($certificate->final_file_path));
        abort_if($certificates->isEmpty(), 422, 'Belum ada sertifikat selesai TTE yang siap dikirim.');
        ParticipantCertificate::whereIn('id', $certificates->pluck('id'))->update(['sent_at' => now(), 'sent_by' => Auth::id(), 'downloaded_at' => null]);

        return back()->with('success', $certificates->count().' sertifikat berhasil dikirim ke akun peserta.');
    }

    public function downloadFinal(ParticipantCertificate $certificate)
    {
        abort_unless($certificate->final_file_path&&Storage::disk('local')->exists($certificate->final_file_path),404);
        $user = Auth::user();
        $certificate->load('training', 'participant');
        if ($user->role === 'participant') {
            abort_unless($certificate->sent_at, 403, 'Sertifikat belum dikirim oleh pengelola.');
            $participant = $certificate->participant;
            abort_unless((int) $participant->user_id === (int) $user->id
                || (filled($user->nip_nik) && $participant->nip_nik === $user->nip_nik), 403);
            if ($certificate->training->isPublicProgram()) {
                abort_unless($certificate->training->learning_published && $participant->registration_status === 'approved'
                    && app(LearningCompletion::class)->forParticipant($participant)['learning_complete'], 403);
            }
            if (!$certificate->downloaded_at) {
                $certificate->newQuery()->whereKey($certificate->id)->where('final_file_path', $certificate->final_file_path)
                    ->whereNull('downloaded_at')->update(['downloaded_at' => now()]);
            }
        } else {
            $this->authorizeTraining($certificate->training);
        }

        return Storage::disk('local')->download($certificate->final_file_path,TrainingCertificateDelivery::safeNip($certificate->participant->nip_nik).'.pdf');
    }

    private function authorizeTraining(Training $training):void{$user=Auth::user();abort_unless($user->canManageTraining($training),403);}
}
