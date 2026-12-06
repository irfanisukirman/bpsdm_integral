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

    public function test_public_program_catalog_and_all_registration_modes_share_participant_records(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::connection()->getPdo()->sqliteCreateFunction('CONCAT', fn (...$parts) => implode('', $parts));
        }
        $admin = User::factory()->create(['role' => 'admin_bidang', 'bidang' => 'Bidang Uji']);
        $learner = User::factory()->create(['role' => 'participant', 'nip_nik' => '3201000000000123']);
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
        $this->get('/')->assertOk()->assertSee('Terbuka MOOC')->assertSee('Undangan Micro')->assertSee($registration($approval))
            ->assertSeeInOrder(['class="public-training-cover"', 'class="public-training-register"', $registration($approval)], false)
            ->assertDontSee($registration($private))->assertDontSee('Sandi kelas uji');
        $this->get(route('landing', ['program' => 'mooc']))->assertOk()->assertSee('Terbuka MOOC')->assertSee('MOOC Mandiri Lintas Program')->assertSee('>Umum</span>', false)
            ->assertDontSee('Undangan Micro')->assertDontSee('Sesi Webinar Uji');
        $this->get(route('landing', ['program' => 'micro teaching']))->assertOk()->assertSee('Undangan Micro')->assertSee('>Khusus</span>', false)->assertDontSee('Terbuka MOOC');
        $this->get(route('landing', ['program' => 'webinar']))->assertOk()->assertSee('Sesi Webinar Uji')->assertDontSee('Terbuka MOOC');
        $this->get($registration($open))->assertRedirect(route('login'));

        $this->actingAs($learner)->post($register($open))->assertRedirect($registration($open));
        $this->getJson($reveal)->assertForbidden();
        $this->post($register($open))->assertRedirect($registration($open));
        $this->assertSame('approved', $open->participants()->sole()->registration_status);
        $this->post($register($password), ['password' => 'salah'])->assertSessionHasErrors('password');
        $this->assertSame(0, $password->participants()->count());
        $this->post($register($password), ['password' => 'Sandi kelas uji'])->assertRedirect($registration($password));
        $this->post($register($approval))->assertRedirect($registration($approval));
        $pending = $approval->participants()->sole();
        $this->assertSame('pending', $pending->registration_status);
        $this->post($register($private))->assertNotFound();
        $this->actingAs($admin)->get(route('trainings.participants', $approval))->assertOk()->assertSee($learner->name);
        $this->put(route('participants.approve', $pending))->assertSessionHas('success');
        $this->assertSame('approved', $pending->fresh()->registration_status);
        $this->post(route('participants.store', $private), ['user_id' => $learner->id])->assertSessionHas('success');
        $this->assertSame('approved', $private->participants()->sole()->registration_status);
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
}
