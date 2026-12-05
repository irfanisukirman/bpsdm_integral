<?php

namespace Tests\Feature;

use App\Models\EvaluationResultL34;
use App\Models\Question;
use App\Models\Training;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A basic test example.
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::connection()->getPdo()->sqliteCreateFunction('CONCAT', fn (...$parts) => in_array(null, $parts, true) ? null : implode('', $parts));
        }
        $response = $this->get('/');

        $response->assertOk()->assertSee('Daftar Pelatihan')->assertSee('Rerata Hasil Belajar L2')
            ->assertSee('Skor Perubahan Perilaku L3')->assertDontSee('Agenda Publik Mendatang')->assertDontSee('Aset Aktif');
        $response->assertDontSee('Buat Aduan')->assertSee('Buka bantuan Integral')->assertSee('Ajukan Pengaduan');

        $this->travelTo(now('Asia/Jakarta')->setDate(2026, 12, 4)->setTime(12, 0));
        $admin = User::factory()->create(['role' => 'superadmin']);
        $base = [
            'bidang' => 'Bidang Uji', 'program_evaluasi' => 'Teknis', 'model' => 'standar', 'metode' => 'klasikal',
            'lokasi' => 'BPSDM', 'angkatan' => 'I', 'jumlah_peserta' => 10, 'jp' => 10, 'created_by' => $admin->id,
        ];
        $training = Training::create($base + [
            'nama_pelatihan' => 'Pelatihan Uji Berjalan', 'kerjasama' => 'Kerjasama/Fasilitasi', 'tgl_mulai' => '2026-12-04', 'tgl_selesai' => '2026-12-06',
        ]);
        $training->forceFill(['thumbnail_path' => 'trainings/thumbnails/uji.png'])->save();
        Training::create($base + ['nama_pelatihan' => 'Pelatihan Uji Mendatang', 'tgl_mulai' => '2026-12-08', 'tgl_selesai' => '2026-12-10']);
        Training::create($base + ['nama_pelatihan' => 'Pelatihan Uji Selesai', 'tgl_mulai' => '2026-12-01', 'tgl_selesai' => '2026-12-02']);
        $participant = $training->participants()->create(['name' => 'Identitas Peserta Uji', 'nip_nik' => '123456789012345678', 'registration_status' => 'approved']);
        $participant->evaluationL2()->create(['pretest' => 60, 'postest' => 84.5]);
        $question = Question::create([
            'bidang' => 'Semua Bidang', 'program_evaluasi' => 'Teknis', 'category' => 'l34_mandiri',
            'sub_category' => 'Perubahan Perilaku', 'type' => 'slider', 'metode' => 'semua', 'question_text' => 'Perilaku Uji',
        ]);
        EvaluationResultL34::create([
            'training_id' => $training->id, 'participant_id' => $participant->id, 'question_id' => $question->id,
            'evaluator_role' => 'mandiri', 'evaluator_name' => $participant->name, 'score' => 90,
        ]);

        $this->get('/')->assertOk()->assertSeeInOrder(['Pelatihan Uji Berjalan', 'Pelatihan Uji Mendatang', 'Pelatihan Uji Selesai'])
            ->assertSee('trainings/thumbnails/uji.png')->assertSee('man-with-laptop-light.png')
            ->assertSee('1 peserta')->assertSee('Kerjasama/Fasilitasi')->assertDontSee('Identitas Peserta Uji')
            ->assertViewHas('stats', fn ($stats) => $stats['level2_score'] === 84.5 && $stats['level3_score'] === 90.0);

        $schedule = ['start_time' => '08:00', 'end_time' => '10:00', 'pic' => 'Pengajar Uji'];
        $training->schedules()->create($schedule + ['date' => '2026-12-02', 'activity' => 'Sesi Terakhir Uji']);
        $training->schedules()->create($schedule + ['date' => '2026-11-20', 'activity' => 'Sesi Lama Uji']);
        $this->get('/')->assertOk()->assertSee('Belum ada agenda atau jadwal pelatihan mendatang.')->assertDontSee('Sesi Terakhir Uji')->assertDontSee('Sesi Lama Uji');
        $training->schedules()->create($schedule + ['date' => '2026-12-05', 'activity' => 'Sesi Mendatang Uji']);
        $this->get('/')->assertOk()->assertSee('Sesi Mendatang Uji')->assertDontSee('Sesi Terakhir Uji');

    }
}
