<?php

namespace Tests\Feature;

use App\Models\LearningOrganizer;
use App\Models\Training;
use Illuminate\Support\Facades\DB;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LearningOrganizerTest extends TestCase
{
    use RefreshDatabase;

    public function test_organizer_directory_uses_the_asn_workplace_and_refreshes_with_profile_changes(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin']);
        $manager = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant']);
        $office = \App\Models\Institution::create(['name' => 'Dinas Uji']);
        $city = \App\Models\InstitutionMunicipality::create(['name' => 'Kabupaten Uji', 'is_active' => true]);
        $organizer = LearningOrganizer::create(['name' => 'Mitra Uji', 'type' => 'external', 'platform' => 'sistapraja']);
        $provinceUser = User::factory()->withCompleteParticipantProfile()->create([
            'role' => 'participant', 'profile_category' => 'asn', 'name' => 'Pegawai Provinsi Uji',
            'institution_scope' => 'province', 'institution_id' => $office->id, 'kota' => $city->name,
        ]);
        $cityUser = User::factory()->withCompleteParticipantProfile()->create([
            'role' => 'participant', 'profile_category' => 'asn', 'name' => 'Pegawai Kabupaten Uji',
            'institution_scope' => 'municipality', 'institution_municipality_id' => $city->id,
        ]);
        $public = User::factory()->withCompleteParticipantProfile()->create([
            'role' => 'participant', 'profile_category' => 'public', 'name' => 'Masyarakat Uji',
            'institution_scope' => 'province', 'institution_id' => $office->id,
        ]);
        $directory = route('organizer.participants');
        $update = route('learning-organizers.update', $organizer);
        $settings = ['name' => $organizer->name, 'type' => 'external'];
        $this->actingAs($public)->get($directory)->assertForbidden();
        $this->actingAs($admin)->post(route('learning-organizers.accounts.store', $organizer), ['user_id' => $manager->id])
            ->assertSessionHasNoErrors();
        $this->put($update, $settings + ['participant_scope' => 'province', 'institution_id' => $office->id])
            ->assertSessionHasNoErrors();

        $this->actingAs($manager->fresh())->post(route('roles.switch'), ['role' => 'penyelenggara_pelatihan']);
        $this->get($directory)->assertOk()->assertSee($provinceUser->name)
            ->assertDontSee($cityUser->name)->assertDontSee($public->name)->assertSee('1 peserta');
        $class = Training::create([
            'nama_pelatihan' => 'Kelas Rekap', 'program_space' => 'sistapraja', 'learning_organizer_id' => $organizer->id,
            'bidang' => $organizer->name, 'model' => 'standar', 'metode' => 'mooc', 'lokasi' => 'Daring',
            'angkatan' => 'I', 'jumlah_peserta' => 10, 'jp' => 2, 'tgl_mulai' => '2026-12-07', 'tgl_selesai' => '2026-12-07',
        ]);
        $entry = $class->participants()->create([
            'user_id' => $provinceUser->id, 'name' => $provinceUser->name, 'nip_nik' => '3200000000000001', 'registration_status' => 'approved',
        ]);
        $class->participants()->create([
            'user_id' => $cityUser->id, 'name' => $cityUser->name, 'nip_nik' => '3200000000000002', 'registration_status' => 'pending',
        ]);
        $activity = new \App\Models\LearningActivity(['type' => 'link', 'title' => 'Materi', 'link_url' => 'https://example.com/materi']);
        $activity->training()->associate($class);
        $activity->save();
        $activity->progress()->create(['participant_id' => $entry->id, 'manual_checked' => true]);
        \App\Models\TrainingMessage::create(['training_id' => $class->id, 'user_id' => $provinceUser->id, 'message' => 'Diskusi peserta']);
        $recapUrl = route('organizer.participants', ['tab' => 'rekap-peserta']);
        $overrideScope = ['group' => 'kabupaten-kota', 'group_id' => $city->id];
        $this->get(route('organizer.participants', ['tab' => 'rekap-peserta'] + $overrideScope))
            ->assertOk()->assertSee($provinceUser->name)->assertSee('<li>Kelas Rekap</li>', false)
            ->assertDontSee($cityUser->name)->assertDontSee($public->name);
        $recapExportUrl = route('organizer.participants.recap.export', $overrideScope);
        $recapExport = $this->from($recapUrl)->post($recapExportUrl)->assertDownload('rekap-peserta-instansi-batch-1.xlsx');
        $recapRows = \PhpOffice\PhpSpreadsheet\IOFactory::load($recapExport->baseResponse->getFile()->getPathname())
            ->getActiveSheet()->toArray();
        $this->assertCount(2, $recapRows);
        $this->assertSame($provinceUser->name, $recapRows[1][0]);
        $this->assertSame('Kelas Rekap', $recapRows[1][5]);
        $this->from($recapUrl)->post($recapExportUrl)->assertRedirect($recapUrl)->assertSessionHas('recap_export_status');

        $this->get(route('organizer.dashboard'))->assertOk()->assertViewHas('stats', [
            'trainings' => 1, 'registered' => 2, 'attended' => 1,
        ]);
        $export = $this->get(route('organizer.summary'))->assertDownload('ringkasan-kolaborasi.xlsx');
        $rows = \PhpOffice\PhpSpreadsheet\IOFactory::load($export->baseResponse->getFile()->getPathname())
            ->getActiveSheet()->toArray();
        $this->assertCount(2, $rows);
        $this->assertSame($provinceUser->name, $rows[1][0]);
        $this->assertEquals([1, 1], array_slice($rows[1], 4));
        $this->get(route('sistapraja.index'))->assertOk()->assertViewHas('organizerParticipantCount', 1);
        $this->get($directory.'?q=Kabupaten')->assertOk()->assertDontSee($cityUser->name);

        $this->actingAs($admin)->put($update, $settings + [
            'participant_scope' => 'municipality', 'institution_municipality_id' => $city->id,
        ])->assertSessionHasNoErrors();
        $this->assertNull($organizer->fresh()->institution_id);
        $this->actingAs($manager->fresh())->post(route('roles.switch'), ['role' => 'penyelenggara_pelatihan']);
        $this->get($directory)->assertOk()->assertSee($cityUser->name)->assertDontSee($provinceUser->name);
        $this->get($recapUrl)->assertOk()->assertSee('Kabupaten/Kota Tempat Kerja')
            ->assertSee($cityUser->name)->assertDontSee($provinceUser->name);
        $cityUser->roleAssignments()->create(['role' => 'pengajar']);
        $this->get($directory)->assertSee('data-bs-target="#editParticipant'.$cityUser->id.'"', false)
            ->assertSee('Simpan Perubahan')->assertDontSee('id="editParticipant'.$provinceUser->id.'"', false);
        $this->from($directory)->put(route('organizer.participants.update', $cityUser), [
            'name' => '', 'profile_category' => 'public',
        ])->assertRedirect($directory)->assertSessionHasErrors('name', null, 'participantEdit');
        $this->put(route('organizer.participants.update', $cityUser), [
            'name' => 'Pegawai Kabupaten Diperbarui', 'whatsapp' => '628123456789', 'profile_category' => 'public',
            'role' => 'superadmin', 'learning_organizer_id' => $organizer->id,
        ])->assertSessionHasNoErrors()->assertRedirect($directory);
        $this->assertSame('Pegawai Kabupaten Diperbarui', $cityUser->fresh()->name);
        $this->assertSame('participant', $cityUser->fresh()->role);
        $this->assertNull($cityUser->fresh()->learning_organizer_id);
        $this->put(route('organizer.participants.update', $cityUser), ['name' => 'Uji', 'profile_category' => 'asn'])->assertNotFound();
        $cityUser->update(['institution_municipality_id' => null]);
        $this->get($directory)->assertOk()->assertDontSee($cityUser->name)->assertSee('0 peserta');
    }

    public function test_regular_login_and_logout_respect_the_origin_portal(): void
    {
        $organizer = LearningOrganizer::create([
            'name' => 'Mitra Login', 'type' => 'external', 'platform' => 'sistapraja',
            'portal_slug' => 'mitra-login', 'portal_active' => true,
        ]);
        $user = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant', 'nip_nik' => '3273000000000544']);
        $portal = route('organizer.portal', $organizer->portal_slug);
        $login = route('login', ['portal' => $organizer->portal_slug]);

        $this->get($portal)->assertOk()->assertSee($login)->assertSee('integral-public-footer');
        $this->get($login)->assertOk()->assertSee('Masuk ke Mitra Login')->assertSee($portal);
        $credentials = ['username' => $user->nip_nik, 'password' => 'password'];
        $this->post($login, $credentials)->assertRedirect();
        $this->assertAuthenticatedAs($user);
        $this->post(route('logout'))->assertRedirect($portal);
        $this->assertGuest();

        $this->get(route('login'))->assertOk()->assertSee('Masuk ke Integral')->assertDontSee('Masuk ke Mitra Login');
        $this->post(route('login'), $credentials)->assertRedirect();
        $this->post(route('logout'))->assertRedirect(route('landing'));
        $this->assertGuest();
    }

    public function test_google_login_remembers_the_organizer_through_its_callback(): void
    {
        $organizer = LearningOrganizer::create([
            'name' => 'Mitra OAuth', 'type' => 'external', 'platform' => 'sistapraja',
            'portal_slug' => 'mitra-oauth', 'portal_active' => true,
        ]);
        $user = User::factory()->withCompleteParticipantProfile()->create([
            'role' => 'participant', 'google_id' => 'google-portal-user', 'nip_nik' => '3273000000000545',
            'gender' => 'Laki-Laki',
        ]);
        $driver = \Mockery::mock();
        $driver->shouldReceive('redirect')->once()->andReturn(redirect('https://accounts.google.test'));
        $driver->shouldReceive('user')->once()->andReturn((object) ['id' => $user->google_id, 'email' => $user->username]);
        \Laravel\Socialite\Facades\Socialite::shouldReceive('driver')->with('google')->twice()->andReturn($driver);

        $this->get(route('auth.google', ['portal' => $organizer->portal_slug]))->assertRedirect('https://accounts.google.test');
        $this->get(route('auth.google.callback'))->assertRedirect(url('/dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->post(route('logout'))->assertRedirect(route('organizer.portal', $organizer->portal_slug));
    }

    public function test_collaboration_portals_and_training_management_are_isolated(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-05 12:00', 'Asia/Jakarta'));
        Storage::fake('public');
        if (DB::getDriverName() === 'sqlite') {
            DB::connection()->getPdo()->sqliteCreateFunction('CONCAT', fn (...$parts) => implode('', $parts));
        }
        $superadmin = User::factory()->create(['role' => 'superadmin']);
        $firstAdmin = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant']);
        $secondAdmin = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant']);
        $asn = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant', 'profile_category' => 'asn', 'nip_nik' => '3273000000000142']);
        $public = User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant', 'profile_category' => 'public', 'nip_nik' => '3273000000000143']);
        $this->actingAs($superadmin);
        $organizers = [];
        foreach (['Instansi Satu', 'Instansi Dua'] as $name) {
            $this->post(route('learning-organizers.store'), [
                'name' => $name, 'type' => 'external', 'brand_color' => '#174527',
                'logo' => UploadedFile::fake()->image('logo.png'), 'show_collaboration_card' => '1',
            ])->assertSessionHasNoErrors();
            $organizers[] = LearningOrganizer::where('name', $name)->sole();
        }
        [$first, $second] = $organizers;
        $portal = route('organizer.portal', $first->portal_slug);
        $this->get($portal)->assertNotFound();
        $this->get('/')->assertOk()->assertDontSee($portal);
        $this->put(route('learning-organizers.update', $first), [
            'name' => $first->name, 'type' => 'external', 'portal_active' => '1', 'show_collaboration_card' => '0',
        ])->assertSessionHasNoErrors();
        $this->get($portal)->assertOk()->assertSee($first->name);
        $this->get('/')->assertOk()->assertDontSee($portal);
        $this->put(route('learning-organizers.update', $first), [
            'name' => $first->name, 'type' => 'external', 'portal_active' => '1', 'show_collaboration_card' => '1',
        ])->assertSessionHasNoErrors();
        $this->get('/')->assertOk()->assertSee($portal)->assertSee($first->logo_path)->assertDontSee($second->name);

        foreach ([[$first, $firstAdmin], [$second, $secondAdmin]] as [$organizer, $account]) {
            $this->post(route('learning-organizers.accounts.store', $organizer), ['user_id' => $account->id])->assertSessionHasNoErrors();
            $this->assertTrue($account->fresh()->hasAssignedRole('penyelenggara_pelatihan'));
        }
        $fields = [
            'bidang' => 'Bidang palsu', 'model' => 'standar', 'metode' => 'mooc', 'lokasi' => 'Daring',
            'angkatan' => 'I', 'jumlah_peserta' => 20, 'jp' => 8, 'tgl_mulai' => '2026-12-05',
            'tgl_selesai' => '2026-12-06', 'registration_mode' => 'public', 'program_space' => 'sistapraja',
        ];
        $this->actingAs($firstAdmin->fresh())->post(route('roles.switch'), ['role' => 'penyelenggara_pelatihan'])
            ->assertRedirect(route('organizer.dashboard'));
        $this->get(route('sistapraja.index'))->assertOk()->assertSee(route('my-talenta-jabar.index'));
        $this->post(route('trainings.store'), ['nama_pelatihan' => 'Kelas Satu', 'learning_organizer_id' => $second->id] + $fields)
            ->assertSessionHasNoErrors();
        $class = Training::where('nama_pelatihan', 'Kelas Satu')->sole();
        $this->assertSame($first->id, $class->learning_organizer_id);
        $this->assertSame($first->name, $class->bidang);
        $this->post(route('sistapraja.kelas.store', $class), ['type' => 'section', 'title' => 'Materi Mitra'])
            ->assertSessionHasNoErrors();
        $this->put(route('sistapraja.kelas.publish', $class), ['published' => '1'])->assertSessionHasNoErrors();
        $this->post(route('trainings.program-duplicate', $class), [
            'destination' => 'my-talenta-jabar', 'destination_organizer' => (string) $second->id,
        ])->assertForbidden();
        $this->post(route('trainings.program-duplicate', $class), [
            'destination' => 'my-talenta-jabar', 'destination_organizer' => 'integral',
        ])->assertForbidden();
        $this->post(route('trainings.program-duplicate', $class), ['destination' => 'my-talenta-jabar'])
            ->assertSessionHasNoErrors();
        $copy = Training::where('program_space', 'my-talenta-jabar')->sole();
        $this->assertSame($first->id, $copy->learning_organizer_id);
        $this->assertSame(0, $copy->participants()->count());
        $this->get(route('my-talenta-jabar.kelas.manage', $copy))->assertOk()->assertSee('Materi Mitra');
        $this->put(route('my-talenta-jabar.kelas.publish', $copy), ['published' => '1'])->assertSessionHasNoErrors();

        $this->actingAs($secondAdmin->fresh())->post(route('roles.switch'), ['role' => 'penyelenggara_pelatihan']);
        $this->post(route('trainings.store'), ['nama_pelatihan' => 'Kelas Dua'] + $fields)->assertSessionHasNoErrors();
        $this->get(route('sistapraja.index'))->assertOk()->assertSee('Kelas Dua')->assertDontSee('Kelas Satu');
        $this->get(route('sistapraja.kelas.manage', $class))->assertForbidden();
        $this->get(route('trainings.participants', $class))->assertForbidden();
        $this->post(route('trainings.program-duplicate', $class), ['destination' => 'my-talenta-jabar'])->assertForbidden();

        $scopeOffice = \App\Models\Institution::create(['name'=>'Lingkup Administrasi Mitra']);
        $first->update(['institution_id'=>$scopeOffice->id]);
        $this->assertFalse($first->participantDirectory()->whereKey($asn->id)->exists());

        $this->actingAs($public)->get(route('participant.program-registration', $class->proper_uid))
            ->assertRedirect(route('organizer.portal', ['slug' => $first->portal_slug, 'platform' => 'sistapraja']));
        $this->actingAs($asn)->get(route('participant.sistapraja'))->assertOk()
            ->assertSee('Kelas Satu')->assertSee('Pelatihan Kolaborasi')->assertSee($first->name)->assertDontSee('Kelas Dua');
        $this->get(route('participant.sistapraja', ['q' => 'Kelas Satu', 'program' => 'mooc']))->assertOk()
            ->assertSee('Kelas Satu')->assertSee('value="Kelas Satu"', false)->assertDontSee('Kelas Dua');
        $this->get(route('participant.sistapraja', ['q' => 'Kelas Satu', 'program' => 'webinar']))->assertOk()
            ->assertSee('Pelatihan tidak ditemukan.')->assertDontSee('>Kelas Satu</h3>', false);
        $this->actingAs($public)->get(route('participant.my-talenta-jabar'))->assertOk()
            ->assertSee('Kelas Satu (Salinan)')->assertSee('Pelatihan Kolaborasi');
        $this->get(route('participant.my-talenta-jabar', ['q' => $first->name]))->assertOk()->assertSee('Kelas Satu (Salinan)');
        $this->get(route('participant.my-talenta-jabar', ['q' => 'TidakAdaPelatihan']))->assertOk()->assertSee('Pelatihan tidak ditemukan.');
        $collaboration = $this->get(route('participant.my-talenta-jabar.collaboration'))
            ->assertOk()->assertSee($first->logo_path)->assertDontSee($second->name)->assertDontSee('Lingkup Peserta');
        $stats = $collaboration->viewData('statistics')->get($first->id);
        $this->assertSame(1,(int) $stats->catalog_count);
        $this->get(route('participant.my-talenta-jabar.collaboration.trainings', $first->portal_slug))
            ->assertOk()->assertSee('Kelas Satu (Salinan)')->assertDontSee('>Kelas Satu</h3>', false);
        $this->get(route('participant.my-talenta-jabar.collaboration.trainings', ['organizerSlug' => $first->portal_slug, 'q' => 'TidakAdaPelatihan']))
            ->assertOk()->assertSee('Pelatihan tidak ditemukan.');
        $this->get(route('participant.sistapraja.collaboration'))->assertNotFound();
        $collaboration = $this->actingAs($asn)->get(route('participant.sistapraja.collaboration'))
            ->assertOk()->assertSee($first->name)->assertDontSee($second->name);
        $this->assertSame(1,(int) $collaboration->viewData('statistics')->get($first->id)->catalog_count);
        $this->get(route('participant.sistapraja.collaboration',['q'=>'TidakAdaMitra']))->assertOk()->assertSee('Penyelenggara tidak ditemukan');
        $this->get(route('participant.sistapraja.collaboration.trainings', $first->portal_slug))
            ->assertOk()->assertSee('Kelas Satu')->assertDontSee('Kelas Satu (Salinan)');
        $this->actingAs($asn)->post(route('participant.program-registration.store', $class->proper_uid))
            ->assertRedirect(route('participant.learning.room', $class));
        $this->get($portal)->assertOk()->assertSee('Kelas Satu')->assertDontSee('Kelas Dua');
        $this->get($portal.'?platform=my-talenta-jabar')->assertOk()->assertSee('Kelas Satu (Salinan)');

        $this->actingAs($superadmin)->get(route('sistapraja.index'))->assertOk()->assertSee('Kelas Satu')->assertSee('Kelas Dua');
        $this->get(route('sistapraja.index', ['organizer' => $first->id]))->assertOk()->assertSee('Kelas Satu')->assertDontSee('Kelas Dua');
        $this->delete(route('learning-organizers.destroy', $first))->assertSessionHasErrors('organizer');
        $this->delete(route('learning-organizers.accounts.destroy', [$first, $firstAdmin]))->assertSessionHasNoErrors();
        $this->assertFalse($firstAdmin->fresh()->hasAssignedRole('penyelenggara_pelatihan'));
        $this->get('/')->assertOk()->assertSee($portal)->assertSee('Kelas Satu')->assertSee($first->logo_path)->assertSee('Pelatihan Kolaborasi');
        $this->put(route('learning-organizers.update', $first), [
            'name' => $first->name, 'type' => 'external', 'portal_active' => '0', 'show_collaboration_card' => '1',
        ])->assertSessionHasNoErrors();
        $this->get($portal)->assertNotFound();
        $this->get('/')->assertOk()->assertDontSee($portal);
        $this->actingAs($asn)->get(route('participant.learning.room', $class))->assertForbidden();
    }

    public function test_admin_can_manage_organizers_and_their_logos(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin_bidang', 'bidang' => 'Bidang Uji']);
        $list = route('learning-organizers.index');
        $store = route('learning-organizers.store');

        $this->actingAs(User::factory()->withCompleteParticipantProfile()->create(['role' => 'participant']))->get($list)->assertForbidden();
        $this->actingAs($admin)->get($list)->assertOk()->assertSeeInOrder([
            'Pembelajaran Mandiri dan Micro Teaching', 'Kelola Penyelenggara', 'Sistapraja',
        ]);
        $data = [
            'name' => 'Lembaga Uji', 'type' => 'internal', 'platform' => 'sistapraja',
            'description' => 'Penyelenggara kelas mandiri.',
        ];
        $this->post($store, array_replace($data, ['platform' => 'lainnya']))->assertSessionHasErrors('platform');
        $this->post($store, $data + ['logo' => UploadedFile::fake()->image('logo.png')])
            ->assertSessionHasNoErrors()->assertRedirect($list);
        $organizer = LearningOrganizer::sole();
        $oldLogo = $organizer->logo_path;
        Storage::disk('public')->assertExists($oldLogo);
        $this->get($list)->assertOk()->assertSee($organizer->name)->assertSee($organizer->description);
        $this->get(route('learning-organizers.edit', $organizer))->assertOk()->assertSee('Edit Penyelenggara');

        $update = route('learning-organizers.update', $organizer);
        $newData = array_replace($data, ['type' => 'external', 'platform' => 'my-talenta-jabar']);
        $this->put($update, $newData)->assertSessionHasNoErrors()->assertRedirect($list);
        $this->assertSame($oldLogo, $organizer->fresh()->logo_path);
        $this->put($update, $newData + ['logo' => UploadedFile::fake()->image('baru.png')])
            ->assertSessionHasNoErrors()->assertRedirect($list);
        $organizer->refresh();
        $this->assertSame('my-talenta-jabar', $organizer->platform);
        $this->assertSame('external', $organizer->type);
        Storage::disk('public')->assertMissing($oldLogo);
        Storage::disk('public')->assertExists($organizer->logo_path);

        $delete = route('learning-organizers.destroy', $organizer);
        $this->delete($delete)->assertRedirect($list);
        $this->assertModelMissing($organizer);
        Storage::disk('public')->assertMissing($organizer->logo_path);
    }
}
