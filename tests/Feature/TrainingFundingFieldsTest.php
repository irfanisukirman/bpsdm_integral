<?php

namespace Tests\Feature;

use App\Models\Training;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrainingFundingFieldsTest extends TestCase
{
    use RefreshDatabase;

    public function test_cooperation_and_funding_are_validated_and_saved_on_create_and_edit(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin']);
        $this->actingAs($admin)->get(route('trainings.create'))->assertOk()
            ->assertSee('Kerjasama/Pengiriman')->assertSee('APBD Kab/Kota');

        $data = [
            'nama_pelatihan' => 'Uji Anggaran', 'bidang' => 'Bidang A', 'program_evaluasi' => 'Teknis',
            'model' => 'standar', 'metode' => 'klasikal', 'lokasi' => 'BPSDM', 'angkatan' => 'I',
            'jumlah_peserta' => 10, 'jp' => 10, 'tgl_mulai' => '2026-11-20', 'tgl_selesai' => '2026-11-22',
            'kerjasama' => 'Kerjasama/Fasilitasi', 'sumber_anggaran' => 'APBN',
        ];
        $this->post(route('trainings.store'), array_replace($data, ['kerjasama' => 'Opsional lain']))
            ->assertSessionHasErrors('kerjasama');
        $this->post(route('trainings.store'), $data)->assertSessionHasNoErrors()->assertRedirect(route('trainings.index'));

        $training = Training::where('nama_pelatihan', $data['nama_pelatihan'])->firstOrFail();
        $this->assertSame('Kerjasama/Fasilitasi', $training->kerjasama);
        $this->get(route('trainings.edit', $training))->assertOk()->assertSee('value="APBN" selected', false);
        $this->put(route('trainings.update', $training), array_replace($data, ['kerjasama' => '', 'sumber_anggaran' => 'APBD']))
            ->assertSessionHasNoErrors();
        $this->assertNull($training->fresh()->kerjasama);
        $this->assertSame('APBD', $training->fresh()->sumber_anggaran);
    }

    public function test_training_thumbnail_is_optional_and_can_be_replaced(): void
    {
        $disk = \Illuminate\Support\Facades\Storage::fake('public');
        $admin = User::factory()->create(['role' => 'superadmin']);
        $data = [
            'nama_pelatihan' => 'Pelatihan Thumbnail', 'bidang' => 'Bidang A', 'program_evaluasi' => 'Teknis',
            'model' => 'standar', 'metode' => 'klasikal', 'lokasi' => 'BPSDM', 'angkatan' => 'I',
            'jumlah_peserta' => 10, 'jp' => 10, 'tgl_mulai' => '2026-11-20', 'tgl_selesai' => '2026-11-22',
        ];

        $this->actingAs($admin)->get(route('trainings.create'))->assertOk()->assertSee('Thumbnail Pelatihan');
        $this->post(route('trainings.store'), $data)->assertRedirect(route('trainings.index'));
        $this->get(route('trainings.index'))->assertOk()->assertSee('man-with-laptop-light.png');

        $image = \Illuminate\Http\UploadedFile::fake()->image('pelatihan.png');
        $this->post(route('trainings.store'), array_replace($data, ['nama_pelatihan' => 'Pelatihan Bergambar', 'thumbnail' => $image]))
            ->assertRedirect(route('trainings.index'))->assertSessionHasNoErrors();
        $training = Training::where('nama_pelatihan', 'Pelatihan Bergambar')->sole();
        $upload = $training->thumbnail_path;
        $disk->assertExists($upload);
        $this->get(route('trainings.index'))->assertOk()->assertSee($disk->url($upload));

        $update = route('trainings.update', $training);
        $data['nama_pelatihan'] = $training->nama_pelatihan;
        $this->put($update, $data)->assertRedirect(route('trainings.index'));
        $this->assertSame($upload, $training->fresh()->thumbnail_path);
        $this->put($update, $data + ['thumbnail' => \Illuminate\Http\UploadedFile::fake()->image('baru.jpg')])
            ->assertRedirect(route('trainings.index'))->assertSessionHasNoErrors();
        $disk->assertExists($training->fresh()->thumbnail_path);
        $disk->assertMissing($upload);
    }

}
