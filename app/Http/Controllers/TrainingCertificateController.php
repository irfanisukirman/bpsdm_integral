<?php

namespace App\Http\Controllers;

use App\Models\LearningActivity;
use App\Models\Participant;
use App\Models\ParticipantCertificate;
use App\Models\ElectronicSignatureDocument;
use App\Models\ElectronicSignatureRequest as SignatureRequest;
use App\Models\User;
use App\Models\Training;
use App\Models\TrainingCertificateSetting;
use App\Services\TrainingCertificateDocxService;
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
        $preview = $participants->take(5)->values()->map(fn($p,$i)=>$this->formatNumber($setting?->number_format ?: '222.{X}/KPG.03.01.03/BPSDM/{TAHUN}',($setting?->start_sequence ?: 1)+$i,$setting?->issued_at?->year ?: now()->year));
        $libreOfficeAvailable = $docxService->libreOfficeAvailable();
        return view('trainings.certificates.index',compact('training','setting','participants','certificates','preview','signers','libreOfficeAvailable'));
    }

    public function storeSetting(Request $request, Training $training, TrainingCertificateDocxService $docxService)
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

        $newPath = $upload ? $upload->store('certificate-templates', 'local') : null;
        abort_if($upload && !$newPath, 422, 'Template sertifikat gagal disimpan.');
        try {
            $setting->fill(collect($data)->except(['template', 'requires_signature', 'include_photo', 'signer_user_id'])->all() + [
                'requires_signature' => $requiresSignature,
                'include_photo' => $includePhoto,
                'signer_user_id' => $signerId,
                'created_by' => Auth::id(),
                'template_path' => $newPath ?? $oldPath,
            ])->save();
        } catch (\Throwable $error) {
            if ($newPath) $disk->delete($newPath);
            throw $error;
        }
        if ($newPath && $oldPath) $disk->delete($oldPath);

        return back()->with('success','Pengaturan dan template DOCX A4 Landscape berhasil disimpan.');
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
        $number = $certificate?->certificate_number ?: $this->formatNumber($setting->number_format, $setting->start_sequence, $setting->issued_at->year);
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

    public function requestProgramCertificate(Request $request, Training $training, LearningActivity $activity)
    {
        abort_unless($training->isPublicProgram() && $activity->type === 'certificate'
            && (int) $activity->training_id === (int) $training->id, 404);
        abort_unless($training->learning_published && (!$training->learning_organizer_id || $training->learningOrganizer?->portal_active), 403);
        abort_unless($activity->isAvailableOn(today('Asia/Jakarta')->toDateString()), 403, 'Bagian ini sedang di luar masa aktif.');

        try {
            [$count, $signatureRequest] = $this->issue($training, collect(), null, [], null, $request->user());
        } catch (ValidationException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) {
            throw $error;
        } catch (\Throwable $error) {
            report($error);

            return back()->withErrors(['certificate' => 'Sertifikat gagal dibuat. Coba lagi atau hubungi pengelola.']);
        }

        $redirect = to_route('participant.learning.room', $training)->withFragment('aktivitas-'.$activity->id);
        if ($count === 0) {
            return $redirect;
        }

        return $redirect->with('success', $signatureRequest
            ? 'Sertifikat sudah dibuat dan menunggu tanda tangan.'
            : 'Sertifikat sudah dibuat. Silakan unduh PDF.');
    }

    private function issue(Training $training, Collection $participants, ?TrainingCertificateSetting $setting,
        array $data, ?int $issuedBy, ?User $learner = null): array
    {
        $temporaryFiles = [];
        $storedFiles = [];

        try {
            return DB::transaction(function () use ($participants, $training, $setting, $data, $issuedBy, $learner, &$temporaryFiles, &$storedFiles) {
                $training = Training::lockForUpdate()->findOrFail($training->id);
                if ($learner) {
                    abort_unless($training->isPublicProgram() && $training->learning_published
                        && (!$training->learning_organizer_id || $training->learningOrganizer?->portal_active), 403);
                    $matches = $training->participants()->with(['user', 'pasFotoFile', 'certificate'])
                        ->where('registration_status', 'approved')
                        ->where(function ($query) use ($learner) {
                            $query->where('user_id', $learner->id);
                            if (filled($learner->nip_nik)) {
                                $query->orWhere(fn ($legacy) => $legacy->whereNull('user_id')->where('nip_nik', $learner->nip_nik));
                            }
                        })->limit(2)->get();
                    $participant = $matches->firstWhere('user_id', $learner->id) ?? ($matches->count() === 1 ? $matches->first() : null);
                    abort_unless($participant, 403);
                    if (!app(LearningCompletion::class)->forParticipant($participant)['learning_complete']) {
                        throw ValidationException::withMessages(['certificate' => 'Selesaikan aktivitas pembelajaran sebelum membuat sertifikat.']);
                    }
                    if ($participant->certificate?->generated_file_path || $participant->certificate?->final_file_path) {
                        return [0, null];
                    }

                    $setting = TrainingCertificateSetting::where('training_id', $training->id)->first();
                    if (!$setting?->readyForParticipant()) {
                        throw ValidationException::withMessages(['certificate' => 'Pengaturan sertifikat belum lengkap. Hubungi pengelola pelatihan.']);
                    }
                    $data = ['signer_id' => $setting->signer_user_id];
                    $issuedBy = $setting->created_by;
                    $participants = collect([$participant]);
                }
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
                            $certificateNumber = $this->formatNumber(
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

                    $safeNip = $this->safeNip($participant->nip_nik);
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

                $signatureRequest = SignatureRequest::create([
                    'uuid' => (string) Str::uuid(),
                    'title' => 'Sertifikat - '.$training->nama_pelatihan,
                    'description' => 'Penandatanganan '.$generated->count().' sertifikat peserta hasil generate Integral.',
                    'bidang' => $training->bidang,
                    'source_type' => 'training_certificates',
                    'training_id' => $training->id,
                    'status' => 'in_progress',
                    'created_by' => $issuedBy,
                ]);
                $actors = collect($data['reviewer_ids'] ?? [])->filter()->values()
                    ->map(fn ($id, $index) => $signatureRequest->actors()->create(['user_id' => $id, 'role' => 'reviewer', 'sequence' => $index + 1]));
                $actors->push($signatureRequest->actors()->create(['user_id' => $data['signer_id'], 'role' => 'signer', 'sequence' => $actors->count() + 1]));

                foreach ($generated as $certificate) {
                    $document = $signatureRequest->documents()->create([
                        'participant_certificate_id' => $certificate->id,
                        'original_name' => $this->safeNip($certificate->participant->nip_nik).'.pdf',
                        'original_path' => $certificate->generated_file_path,
                        'current_path' => $certificate->generated_file_path,
                        'file_size' => Storage::disk('local')->size($certificate->generated_file_path),
                        'status' => 'waiting',
                    ]);
                    foreach ($actors as $index => $actor) {
                        $document->actions()->create(['electronic_signature_actor_id' => $actor->id, 'status' => $index === 0 ? 'pending' : 'waiting']);
                    }
                }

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
                $certificate->newQuery()->whereKey($certificate->id)->whereNull('downloaded_at')->update(['downloaded_at' => now()]);
            }
        } else {
            $this->authorizeTraining($certificate->training);
        }

        return Storage::disk('local')->download($certificate->final_file_path,$this->safeNip($certificate->participant->nip_nik).'.pdf');
    }

    private function formatNumber(string $format,int $sequence,int $year):string{$result=preg_replace_callback('/\{X(?::([1-9][0-9]?))?\}/',fn($m)=>isset($m[1])?str_pad((string)$sequence,(int)$m[1],'0',STR_PAD_LEFT):(string)$sequence,$format);return str_replace(['{TAHUN}','{BULAN}','{BULAN_ROMAWI}'],[(string)$year,str_pad((string)now()->month,2,'0',STR_PAD_LEFT),[1=>'I','II','III','IV','V','VI','VII','VIII','IX','X','XI','XII'][now()->month]],$result);}
    private function safeNip($nip):string{return preg_replace('/[^A-Za-z0-9_-]/','',(string)$nip);}
    private function authorizeTraining(Training $training):void{$user=Auth::user();abort_unless($user->canManageTraining($training),403);}
}
