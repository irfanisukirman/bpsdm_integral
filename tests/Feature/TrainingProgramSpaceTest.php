<?php

namespace Tests\Feature;

use App\Models\Training;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrainingProgramSpaceTest extends TestCase
{
    use RefreshDatabase;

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
                ->assertSeeInOrder(['Kelola Alumni', 'Pembelajaran Mandiri dan Micro Teaching', 'Sistapraja', 'MyTalentaJabar']);
            $room = route($space.'.kelas.manage', $training);
            $this->get(route('trainings.manage', $training))->assertRedirect($detail);
            $this->get(route('learning.manage', $training))->assertNotFound();
            $otherSpace = $space === 'sistapraja' ? 'my-talenta-jabar' : 'sistapraja';
            $this->get(route($otherSpace.'.kelas.manage', $training))->assertNotFound();
            $this->get($room)->assertOk()->assertSee($name)->assertSee('Kembali ke Detail Program')->assertSee($detail)
                ->assertSee('Tambah Bagian atau Aktivitas')->assertSee('Kelola Peserta')->assertDontSee('Ekspor Progres Peserta');
            $this->get($detail)->assertOk()
                ->assertSee('Pendaftaran Peserta')->assertSee('Edit Pelatihan')->assertSee($room)
                ->assertSee('Ekspor Progres Peserta')->assertSee(route($space.'.kelas.progress.export', [$training, 'perangkat-daerah']))
                ->assertDontSee('Tautan pendaftaran');
            $store = route($space.'.kelas.store', $training);
            $this->post(route('learning.store', $training), ['type' => 'section', 'title' => 'Materi lain'])->assertNotFound();
            $this->post($store, ['type' => 'section', 'title' => 'Materi Awal'])->assertSessionHasNoErrors()->assertRedirect($room);
            $section = \App\Models\LearningActivity::where('training_id', $training->id)->sole();
            $this->post($store, ['type' => 'label', 'title' => 'Panduan Kelas', 'parent_id' => $section->id])->assertSessionHasNoErrors();
            $this->put(route($space.'.kelas.publish', $training), ['published' => 1])->assertSessionHasNoErrors();
            $this->get($room)->assertOk()->assertSee('Panduan Kelas')->assertSee('Sembunyikan Kelas');
        }
        $this->get(route('sistapraja.index'))->assertDontSee('Uji pelatihan my-talenta-jabar');
        $this->get(route('my-talenta-jabar.index'))->assertDontSee('Uji pelatihan sistapraja');
        $this->get(route('trainings.index'))->assertDontSee('Uji pelatihan sistapraja')->assertDontSee('Uji pelatihan my-talenta-jabar');
        $this->actingAs(User::factory()->create(['role' => 'participant']))->get(route('sistapraja.index'))->assertForbidden();
    }
}
