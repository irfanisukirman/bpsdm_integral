<?php

namespace Tests\Feature;

use App\Models\Question;
use App\Models\Training;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicMonitoringTest extends TestCase
{
    use RefreshDatabase;

    public function test_signed_link_shows_and_saves_the_daily_instrument_without_login(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin']);
        $training = Training::create([
            'nama_pelatihan' => 'Pelatihan Monitoring Uji', 'bidang' => 'Bidang Uji',
            'model' => 'standar', 'metode' => 'klasikal', 'lokasi' => 'Bandung', 'angkatan' => 'I',
            'jumlah_peserta' => 10, 'jp' => 3, 'tgl_mulai' => '2026-12-08', 'tgl_selesai' => '2026-12-10',
            'created_by' => $admin->id,
        ]);
        $question = Question::create([
            'type' => 'ya_tidak', 'category' => 'Monitoring Persiapan', 'metode' => 'semua', 'question_text' => 'Apakah sarana siap?',
        ]);
        $link = url()->signedRoute('monitoring.public.fill', ['id' => $training->id], absolute: false);
        $this->actingAs($admin)->get(route('monitoring.index'))->assertOk()->assertSee('Link Publik')->assertSee($link);
        auth()->logout();

        $unsigned = route('monitoring.public.fill', ['id' => $training->id]);
        $this->get($unsigned)->assertForbidden();
        $this->post($unsigned)->assertForbidden();
        $daily = $link.'&monitoring_date=2026-12-09';
        $this->get($daily)->assertOk()->assertSee($question->question_text)->assertSee('value="2026-12-09"', false)
            ->assertDontSee('Kembali ke Daftar Monitoring');
        $this->post($link, [
            'stage_id' => 'std', 'monitoring_date' => '2026-12-09', 'ans' => [$question->id => 'ya'],
            'final_conclusion' => 'Sarana siap.',
        ])->assertRedirect($daily);
        $this->assertDatabaseHas('monitoring_results', [
            'training_id' => $training->id, 'question_id' => $question->id, 'answer' => 'ya',
        ]);
        $this->get(route('monitoring.fill', $training))->assertRedirect(route('login'));
    }
}

