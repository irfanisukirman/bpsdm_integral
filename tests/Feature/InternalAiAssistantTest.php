<?php

namespace Tests\Feature;

use App\Models\Schedule;
use App\Models\Training;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InternalAiAssistantTest extends TestCase
{
    use RefreshDatabase;

    public function test_today_and_name_search_observe_access_and_keep_private_fields_out(): void
    {
        $admin = User::factory()->create(['role' => 'admin_bidang', 'bidang' => 'Bidang Uji']);
        $teacher = User::factory()->create([
            'role' => 'pengajar', 'bidang' => $admin->bidang, 'name' => 'Damar Pratama',
            'nip_nik' => '199712122024211007', 'email' => 'damar-private@example.com',
        ]);
        $date = today('Asia/Jakarta');
        foreach ([$admin->bidang => 'Mitigasi Bencana', 'Bidang Lain' => 'Rapat Tertutup'] as $bidang => $title) {
            $training = Training::create([
                'nama_pelatihan' => $title, 'bidang' => $bidang, 'model' => 'standar',
                'metode' => 'klasikal', 'lokasi' => 'BPSDM', 'angkatan' => 'I', 'jumlah_peserta' => 10, 'jp' => 3,
                'tgl_mulai' => $date, 'tgl_selesai' => $date, 'created_by' => $admin->id,
            ]);
            Schedule::create([
                'training_id' => $training->id, 'date' => $date, 'start_time' => '08:00', 'end_time' => '09:00',
                'activity' => 'Simulasi lapangan', 'schedule_type' => 'learning', 'pengajar_id' => $teacher->id, 'pic' => 'Panitia',
            ]);
        }

        $url = fn ($question) => route('ai-assistant.index', ['q' => $question]);
        $this->actingAs($admin)->get($url('Siapa narasumber yang mengajar hari ini?'))->assertOk()
            ->assertSee('Damar Pratama')->assertSee('Mitigasi Bencana')->assertDontSee('Rapat Tertutup')
            ->assertDontSee($teacher->nip_nik)->assertDontSee($teacher->email);
        $this->get($url('Jadwal hari ini'))->assertOk()->assertSee('Simulasi lapangan')->assertDontSee('Rapat Tertutup');
        $name = $this->get($url('Cari nama user Damar'))->assertOk()->viewData('result');
        $this->assertSame('Damar Pratama', $name['items'][0]['title']);
        $this->assertNull($name['items'][0]['url']);
        $this->assertSame('', $name['items'][0]['subtitle']);
        $this->get($url('fiturXYZtidakada'))->assertOk()->assertSee('Data tidak tersedia')->assertDontSee('Mitigasi Bencana');
        $this->get($url('narasumber besok'))->assertOk()->assertSee('Data tidak tersedia');
        $this->get($url('berapa peserta Mitigasi Bencana'))->assertOk()->assertSee('0 peserta disetujui');
        $this->get($url('kehadiran hari ini'))->assertOk()->assertSee('Simulasi lapangan')->assertSee('0 kehadiran tercatat');
        $this->get($url('evaluasi level 1 Mitigasi Bencana'))->assertOk()->assertSee('Data tidak tersedia');
        $this->get($url('evaluasi level 4 Mitigasi Bencana'))->assertOk()->assertSee('Data tidak tersedia');
        $this->get($url('da'))->assertOk()->assertSee('Damar Pratama');
    }
}
