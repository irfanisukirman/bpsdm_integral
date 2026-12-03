<?php

namespace Tests\Feature;

use App\Models\Training;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrainingLmsLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_preparation_uses_the_training_schedule_for_zoom_links(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin']);
        $training = Training::create([
            'nama_pelatihan' => 'Pelatihan Uji LMS', 'bidang' => 'Bidang A',
            'model' => 'standar', 'metode' => 'klasikal', 'lokasi' => 'BPSDM',
            'angkatan' => 'I', 'jumlah_peserta' => 10, 'jp' => 10,
            'tgl_mulai' => '2026-11-01', 'tgl_selesai' => '2026-11-02', 'created_by' => $admin->id,
        ]);
        $manage = route('trainings.manage', $training);
        $this->actingAs($admin)->get($manage)->assertOk()
            ->assertSee('Tautan Zoom peserta mengikuti jadwal pelatihan.')
            ->assertSee(route('trainings.schedules', $training))
            ->assertDontSee('Akses LMS / Zoom')
            ->assertDontSee('name="link_lms"', false);
    }
}
