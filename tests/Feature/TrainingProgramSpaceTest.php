<?php

namespace Tests\Feature;

use App\Models\LearningActivity;
use App\Models\Training;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TrainingProgramSpaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_tte_dashboard_counts_issued_certificates_by_year_and_platform(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2027-01-02 12:00', 'Asia/Jakarta'));
        $admin = User::factory()->create(['role' => 'superadmin']);
        $signedDate = '2026-12-31 23:59:59';

        foreach (['sistapraja', 'my-talenta-jabar', 'pelatihan'] as $space) {
            $training = Training::create([
                'nama_pelatihan' => 'Kelas '.$space, 'bidang' => 'Bidang Uji', 'model' => 'standar',
                'metode' => 'daring', 'lokasi' => 'Bandung', 'angkatan' => 'I', 'jumlah_peserta' => 10,
                'jp' => 8, 'tgl_mulai' => '2026-12-01', 'tgl_selesai' => '2026-12-02', 'program_space' => $space,
            ]);
            $setting = \App\Models\TrainingCertificateSetting::create([
                'training_id' => $training->id, 'number_format' => '{X}/UJI',
            ]);
            $participant = $training->participants()->create(['name' => 'Peserta '.$space, 'nip_nik' => '3273000000000001']);
            $participant->certificate()->create([
                'training_id' => $training->id, 'training_certificate_setting_id' => $setting->id,
                'certificate_number' => $space.'/UJI', 'sequence_number' => 1,
                'final_file_path' => 'certificates/issued.pdf', 'sent_at' => $signedDate,
            ]);
            $pending = $training->participants()->create(['name' => 'Belum Dikirim', 'nip_nik' => '3273000000000002']);
            $pending->certificate()->create([
                'training_id' => $training->id, 'training_certificate_setting_id' => $setting->id,
                'certificate_number' => $space.'/PENDING', 'sequence_number' => 2,
                'final_file_path' => 'certificates/pending.pdf',
            ]);
        }

        foreach (['jct_certificates', 'jct_certificates', 'other_documents'] as $source) {
            $request = \App\Models\ElectronicSignatureRequest::create([
                'uuid' => (string) \Illuminate\Support\Str::uuid(), 'title' => 'Bundel '.$source,
                'source_type' => $source, 'external_reference' => 'kegiatan-1', 'status' => 'completed', 'created_by' => $admin->id,
            ]);
            $request->documents()->create([
                'original_name' => 'dokumen.pdf', 'original_path' => 'dokumen.pdf', 'current_path' => 'dokumen.pdf',
                'external_user_id' => 'peserta-1', 'status' => 'completed', 'completed_at' => $signedDate,
                'jct_sync_status' => $source === 'jct_certificates' ? 'synced' : null,
                'jct_synced_at' => $source === 'jct_certificates' ? $signedDate : null,
            ]);
        }

        $url = route('electronic-signatures.index');
        $this->actingAs($admin)->get($url.'?certificate_year=2026')->assertOk()
            ->assertSee('Rekap Penerbitan Sertifikat 2026')
            ->assertViewHas('annualRecap', [
                'total' => 4, 'integral' => 3, 'sistapraja' => 1, 'mytalenta' => 1, 'khusus' => 1,
                'jct' => 1, 'lainnya' => 0, 'dokumen' => 1,
            ]);
        $this->get($url)->assertOk()->assertSee('Rekap Penerbitan Sertifikat 2027')
            ->assertViewHas('annualRecap', fn ($recap) => $recap['total'] === 0 && $recap['dokumen'] === 0);
    }

    public function test_special_training_catalog_requires_the_invitation_token(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-20 12:00', 'Asia/Jakarta'));
        if (\Illuminate\Support\Facades\DB::getDriverName() === 'sqlite') {
            \Illuminate\Support\Facades\DB::connection()->getPdo()->sqliteCreateFunction('CONCAT', fn (...$parts) => implode('', $parts));
        }
        Storage::fake('public');
        $learner = User::factory()->withCompleteParticipantProfile()->create([
            'role' => 'participant', 'profile_category' => 'asn', 'nip_nik' => '3273000000000001',
        ]);
        $training = Training::create([
            'nama_pelatihan' => 'Kelas Khusus Token', 'bidang' => 'Bidang Uji', 'model' => 'standar',
            'metode' => 'klasikal', 'lokasi' => 'Bandung', 'angkatan' => 'I',
            'jumlah_peserta' => 20, 'jp' => 8, 'tgl_mulai' => '2026-12-17', 'tgl_selesai' => '2026-12-20',
        ])->refresh();
        $url = route('participant.special-registration', $training);
        $post = route('participant.special-registration.store', $training);
        $catalog = ['program' => 'pelatihan'];
        $this->get('/?program=pelatihan')->assertOk()->assertSee('Kelas Khusus Token')->assertSee(route('public.training.overview', $training))->assertDontSee($url);
        $this->get(route('public.training.overview', $training))->assertOk()->assertSee($url)->assertDontSee($training->invitation_code);
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($learner)->get(route('participant.sistapraja', $catalog))
            ->assertOk()->assertSee('Blended Learning')->assertSee('Kelas Khusus Token')->assertSee(route('public.training.overview', $training))->assertDontSee($url);
        $learner->update(['profile_category' => 'public']);
        $this->actingAs($learner->fresh())->get(route('participant.my-talenta-jabar', $catalog))
            ->assertOk()->assertSee('Kelas Khusus Token')->assertSee(route('public.training.overview', $training))->assertDontSee($url);
        $this->get($url)->assertOk()->assertSee('Token Undangan')->assertDontSee($training->invitation_code);
        $files = fn () => [
            'biodata' => \Illuminate\Http\UploadedFile::fake()->create('biodata.pdf', 10, 'application/pdf'),
            'surat_tugas' => \Illuminate\Http\UploadedFile::fake()->create('surat.pdf', 10, 'application/pdf'),
            'pas_foto' => \Illuminate\Http\UploadedFile::fake()->create('foto.jpg', 10, 'image/jpeg'),
        ];
        $this->from($url)->post($post, ['invitation_code' => 'WRONG1'] + $files())
            ->assertRedirect($url)->assertSessionHas('error');
        $this->assertFalse($training->participants()->exists());
        $training->update(['special_audience' => 'asn']);
        $this->get(route('participant.my-talenta-jabar', $catalog))->assertOk()->assertDontSee('Kelas Khusus Token');
        $this->get($url)->assertForbidden();
        $this->from($url)->post($post, ['invitation_code' => $training->invitation_code] + $files())
            ->assertRedirect($url)->assertSessionHas('error');
        $this->assertFalse($training->participants()->exists());
        $learner->update(['profile_category' => 'asn']);
        $this->actingAs($learner->fresh())->get(route('participant.sistapraja', $catalog))
            ->assertOk()->assertSee('Kelas Khusus Token');
        $this->travelTo(\Carbon\Carbon::parse('2026-12-16 23:59:59', 'Asia/Jakarta'));
        $this->get($url)->assertOk()->assertSee('Pendaftaran dibuka pada')->assertDontSee('Token Undangan');
        $this->post($post, ['invitation_code' => $training->invitation_code] + $files())->assertForbidden();
        $this->travelTo(\Carbon\Carbon::parse('2026-12-21 00:00:00', 'Asia/Jakarta'));
        $this->get($url)->assertOk()->assertSee('Pendaftaran pelatihan sudah ditutup.')->assertDontSee('Token Undangan');
        $this->post($post, ['invitation_code' => $training->invitation_code] + $files())->assertForbidden();
        $this->assertFalse($training->participants()->exists());
        $this->travelTo(\Carbon\Carbon::parse('2026-12-20 23:59:59', 'Asia/Jakarta'));
        $this->post($post, ['invitation_code' => $training->invitation_code] + $files())
            ->assertRedirect(route('participant.dashboard').'#pelatihan-aktif')->assertSessionHasNoErrors();
        $this->assertSame('pending', $training->participants()->sole()->registration_status);
    }

    public function test_program_certificates_support_qr_release_and_signature_queue(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'superadmin']);
        $signer = User::factory()->create(['role' => 'penandatangan', 'nik' => '3273000000000201']);
        $learner = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant', 'profile_category' => 'public', 'nip_nik' => '3273000000000210']);
        $training = Training::create([
            'nama_pelatihan' => 'Kelas QR MyTalenta', 'program_space' => 'my-talenta-jabar', 'bidang' => 'Bidang Uji',
            'model' => 'standar', 'metode' => 'mooc', 'lokasi' => 'Daring', 'angkatan' => 'I',
            'jumlah_peserta' => 20, 'jp' => 8, 'tgl_mulai' => '2026-12-05', 'tgl_selesai' => '2026-12-06',
        ]);
        $training->forceFill(['learning_published' => true])->save();
        $participant = $training->participants()->create([
            'user_id' => $learner->id, 'name' => $learner->name, 'nip_nik' => $learner->nip_nik, 'registration_status' => 'approved',
        ]);
        $this->actingAs($admin)->post(route('my-talenta-jabar.kelas.store', $training), ['type' => 'section', 'title' => 'Modul'])->assertSessionHasNoErrors();
        $section = LearningActivity::where('training_id', $training->id)->sole();
        $store = route('my-talenta-jabar.kelas.store', $training);
        $this->post($store, ['type' => 'link', 'link_url' => 'https://example.com/materi', 'title' => 'Materi', 'parent_id' => $section->id])->assertSessionHasNoErrors();
        $this->post($store, ['type' => 'certificate', 'title' => 'Sertifikat', 'parent_id' => $section->id])->assertSessionHasNoErrors();
        $activity = $section->children()->where('type', 'certificate')->sole();
        $material = $section->children()->where('type', 'link')->sole();
        $material->progress()->create([
            'participant_id' => $participant->id, 'manual_checked' => true,
        ]);

        $service = app(\App\Services\TrainingCertificateDocxService::class);
        $download = $this->get(route('training-certificates.template', $training))
            ->assertDownload('Template-Sertifikat-A4-Landscape.docx');
        $templatePath = $download->baseResponse->getFile()->getPathname();
        $this->assertContains('qr_validasi', $service->validateTemplate($templatePath, true));
        $upload = new \Illuminate\Http\UploadedFile($templatePath, 'template.docx', null, UPLOAD_ERR_OK, true);

        $setting = route('training-certificates.setting', $training);
        $settings = [
            'name' => 'Sertifikat Pelatihan', 'number_format' => 'QR/{X:3}/{TAHUN}', 'start_sequence' => 1,
            'issued_at' => '2026-12-06', 'photo_size' => '3x4', 'include_photo' => '0',
        ];
        $this->post($setting, $settings + ['requires_signature' => '0', 'template' => $upload])->assertSessionHasNoErrors();
        $this->mock(\App\Services\TrainingCertificateDocxService::class, function ($mock) {
            $mock->makePartial()->shouldReceive('render')->times(3)->andReturnUsing(
                function ($template, $pdf, $training, $participant, $settings, $number, $qrUrl) {
                    $this->assertFalse($settings->include_photo);
                    if ($settings->requires_signature) {
                        $this->assertNull($qrUrl);
                    } else {
                        $this->assertStringContainsString('/verifikasi-sertifikat-program/', $qrUrl);
                    }
                    file_put_contents($pdf, '%PDF-example');
                }
            );
        });

        $generate = route('participant.learning.certificate', [$training, $activity]);
        $room = route('participant.learning.room', $training);
        $this->get(route('training-certificates.index', $training))
            ->assertOk()->assertSee('Status Sertifikat Peserta')->assertDontSee('id="generateForm"', false);
        $this->post(route('training-certificates.generate', $training))->assertForbidden();
        $this->post($generate)->assertForbidden();

        $this->actingAs($learner)->get($room)->assertOk()->assertSee('Buat Sertifikat');
        $this->post($generate)->assertSessionHasNoErrors()->assertSessionHas('success');
        $certificate = $participant->certificate()->sole();
        $this->assertSame('queued', $certificate->generation_status);
        $this->assertNull($certificate->final_file_path);
        $statusUrl = route('participant.learning.certificate.status', [$training, $activity]);
        $this->getJson($statusUrl)->assertJsonPath('status', 'queued')->assertJsonPath('requires_signature', false);
        $this->get($room)->assertOk()->assertSee('Sertifikat sedang dibuat. Silakan tunggu.');
        $this->post($generate)->assertRedirect($room.'#aktivitas-'.$activity->id);
        $queue = app('queue')->connection('certificate-generation');
        $this->assertSame(1, $queue->size('certificates'));
        $firstToken = $certificate->generation_token;
        $queue->pop('certificates')->fail(new \RuntimeException('Gangguan worker simulasi'));
        $this->getJson($statusUrl)->assertJsonPath('status', 'failed');
        $this->get($room)->assertOk()->assertSee('Coba Buat Lagi');
        $this->post($generate)->assertRedirect($room.'#aktivitas-'.$activity->id);
        $this->assertNotSame($firstToken, $certificate->fresh()->generation_token);
        $this->assertSame(1, $queue->size('certificates'));
        $queue->pop('certificates')->fire();
        $this->getJson($statusUrl)->assertJsonPath('status', 'completed');
        $certificate->refresh();
        $originalPath = $certificate->final_file_path;
        $verify = route('program-certificates.verify', $certificate->verification_token);
        $this->assertNotNull($certificate->sent_at);
        $this->assertSame(0, $certificate->electronicSignatureDocuments()->count());
        $this->post($generate)->assertRedirect($room.'#aktivitas-'.$activity->id);
        $this->assertSame($originalPath, $certificate->fresh()->final_file_path);

        $this->app['auth']->guard()->logout();
        $this->get($verify)->assertOk()->assertSee('Kelas QR MyTalenta')->assertSee($learner->name)
            ->assertSee('Sertifikat Terverifikasi')->assertDontSee($learner->nip_nik);
        $this->actingAs($learner)->get($room)->assertOk()->assertSee('Unduh Sertifikat')->assertDontSee('Buat Sertifikat');
        $this->get(route('participant-certificates.download', $certificate))->assertDownload();

        $tteLearner = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant', 'profile_category' => 'public', 'nip_nik' => '3273000000000220']);
        $tteParticipant = $training->participants()->create([
            'user_id' => $tteLearner->id, 'name' => $tteLearner->name, 'nip_nik' => $tteLearner->nip_nik, 'registration_status' => 'approved',
        ]);
        $this->actingAs($admin)->post($setting, $settings + ['requires_signature' => '1', 'signer_user_id' => $signer->id])->assertSessionHasNoErrors();
        $this->actingAs($tteLearner)->post($generate)->assertSessionHasErrors('certificate');
        $this->assertNull($tteParticipant->certificate()->first());
        $material->progress()->create(['participant_id' => $tteParticipant->id, 'manual_checked' => true]);

        $this->post($generate)->assertSessionHasNoErrors()->assertRedirect($room.'#aktivitas-'.$activity->id);
        $tte = $tteParticipant->certificate()->sole();
        $this->assertSame('queued', $tte->generation_status);
        $this->getJson($statusUrl)->assertJsonPath('status', 'queued')->assertJsonPath('requires_signature', true);
        $this->get($room)->assertOk()->assertSee('Sertifikat sedang dibuat dan akan menunggu tanda tangan elektronik.');
        $queue->pop('certificates')->fire();
        $tte->refresh();
        $this->assertNotNull($tte->generated_file_path);
        $this->assertNull($tte->final_file_path);
        $this->assertNull($tte->sent_at);
        $signatureRequest = $tte->electronicSignatureDocuments()->sole()->request;
        $this->assertSame($signer->id, $signatureRequest->actors()->sole()->user_id);
        $this->assertSame($admin->id, $signatureRequest->created_by);
        $this->post($generate)->assertRedirect($room.'#aktivitas-'.$activity->id);
        $this->assertSame(1, $tte->electronicSignatureDocuments()->count());
        $this->get($verify)->assertOk();

        $this->get($room)->assertOk()->assertSee('menunggu tanda tangan')->assertDontSee('Unduh Sertifikat');
        $this->get(route('participant.history'))->assertOk()->assertSee('Menunggu Tanda Tangan');
        $this->get(route('participant-certificates.download', $tte))->assertNotFound();

        // Re-uploading the original file keeps issued certificates available.
        $this->actingAs($admin)->post($setting, $settings + [
            'requires_signature' => '1', 'signer_user_id' => $signer->id, 'template' => $upload,
        ])->assertSessionHasNoErrors();
        $this->assertSame($originalPath, $certificate->fresh()->final_file_path);

        $pendingLearner = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant', 'profile_category' => 'public']);
        $pendingParticipant = $training->participants()->create([
            'user_id' => $pendingLearner->id, 'name' => $pendingLearner->name,
            'nip_nik' => $pendingLearner->nik, 'registration_status' => 'approved',
        ]);
        $material->progress()->create(['participant_id' => $pendingParticipant->id, 'manual_checked' => true]);
        $this->actingAs($pendingLearner)->post($generate)->assertSessionHasNoErrors();
        $this->assertSame(1, $queue->size('certificates'));
        $this->actingAs($admin);

        $replacementPath = tempnam(sys_get_temp_dir(), 'template-revision-');
        $oldDocument = $tte->electronicSignatureDocuments()->sole();
        try {
            copy($templatePath, $replacementPath);
            $zip = new \ZipArchive();
            $this->assertTrue($zip->open($replacementPath));
            $zip->addFromString('template-revision.txt', 'Template revisi');
            $zip->close();
            $replacement = new \Illuminate\Http\UploadedFile($replacementPath, 'template-baru.docx', null, UPLOAD_ERR_OK, true);
            $this->post($setting, $settings + ['requires_signature' => '0', 'template' => $replacement])->assertSessionHasNoErrors();
        } finally {
            @unlink($replacementPath);
        }
        $queue->pop('certificates')->fire();
        $this->assertSame('template_changed', $pendingParticipant->certificate()->sole()->generation_status);
        $this->assertNull($pendingParticipant->certificate()->sole()->generated_file_path);
        $this->assertSame('superseded', $oldDocument->fresh()->status);
        $this->assertSame('superseded', $oldDocument->actions()->sole()->status);
        $this->assertSame('superseded', $signatureRequest->fresh()->status);
        $this->get(route('electronic-signatures.index', ['source' => 'training_certificates']))->assertOk()->assertSee('Template diperbarui');
        $this->get(route('electronic-signatures.show', $signatureRequest))->assertOk()->assertSee('Digantikan');
        $this->get(route('electronic-signatures.verify', $oldDocument->verification_token))->assertStatus(410);
        $this->assertSame('template_changed', $certificate->fresh()->generation_status);
        $this->assertNull($certificate->fresh()->downloaded_at);
        $this->get($verify)->assertNotFound();

        $this->actingAs($learner)->get($room)->assertOk()->assertSee('Buat Ulang Sertifikat')->assertDontSee('Unduh Sertifikat');
        $this->get(route('participant-certificates.download', $certificate))->assertNotFound();
        $this->post($generate)->assertSessionHasNoErrors();
        $queue->pop('certificates')->fire();
        $regenerated = $certificate->fresh();
        $this->assertNotSame($originalPath, $regenerated->final_file_path);
        $this->assertSame($certificate->certificate_number, $regenerated->certificate_number);
        $this->assertNotSame($certificate->verification_token, $regenerated->verification_token);
        $this->get(route('participant-certificates.download', $regenerated))->assertDownload();
    }

    public function test_program_history_and_certificate_activity_follow_learning_completion(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'superadmin']);
        $learner = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant', 'profile_category' => 'asn', 'nip_nik' => '3273000000000130']);
        $training = Training::create([
            'nama_pelatihan' => 'Kelas Bersertifikat', 'program_space' => 'sistapraja', 'bidang' => 'Bidang Uji',
            'model' => 'standar', 'metode' => 'mooc', 'lokasi' => 'Daring', 'angkatan' => 'I',
            'jumlah_peserta' => 20, 'jp' => 8, 'tgl_mulai' => '2026-12-05', 'tgl_selesai' => '2026-12-06',
        ]);
        $training->forceFill(['thumbnail_path' => 'trainings/thumbnails/kelas-peserta.jpg'])->save();
        $participant = $training->participants()->create([
            'user_id' => $learner->id, 'name' => $learner->name, 'nip_nik' => $learner->nip_nik, 'registration_status' => 'approved',
        ]);
        $store = route('sistapraja.kelas.store', $training);
        $this->actingAs($admin)->get(route('sistapraja.kelas.create', $training))
            ->assertOk()->assertDontSee('value="certificate"', false);
        $this->post($store, ['type' => 'section', 'title' => 'Modul'])->assertSessionHasNoErrors();
        $section = LearningActivity::where('training_id', $training->id)->sole();
        $this->get(route('sistapraja.kelas.create', ['training' => $training, 'parent_id' => $section->id]))
            ->assertOk()->assertSee('value="certificate"', false);
        $this->post($store, ['type' => 'link', 'link_url' => 'https://example.com/materi', 'title' => 'Materi Wajib', 'parent_id' => $section->id])->assertSessionHasNoErrors();
        $this->post($store, ['type' => 'link', 'link_url' => 'https://example.com/materi', 'title' => 'Materi Lanjutan', 'parent_id' => $section->id])->assertSessionHasNoErrors();
        $certificateActivity = ['type' => 'certificate', 'title' => 'Sertifikat Kelas', 'parent_id' => $section->id];
        $this->post($store, $certificateActivity)->assertSessionHasNoErrors();
        $this->post($store, $certificateActivity)->assertSessionHasErrors('type');
        $this->put(route('sistapraja.kelas.publish', $training), ['published' => 1])->assertSessionHasNoErrors();

        $settingRoute = route('training-certificates.index', $training);
        $this->get(route('sistapraja.kelas.manage', $training))->assertOk()->assertSee('Atur Sertifikat')->assertSee($settingRoute);
        $this->get($settingRoute)->assertOk()
            ->assertViewHas('participants', fn ($participants) => $participants->isEmpty());
        $this->post(route('training-certificates.setting', $training), [
            'name' => 'Sertifikat Pelatihan', 'number_format' => 'TEST/{X:3}/{TAHUN}', 'start_sequence' => 1,
            'issued_at' => '2026-12-06', 'photo_size' => '3x4',
        ])->assertSessionHasNoErrors();
        $setting = \App\Models\TrainingCertificateSetting::where('training_id', $training->id)->sole();
        Storage::disk('local')->put('certificates/example.pdf', '%PDF-example');
        $certificate = $participant->certificate()->create([
            'training_id' => $training->id, 'training_certificate_setting_id' => $setting->id,
            'sequence_number' => 1, 'certificate_number' => 'TEST/001/2026',
            'final_file_path' => 'certificates/example.pdf', 'sent_at' => now(),
        ]);
        $room = route('participant.learning.room', $training);
        $history = route('participant.history');
        $download = route('participant-certificates.download', $certificate);
        $this->actingAs($learner)->get($room)->assertOk()->assertSee('Kembali ke Riwayat Pelatihan')->assertSee($history)
            ->assertSee('Selesaikan aktivitas pembelajaran')->assertDontSee($download);
        $this->get($history)->assertOk()->assertSee('Kelas Bersertifikat')->assertSee('Belum Selesai')->assertDontSee($download);
        $this->get($download)->assertForbidden();

        $this->get(route('participant.trainings'))->assertRedirect(route('participant.dashboard').'#pelatihan-aktif');
        $active = route('participant.dashboard');
        $this->get($active)->assertOk()->assertSee('Pembelajaran Mandiri')
            ->assertSee('trainings/thumbnails/kelas-peserta.jpg')->assertSee('Kelas Bersertifikat')
            ->assertSee('Buka Ruang Belajar')->assertSee('aria-valuenow="0"', false);
        $dashboard = route('participant.dashboard');
        $this->get($dashboard)->assertOk()->assertSee('Pelatihan Belum Selesai')->assertSee('Kelas Bersertifikat')
            ->assertSee($room)->assertSee('aria-valuenow="0"', false);

        [$material, $next] = $section->children()->where('type', 'link')->get()->all();
        $this->post(route('participant.learning.manual', [$training, $material]))->assertRedirect();
        $this->get($active)->assertOk()->assertSee('aria-valuenow="33"', false);
        $this->get($dashboard)->assertOk()->assertSee('aria-valuenow="33"', false);
        $this->post(route('participant.learning.manual', [$training, $next]))->assertRedirect();
        $this->get($active)->assertOk()->assertSee('aria-valuenow="66"', false);
        $this->get($room)->assertOk()->assertSee('66%')->assertSee('Unduh Sertifikat')->assertSee($download);
        $this->get($history)->assertOk()->assertSee('Belum Selesai')->assertSee($download);
        $this->get($download)->assertDownload($learner->nip_nik.'.pdf');
        $this->get($active)->assertOk()->assertDontSee('id="independent-training-title"', false);
        $this->get($dashboard)->assertOk()->assertDontSee('Kelas Bersertifikat');
        $this->get(route('participant.sistapraja'))->assertOk()->assertDontSee('>Kelas Bersertifikat</h3>', false);
        $this->get($room)->assertOk()->assertSee('100%')->assertSee('Unduh Sertifikat');
        $this->get($history)->assertOk()->assertSee('Belajar Lagi')->assertSee('aria-valuenow="100"', false)->assertSee($download);
        $this->actingAs($admin)->get($settingRoute)->assertOk()
            ->assertViewHas('participants', fn ($participants) => $participants->contains('id', $participant->id));
    }

    public function test_internal_managers_can_copy_between_platforms_and_organizers(): void
    {
        $bidang = \App\Models\Bidang::names()[0];
        $admin = User::factory()->create(['role' => 'admin_bidang', 'bidang' => $bidang]);
        $superadmin = User::factory()->create(['role' => 'superadmin']);
        $organizer = \App\Models\LearningOrganizer::create(['name' => 'Mitra Tujuan', 'type' => 'external', 'platform' => 'sistapraja']);
        $source = Training::create([
            'nama_pelatihan' => 'Kelas Lintas Platform', 'bidang' => $bidang, 'model' => 'standar',
            'metode' => 'klasikal', 'lokasi' => 'Bandung', 'angkatan' => 'I',
            'jumlah_peserta' => 20, 'jp' => 8, 'tgl_mulai' => '2026-12-10', 'tgl_selesai' => '2026-12-11',
        ])->refresh();
        $url = route('trainings.program-duplicate', $source);
        $this->actingAs($admin)->get(route('trainings.index'))->assertOk()
            ->assertSee('Penyelenggara tujuan')->assertSee('Mitra Tujuan')->assertSee('Pelatihan Khusus Integral');
        $this->post($url, [
            'destination' => 'sistapraja', 'destination_organizer' => (string) $organizer->id,
            'duplicate_name' => 'Kelas Mitra',
        ])->assertSessionHasNoErrors()->assertRedirect(route('trainings.index'));
        $copy = Training::where('nama_pelatihan', 'Kelas Mitra')->sole();
        $this->assertSame($organizer->id, $copy->learning_organizer_id);
        $this->assertSame($organizer->name, $copy->bidang);
        $this->assertSame('mooc', $copy->metode);
        $this->assertFalse((bool) $copy->learning_published);
        $this->actingAs($superadmin)->post(route('trainings.program-duplicate', $copy), [
            'destination' => 'pelatihan', 'destination_organizer' => 'integral', 'destination_bidang' => $bidang,
            'duplicate_name' => 'Kelas Integral Kembali',
        ])->assertSessionHasNoErrors()->assertRedirect(route('sistapraja.index'));
        $returned = Training::where('nama_pelatihan', 'Kelas Integral Kembali')->sole();
        $this->assertNull($returned->learning_organizer_id);
        $this->assertSame($bidang, $returned->bidang);
        $this->assertSame('daring', $returned->metode);
        $this->assertSame('asn', $returned->special_audience);
        $this->assertFalse($returned->participants()->exists());
    }

    public function test_integral_training_can_be_duplicated_from_its_list(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin']);
        $source = Training::create([
            'nama_pelatihan' => 'Kelas Integral Uji', 'bidang' => 'Bidang Uji', 'model' => 'blended',
            'metode' => 'blended', 'lokasi' => 'Bandung', 'angkatan' => 'I',
            'jumlah_peserta' => 20, 'jp' => 8, 'tgl_mulai' => '2026-12-10', 'tgl_selesai' => '2026-12-11',
        ])->refresh();
        $source->stages()->create([
            'nama_tahapan' => 'Mandiri', 'metode' => 'daring', 'tgl_mulai' => '2026-12-10', 'tgl_selesai' => '2026-12-11',
        ]);
        $participant = $source->participants()->create(['name' => 'Peserta Uji', 'nip_nik' => '1111111111111111']);
        $section = LearningActivity::forceCreate(['training_id' => $source->id, 'type' => 'section', 'title' => 'Materi']);
        $activity = LearningActivity::forceCreate([
            'training_id' => $source->id, 'parent_id' => $section->id, 'type' => 'link',
            'title' => 'Bacaan', 'link_url' => 'https://example.test/materi',
        ]);
        $activity->progress()->create(['participant_id' => $participant->id, 'manual_checked' => true]);

        $list = route('trainings.index');
        $duplicate = route('trainings.program-duplicate', $source);
        $this->actingAs($admin)->get($list)->assertOk()->assertSee($duplicate);
        $this->post($duplicate, ['destination' => 'pelatihan', 'duplicate_name' => 'Salinan Integral'])
            ->assertSessionHasNoErrors()->assertRedirect($list);

        $copy = Training::where('nama_pelatihan', 'Salinan Integral')->sole();
        $copiedSection = LearningActivity::where('training_id', $copy->id)->where('type', 'section')->sole();
        $copiedActivity = $copiedSection->children()->sole();
        $this->assertSame('Mandiri', $copy->stages()->sole()->nama_tahapan);
        $this->assertSame($activity->link_url, $copiedActivity->link_url);
        $this->assertFalse($copy->participants()->exists());
        $this->assertFalse($copiedActivity->progress()->exists());
    }

    public function test_program_can_be_duplicated_across_platforms_with_an_independent_empty_classroom(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        Storage::disk('public')->put('trainings/thumbnails/source.jpg', 'gambar');
        Storage::disk('local')->put('learning/materials/source.pdf', 'materi');

        $admin = User::factory()->create(['role' => 'admin_bidang', 'bidang' => 'Bidang Uji']);
        $other = User::factory()->create(['role' => 'admin_bidang', 'bidang' => 'Bidang Lain']);
        $learner = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant']);
        $source = Training::create([
            'nama_pelatihan' => 'Kelas Asal', 'program_space' => 'sistapraja', 'registration_mode' => 'public',
            'bidang' => $admin->bidang, 'model' => 'standar', 'metode' => 'mooc', 'lokasi' => 'Daring',
            'angkatan' => 'I', 'jumlah_peserta' => 20, 'jp' => 8,
            'tgl_mulai' => '2026-12-05', 'tgl_selesai' => '2026-12-06', 'created_by' => $admin->id,
        ]);
        $source->forceFill(['learning_published' => true, 'learning_sequential' => true,
            'thumbnail_path' => 'trainings/thumbnails/source.jpg'])->save();
        $participant = $source->participants()->create([
            'user_id' => $learner->id, 'name' => $learner->name, 'nip_nik' => '3273000000000111', 'registration_status' => 'approved',
        ]);
        $part = new LearningActivity(['type' => 'section', 'title' => 'Bagian Awal', 'position' => 1]);
        $part->training()->associate($source);
        $part->save();
        $quiz = $part->children()->make([
            'type' => 'quiz', 'title' => 'Kuis Awal', 'position' => 2,
            'quiz' => ['questions' => [['id' => 'question-1', 'text' => 'Contoh?']]],
        ]);
        $quiz->training()->associate($source);
        $quiz->save();
        $quiz->progress()->create(['participant_id' => $participant->id, 'automatic_checked' => true]);
        $material = $part->children()->make([
            'type' => 'file', 'title' => 'Bahan Ajar', 'path' => 'learning/materials/source.pdf', 'filename' => 'materi.pdf',
            'position' => 1, 'grader_user_id' => $admin->id,
        ]);
        $material->training()->associate($source);
        $material->save();
        $project = $part->children()->make(['type' => 'mini_project', 'title' => 'Proyek', 'position' => 3]);
        $project->training()->associate($source);
        $project->save();
        $project->projectGroups()->create(['name' => 'Tim A', 'grader_user_id' => $admin->id, 'participant_ids' => [$participant->id]]);

        $duplicate = route('trainings.program-duplicate', $source);
        $payload = ['destination' => 'my-talenta-jabar', 'duplicate_name' => 'Kelas Salinan'];
        $this->actingAs($other)->post($duplicate, $payload)->assertForbidden();
        $this->actingAs($admin)->get(route('sistapraja.index'))->assertOk()->assertSee('Duplikat Pelatihan');
        $this->post($duplicate, $payload)->assertSessionHasNoErrors()->assertRedirect(route('sistapraja.index'));
        $copy = Training::where('nama_pelatihan', 'Kelas Salinan')->sole();
        $this->assertSame('my-talenta-jabar', $copy->program_space);
        $this->assertSame('private', $copy->registration_mode);
        $this->assertNotSame($source->proper_uid, $copy->proper_uid);
        $this->assertTrue((bool) $copy->learning_sequential);
        $this->assertFalse((bool) $copy->learning_published);
        $this->assertSame(0, $copy->participants()->count());
        $this->assertNotNull($copy->folder);
        $this->assertNotSame($source->thumbnail_path, $copy->thumbnail_path);
        $this->assertSame('gambar', Storage::disk('public')->get($copy->thumbnail_path));

        $copyPart = LearningActivity::where('training_id', $copy->id)->where('type', 'section')->sole();
        [$copyMaterial, $copyQuiz, $copyProject] = $copyPart->children()->get()->all();
        $this->assertSame($quiz->quiz, $copyQuiz->quiz);
        $this->assertSame(0, $copyQuiz->progress()->count());
        $this->assertNull($copyMaterial->grader_user_id);
        $this->assertNotSame($material->path, $copyMaterial->path);
        $this->assertSame('materi', Storage::disk('local')->get($copyMaterial->path));
        $copyGroup = $copyProject->projectGroups()->sole();
        $this->assertSame('Tim A', $copyGroup->name);
        $this->assertSame([], $copyGroup->participant_ids);
        $this->assertNull($copyGroup->grader_user_id);

        $this->post(route('trainings.program-duplicate', $copy), ['destination' => 'sistapraja', 'duplicate_name' => 'Salinan Balik'])
            ->assertSessionHasNoErrors()->assertRedirect(route('my-talenta-jabar.index'));
        $this->assertDatabaseHas('trainings', ['nama_pelatihan' => 'Salinan Balik', 'program_space' => 'sistapraja']);

        Storage::disk('local')->delete($material->path);
        $publicFiles = Storage::disk('public')->allFiles();
        $this->post($duplicate, ['destination' => 'my-talenta-jabar', 'duplicate_name' => 'Salinan Gagal'])
            ->assertSessionHasErrors('duplicate');
        $this->assertDatabaseMissing('trainings', ['nama_pelatihan' => 'Salinan Gagal']);
        $this->assertSame($publicFiles, Storage::disk('public')->allFiles());
    }

    public function test_admin_can_create_and_manage_trainings_in_separate_program_menus(): void
    {
        $admin = User::factory()->create(['role' => 'admin_bidang', 'bidang' => 'Bidang Uji']);
        $this->actingAs($admin);
        $fields = [
            'bidang' => 'Bidang Uji', 'model' => 'standar', 'lokasi' => 'BPSDM',
            'angkatan' => 'I', 'jumlah_peserta' => 20, 'jp' => 8,
            'tgl_mulai' => '2026-12-05', 'tgl_selesai' => '2026-12-06',
        ];
        foreach (Training::PROGRAM_SPACES as $space => $label) {
            $list = route($space.'.index');
            $name = 'Uji pelatihan '.$space;
            $create = route('trainings.create', ['program_space' => $space]);
            $this->get($list)->assertOk()->assertSee($create)->assertDontSee('Pilih model pelatihan');
            $this->get($create)
                ->assertOk()->assertSee('name="program_space" value="'.$space.'"', false)
                ->assertDontSee('name="program_evaluasi"', false)->assertSee('Jenis Pembelajaran')
                ->assertSee('MOOC')->assertSee('Webinar')->assertSee('Micro Teaching')
                ->assertDontSee('value="klasikal"', false);
            $data = $fields + ['program_space' => $space, 'nama_pelatihan' => $name];
            $this->post(route('trainings.store'), $data + ['metode' => 'klasikal'])->assertSessionHasErrors('metode');
            $this->post(route('trainings.store'), $data + ['metode' => 'mooc'])
                ->assertSessionHasNoErrors()->assertRedirect($list);
            $training = Training::where('program_space', $space)->sole();
            $this->assertSame('mooc', $training->metode);
            $this->get(route('trainings.edit', $training))->assertOk()->assertDontSee('name="program_evaluasi"', false);
            $this->put(route('trainings.update', $training), $data + ['metode' => 'micro teaching'])
                ->assertSessionHasNoErrors()->assertRedirect(route('trainings.program-details', $training));
            $this->assertSame('micro teaching', $training->fresh()->metode);
            $this->put(route('trainings.update', $training), $data + ['metode' => 'webinar'])
                ->assertSessionHasNoErrors()->assertRedirect(route('trainings.program-details', $training));
            $this->assertSame('webinar', $training->fresh()->metode);
            $detail = route('trainings.program-details', $training);
            $this->get($list)->assertOk()->assertSee($name)->assertSee($detail)
                ->assertSeeInOrder(['Jadwal Pengajar</div>', 'Monitoring Jadwal Harian</div>', 'Kelola Alumni</div>', 'Pembelajaran Mandiri dan Micro Teaching', 'Kelola Sistapraja</div>', 'Kelola MyTalentaJabar</div>', 'Wiscoverse</div>'], false);
            $this->get(route('trainings.participants', $training))
                ->assertOk()->assertViewHas('programSpace', $space);
            $room = route($space.'.kelas.manage', $training);
            $this->get(route('trainings.manage', $training))->assertRedirect($detail);
            $this->get(route('learning.manage', $training))->assertNotFound();
            $otherSpace = $space === 'sistapraja' ? 'my-talenta-jabar' : 'sistapraja';
            $this->get(route($otherSpace.'.kelas.manage', $training))->assertNotFound();
            $this->get($room)->assertOk()->assertSee($name)->assertSee('Kembali ke Detail Program')->assertSee($detail)
                ->assertSee('Tambah Header')->assertSee('Kelola Peserta')->assertDontSee('Ekspor Progres Peserta');
            $this->get($detail)->assertOk()
                ->assertSee('Pendaftaran Peserta')->assertSee('Edit Pelatihan')->assertSee($room)
                ->assertSee('Ekspor Progres Peserta')->assertSee(route($space.'.kelas.progress.export', [$training, 'perangkat-daerah']))
                ->assertDontSee('Tautan pendaftaran');
            $store = route($space.'.kelas.store', $training);
            $this->post(route('learning.store', $training), ['type' => 'section', 'title' => 'Materi lain'])->assertNotFound();
            $this->post($store, ['type' => 'section', 'title' => 'Materi Awal'])->assertSessionHasNoErrors()->assertRedirect($room);
            $section = \App\Models\LearningActivity::where('training_id', $training->id)->sole();
            $this->post($store, ['type' => 'link', 'link_url' => 'https://example.com/materi', 'title' => 'Panduan Kelas', 'parent_id' => $section->id])->assertSessionHasNoErrors();
            $this->get($list)->assertSee('Nonaktif')->assertSee('Aktifkan Pelatihan');
            $this->put(route($space.'.kelas.publish', $training), ['published' => 1])
                ->assertSessionHasNoErrors()->assertRedirect($list);
            $this->get($list)->assertSee('Aktif')->assertSee('Nonaktifkan Pelatihan');
            $this->get($room)->assertOk()->assertSee('Panduan Kelas')
                ->assertDontSee('Sembunyikan Kelas')->assertDontSee('Terbitkan Kelas');
        }
        $this->get(route('sistapraja.index'))->assertDontSee('Uji pelatihan my-talenta-jabar');
        $this->get(route('my-talenta-jabar.index'))->assertDontSee('Uji pelatihan sistapraja');
        $this->get(route('trainings.index'))->assertDontSee('Uji pelatihan sistapraja')->assertDontSee('Uji pelatihan my-talenta-jabar');
        $this->actingAs(User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant']))->get(route('sistapraja.index'))->assertForbidden();
    }
}
