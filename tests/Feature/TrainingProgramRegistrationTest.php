<?php

namespace Tests\Feature;

use App\Models\Training;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TrainingProgramRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_participant_menu_and_catalog_follow_profile_category(): void
    {
        $asn = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant', 'profile_category' => 'asn']);
        $public = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant', 'profile_category' => 'public']);
        $unclassified = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant', 'profile_category' => null]);
        $fields = [
            'bidang' => 'Bidang Uji', 'model' => 'standar', 'metode' => 'mooc', 'lokasi' => 'Daring',
            'angkatan' => 'I', 'jumlah_peserta' => 20, 'jp' => 8, 'tgl_mulai' => '2026-12-05', 'tgl_selesai' => '2026-12-06',
        ];
        $publicAsn = Training::create($fields + ['nama_pelatihan' => 'Kelas Publik ASN', 'program_space' => 'sistapraja', 'registration_mode' => 'public']);
        $publicAsn->forceFill(['thumbnail_path' => 'training-thumbnails/asn.jpg', 'learning_published' => true])->save();
        $publicClass = Training::create($fields + ['nama_pelatihan' => 'Kelas Publik Masyarakat', 'program_space' => 'my-talenta-jabar', 'registration_mode' => 'approval']);
        $publicClass->forceFill(['learning_published' => true])->save();
        $privateAsn = Training::create($fields + ['nama_pelatihan' => 'Kelas Undangan ASN', 'program_space' => 'sistapraja', 'registration_mode' => 'private']);

        $privateAsn->forceFill(['learning_published' => true])->save();
        $inactive = Training::create($fields + ['nama_pelatihan' => 'Kelas Arsip Nonaktif', 'program_space' => 'sistapraja', 'registration_mode' => 'public']);
        if (DB::getDriverName() === 'sqlite') {
            DB::connection()->getPdo()->sqliteCreateFunction('CONCAT', fn (...$parts) => implode('', $parts));
        }
        $this->get('/')->assertOk()->assertSee('Kelas Publik ASN')->assertDontSee('Kelas Arsip Nonaktif');

        Training::create(array_replace($fields, ['nama_pelatihan' => 'Blended ASN Uji', 'program_space' => 'pelatihan', 'special_audience' => 'asn', 'metode' => 'klasikal']));
        Training::create(array_replace($fields, ['nama_pelatihan' => 'Blended Masyarakat Uji', 'program_space' => 'pelatihan', 'special_audience' => 'public', 'metode' => 'klasikal']));
        $this->get(route('landing', ['audience' => 'asn']))->assertOk()->assertSee('Kelas Publik ASN')->assertSee('Blended ASN Uji')
            ->assertDontSee('Kelas Publik Masyarakat')->assertDontSee('Blended Masyarakat Uji');
        $this->get(route('landing', ['audience' => 'public']))->assertOk()->assertSee('Kelas Publik Masyarakat')->assertSee('Blended Masyarakat Uji')
            ->assertDontSee('Kelas Publik ASN')->assertDontSee('Blended ASN Uji');

        $asnCatalog = route('public.training.catalog', 'sistapraja');
        $communityCatalog = route('public.training.catalog', 'mytalenta-jabar');
        $this->get(route('landing'))->assertOk()->assertSee($asnCatalog)->assertSee($communityCatalog);
        $this->get($asnCatalog.'?audience=public')->assertOk()->assertSee('Kelas Publik ASN')->assertSee('Blended ASN Uji')
            ->assertDontSee('Kelas Publik Masyarakat')->assertDontSee('id="layout-menu"', false);
        $this->get($communityCatalog)->assertOk()->assertSee('Kelas Publik Masyarakat')->assertSee('Blended Masyarakat Uji')
            ->assertDontSee('Kelas Publik ASN')->assertDontSee('id="layout-menu"', false);
        $this->get(route('public.training.overview', ['training' => $publicAsn, 'from' => 'public-catalog', 'catalog' => 'sistapraja']))
            ->assertOk()->assertSee($asnCatalog.'#daftar-pelatihan');

        $sistapraja = route('participant.sistapraja');
        $myTalenta = route('participant.my-talenta-jabar');
        $this->actingAs($asn)->get(route('participant.dashboard'))->assertOk()
            ->assertSeeInOrder(['Dashboard Saya', 'Pelatihan dan Manajemen Pengetahuan', 'Sistapraja'])->assertDontSee(route('participant.trainings'))
            ->assertDontSee($myTalenta);
        $this->get($sistapraja)->assertOk()->assertSee('Kelas Publik ASN')
            ->assertDontSee('Kelas Publik Masyarakat')->assertSee('Kelas Undangan ASN')->assertDontSee('Kelas Arsip Nonaktif')
            ->assertSee('training-thumbnails/asn.jpg')->assertSee('public-training-cover')
            ->assertSee('Peserta ditambahkan oleh admin.')->assertDontSee(route('participant.program-registration', $privateAsn->proper_uid));
        $privateAsn->participants()->create([
            'user_id' => $asn->id, 'name' => $asn->name, 'nip_nik' => '3273000000000111', 'registration_status' => 'approved',
        ]);
        $this->get($sistapraja)->assertOk()->assertSee('1 peserta')->assertSee('Anda sudah terdaftar.')
            ->assertSee(route('public.training.overview', ['training' => $privateAsn, 'from' => 'participant']))
            ->assertDontSee(route('participant.learning.room', $privateAsn));
        $this->get(route('public.training.overview', $privateAsn))->assertOk()->assertSee(route('participant.learning.room', $privateAsn));
        $this->get($sistapraja.'?program=webinar')->assertOk()->assertDontSee('Kelas Publik ASN');
        $this->get(route('participant.program-registration', $inactive->proper_uid))->assertNotFound();
        $this->get($myTalenta)->assertNotFound();

        $this->actingAs($public)->get($myTalenta)->assertOk()->assertSee('Kelas Publik Masyarakat')->assertDontSee($sistapraja);
        $this->get($sistapraja)->assertNotFound();
        $this->actingAs($unclassified)->get(route('participant.dashboard'))->assertRedirect(route('participant.profile.complete'));
        $assetAdmin = User::factory()->create(['role' => 'admin_aset', 'profile_category' => 'public']);
        $this->actingAs($assetAdmin)->get($myTalenta)->assertOk()
            ->assertSeeInOrder(['Pelatihan dan Manajemen Pengetahuan', 'MyTalenta Jabar</div>', 'Wiscoverse</div>', 'MyTalenta Kolaborasi</div>'], false)
            ->assertSee('Kelas Publik Masyarakat')->assertDontSee('Kelas Publik ASN')->assertDontSee($sistapraja);
        $this->get(route('participant.my-talenta-jabar.collaboration'))->assertOk();
        $this->get(route('participant.sistapraja.collaboration'))->assertNotFound();

        $admin = User::factory()->create(['role' => 'superadmin', 'profile_category' => 'asn']);
        $this->actingAs($admin)->get($sistapraja)->assertOk()
            ->assertSeeInOrder(['Jadwal Pengajar</div>', 'Monitoring Jadwal Harian</div>', 'Hasil Evaluasi Pasca Level 3 &amp; 4</div>', 'Kelola Alumni</div>', 'Kelola MyTalentaJabar</div>', 'Wiscoverse</div>', 'Pelatihan dan Manajemen Pengetahuan', 'Sistapraja</div>', 'Sistapraja Kolaborasi</div>'], false)
            ->assertSee('Kelas Publik ASN')->assertDontSee('Kelas Publik Masyarakat')
            ->assertSee(route('my-talenta-jabar.index'))->assertDontSee($myTalenta);
        $this->get(route('participant.sistapraja.collaboration'))->assertOk();
        $this->get($myTalenta)->assertNotFound();
        $this->get(route('public.training.overview', ['training' => $publicAsn, 'from' => 'participant']))
            ->assertOk()->assertSee($sistapraja);
        $this->actingAs($admin)->put(route('sistapraja.kelas.publish', $privateAsn), ['published' => 0])
            ->assertRedirect(route('sistapraja.index'));
        $this->get('/')->assertOk()->assertDontSee('Kelas Undangan ASN');
        $this->actingAs($asn)->get($sistapraja)->assertOk()->assertDontSee('Kelas Undangan ASN');
        $this->get(route('participant.training.show', $privateAsn))->assertNotFound();
        $this->assertSame(1, $privateAsn->participants()->count());
    }

    public function test_admin_enrolled_special_training_opens_published_room_without_document_checks(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-05 12:00', 'Asia/Jakarta'));
        $admin = User::factory()->create(['role' => 'superadmin']);
        $learner = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant', 'nip_nik' => '3201000000000456']);
        $training = Training::create([
            'nama_pelatihan' => 'Pelatihan Khusus Integral', 'bidang' => 'Bidang Uji', 'model' => 'standar',
            'metode' => 'klasikal', 'lokasi' => 'Bandung', 'angkatan' => 'I', 'jumlah_peserta' => 20,
            'jp' => 8, 'tgl_mulai' => '2026-12-05', 'tgl_selesai' => '2026-12-06',
        ]);
        $training->forceFill(['learning_published' => true])->save();
        $this->actingAs($learner)->get(route('public.training.overview', $training))->assertOk()
            ->assertSee('Daftar dengan Token')->assertSee(route('participant.special-registration', $training));
        $this->actingAs($admin)->post(route('participants.store', $training), ['user_id' => $learner->id])
            ->assertSessionHas('success');
        $this->assertSame('approved', $training->participants()->sole()->registration_status);

        $room = route('participant.learning.room', $training);
        $this->actingAs($learner)->get(route('participant.trainings'))->assertRedirect(route('participant.dashboard').'#pelatihan-aktif');
        $this->get(route('participant.dashboard'))->assertOk()->assertSee('Pelatihan Belum Selesai')
            ->assertSee('Pelatihan Khusus Integral')->assertSee($room)->assertSee(route('participant.training.show', $training))
            ->assertSee('Checklist Kewajiban')->assertSee('JADWAL ACARA')->assertSee('scheduleModal'.$training->id);
        $this->get($room)->assertOk()->assertSee('Ruang Belajar Digital')->assertSee('Kembali ke Riwayat Pelatihan')->assertSee(route('participant.history'));
        $this->get(route('participant.history'))->assertOk()->assertSee(route('participant.training.show', $training))->assertDontSee($room);
    }

    public function test_public_program_catalog_and_all_registration_modes_share_participant_records(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-05 12:00', 'Asia/Jakarta'));
        if (DB::getDriverName() === 'sqlite') {
            DB::connection()->getPdo()->sqliteCreateFunction('CONCAT', fn (...$parts) => implode('', $parts));
        }
        $admin = User::factory()->create(['role' => 'admin_bidang', 'bidang' => 'Bidang Uji']);
        $learner = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant', 'nip_nik' => '3201000000000123']);
        $fields = [
            'bidang' => $admin->bidang, 'model' => 'standar', 'metode' => 'mooc', 'lokasi' => 'Daring',
            'angkatan' => 'I', 'jumlah_peserta' => 20, 'jp' => 8, 'tgl_mulai' => '2026-12-05', 'tgl_selesai' => '2026-12-06',
        ];
        $cases = [
            'Terbuka MOOC' => ['program_space' => 'sistapraja', 'registration_mode' => 'public'],
            'Bersandi MOOC' => ['program_space' => 'sistapraja', 'registration_mode' => 'public', 'password' => 'Sandi kelas uji'],
            'Persetujuan Micro' => ['program_space' => 'my-talenta-jabar', 'registration_mode' => 'approval', 'metode' => 'micro teaching'],
            'Undangan Micro' => ['program_space' => 'my-talenta-jabar', 'registration_mode' => 'private', 'metode' => 'micro teaching'],
            'MOOC Mandiri Lintas Program' => ['program_space' => 'my-talenta-jabar', 'registration_mode' => 'public'],
            'Sesi Webinar Uji' => ['program_space' => 'sistapraja', 'registration_mode' => 'public', 'metode' => 'webinar'],
        ];
        foreach ($cases as $title => $case) {
            $this->actingAs($admin)->post(route('trainings.store'), ['nama_pelatihan' => $title] + $case + $fields)->assertSessionHasNoErrors();
        }
        $trainings = Training::all()->keyBy('nama_pelatihan');
        foreach ($trainings as $training) {
            $this->put(route($training->classroomRoute('publish'), $training), ['published' => 1])->assertSessionHasNoErrors();
        }
        [$open, $password, $approval, $private] = array_map(fn ($title) => $trainings[$title], array_keys($cases));
        $this->assertTrue(Hash::check('Sandi kelas uji', $password->registration_password_hash));
        $this->assertArrayNotHasKey('registration_password_hash', $password->toArray());
        $this->assertArrayNotHasKey('registration_password_encrypted', $password->toArray());
        $this->assertNotSame('Sandi kelas uji', $password->getRawOriginal('registration_password_encrypted'));
        $reveal = route('trainings.registration-password', $password);
        $this->get(route('trainings.edit', $password))->assertOk()->assertSee('Tampilkan kata sandi')->assertDontSee('Sandi kelas uji')
            ->assertDontSee('Kata sandi baru (opsional)')->assertDontSee('savedRegistrationPassword')->assertDontSee('Hapus kata sandi tersimpan');
        $this->getJson($reveal)->assertOk()->assertJsonPath('password', 'Sandi kelas uji');
        $this->assertNull($open->registration_password_hash);
        $register = fn (Training $training) => route('participant.program-registration.store', $training->proper_uid);
        $registration = fn (Training $training) => route('participant.program-registration', $training->proper_uid);
        $this->app['auth']->guard()->logout();
        $this->get('/')->assertOk()->assertSee('Terbuka MOOC')->assertSee('Undangan Micro')->assertSee(route('public.training.overview', ['training' => $approval, 'from' => 'landing']))
            ->assertSeeInOrder(['class="public-training-cover"', 'class="public-training-register"', 'Lihat Detail'], false)
            ->assertDontSee($registration($approval))
            ->assertDontSee($registration($private))->assertDontSee('Sandi kelas uji');
        $this->get(route('landing', ['program' => 'mooc']))->assertOk()->assertSee('Terbuka MOOC')->assertSee('MOOC Mandiri Lintas Program')->assertSee('>Umum</span>', false)
            ->assertDontSee('Undangan Micro')->assertDontSee('Sesi Webinar Uji');
        $this->get(route('landing', ['program' => 'micro teaching']))->assertOk()->assertSee('Undangan Micro')->assertSee('>Khusus</span>', false)->assertDontSee('Terbuka MOOC');
        $this->get(route('landing', ['program' => 'webinar']))->assertOk()->assertSee('Sesi Webinar Uji')->assertDontSee('Terbuka MOOC');
        $this->get($registration($open))->assertRedirect(route('login'));

        $this->actingAs($learner)->post($register($open))->assertRedirect(route('participant.learning.room', $open));
        $this->getJson($reveal)->assertForbidden();
        $this->post($register($open))->assertRedirect(route('participant.learning.room', $open));
        $this->assertSame('approved', $open->participants()->sole()->registration_status);
        $this->post($register($password), ['password' => 'salah'])->assertSessionHasErrors('password');
        $this->assertSame(0, $password->participants()->count());
        $this->post($register($password), ['password' => 'Sandi kelas uji'])->assertRedirect(route('participant.learning.room', $password));
        $this->post($register($approval))->assertRedirect($registration($approval));
        $pending = $approval->participants()->sole();
        $this->assertSame('pending', $pending->registration_status);
        $this->get($registration($approval))->assertOk()->assertSee('Menunggu Persetujuan');
        $this->get(route('participant.learning.room', $approval))->assertForbidden();
        $this->post($register($private))->assertNotFound();
        $this->actingAs($admin)->get(route('trainings.participants', $approval))->assertOk()->assertSee($learner->name);
        $this->put(route('participants.approve', $pending))->assertSessionHas('success');
        $this->assertSame('approved', $pending->fresh()->registration_status);
        $this->post(route('participants.store', $private), ['user_id' => $learner->id])->assertSessionHas('success');
        $this->assertSame('approved', $private->participants()->sole()->registration_status);
        $this->actingAs($learner)->get($registration($approval))->assertRedirect(route('participant.learning.room', $approval));
        $this->get(route('participant.learning.room', $approval))->assertOk()->assertSee('Ruang Belajar Digital');
        $this->actingAs($admin);
        $password->forceFill(['registration_password_encrypted' => null])->save();
        $this->assertTrue(Hash::check('Sandi kelas uji', $password->fresh()->registration_password_hash));
        $this->getJson($reveal)->assertNotFound();
        $this->get(route('trainings.edit', $password))->assertOk()->assertSee('Tampilkan kata sandi')
            ->assertDontSee('data-url="'.route('trainings.registration-password', $password, false).'"', false);
        $this->put(route('trainings.update', $password), [
            'nama_pelatihan' => $password->nama_pelatihan, 'registration_mode' => 'public',
            'password' => 'Sandi pengganti uji',
        ] + $fields)->assertSessionHasNoErrors()->assertRedirect(route('trainings.program-details', $password));
        $this->getJson($reveal)->assertOk()->assertJsonPath('password', 'Sandi pengganti uji');
    }

    public function test_self_registration_is_only_available_during_inclusive_training_dates(): void
    {
        $base = ['bidang' => 'Bidang Uji', 'model' => 'standar', 'metode' => 'mooc', 'lokasi' => 'Daring',
            'angkatan' => 'I', 'jumlah_peserta' => 20, 'jp' => 8, 'tgl_mulai' => '2026-12-20', 'tgl_selesai' => '2026-12-21',
            'registration_mode' => 'public'];

        foreach (['sistapraja' => 'asn', 'my-talenta-jabar' => 'public'] as $space => $category) {
            $learner = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant', 'profile_category' => $category, 'nip_nik' => $category === 'asn' ? '3201000000000123' : '3201000000000124']);
            $training = Training::create(['nama_pelatihan' => 'Kelas Jadwal '.$space, 'program_space' => $space] + $base);
            $training->forceFill(['learning_published' => true])->save();
            $get = route('participant.program-registration', $training->proper_uid);
            $post = route('participant.program-registration.store', $training->proper_uid);
            $catalog = route('participant.'.$space, ['q' => $training->nama_pelatihan]);
            $overview = route('public.training.overview', $training);
            $section = new \App\Models\LearningActivity(['type' => 'section', 'title' => 'Materi Dasar', 'position' => 1]);
            $section->training_id = $training->id;
            $section->save();
            $activity = new \App\Models\LearningActivity(['type' => 'file', 'title' => 'Panduan Peserta', 'body' => 'Konten rahasia', 'parent_id' => $section->id, 'position' => 1]);
            $activity->training_id = $training->id;
            $activity->save();
            $this->travelTo(\Carbon\Carbon::parse('2026-12-19 23:59:59', 'Asia/Jakarta'));
            $this->actingAs($learner)->get($catalog)->assertOk()->assertSee('Mendatang')->assertSee('catalog-card-status-warning')->assertDontSee($get);
            $this->get($overview)->assertOk()->assertSee('Pendaftaran dibuka pada')->assertDontSee($get);
            $this->get($get)->assertOk()->assertSee('Pendaftaran dibuka pada')->assertDontSee('action="'.$post.'"', false);
            $this->post($post)->assertForbidden();
            $this->assertFalse($training->participants()->exists());
            $this->travelTo(\Carbon\Carbon::parse('2026-12-20 00:00:00', 'Asia/Jakarta'));
            $this->get($catalog)->assertOk()->assertDontSee($get)->assertSee('catalog-card-status-success');
            $this->get($overview)->assertOk()->assertSeeInOrder(['Daftar Pelatihan', 'Isi Pelatihan', 'Materi Dasar', 'Panduan Peserta'])->assertSee('<details class="overview-section">', false)->assertSee($get)->assertDontSee('Konten rahasia');
            $this->post($post)->assertRedirect(route('participant.learning.room', $training));
            $this->travelTo(\Carbon\Carbon::parse('2026-12-21 23:59:59', 'Asia/Jakarta'));
            $other = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant', 'profile_category' => $category, 'nip_nik' => $category === 'asn' ? '3201000000000125' : '3201000000000126']);
            $this->actingAs($other)->get($catalog)->assertOk()->assertDontSee($get);
            $this->get($overview)->assertOk()->assertSee($get);
            $this->post($post)->assertRedirect(route('participant.learning.room', $training));
            $this->travelTo(\Carbon\Carbon::parse('2026-12-22 00:00:00', 'Asia/Jakarta'));
            $late = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant', 'profile_category' => $category, 'nip_nik' => $category === 'asn' ? '3201000000000127' : '3201000000000128']);
            $this->actingAs($late)->get($catalog)->assertOk()->assertSee('Selesai')->assertSee('catalog-card-status-secondary')->assertDontSee($get);
            $this->get($overview)->assertOk()->assertSee('Pendaftaran pelatihan sudah ditutup.')->assertDontSee($get);
            $this->get($get)->assertOk()->assertSee('Pendaftaran pelatihan sudah ditutup.')->assertDontSee('action="'.$post.'"', false);
            $this->post($post)->assertForbidden();
            $this->assertSame(2, $training->participants()->count());
            $this->actingAs($learner)->get($get)->assertRedirect(route('participant.learning.room', $training));
        }
    }
}
