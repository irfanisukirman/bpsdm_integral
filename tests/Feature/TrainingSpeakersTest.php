<?php

namespace Tests\Feature;

use App\Models\Training;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;
use ZipArchive;

class TrainingSpeakersTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_download_biodata_and_the_assigned_speakers_files(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'superadmin']);
        $teacher = User::factory()->create([
            'name' => 'Narasumber Uji', 'role' => 'pengajar', 'user_type' => 'narasumber', 'user_type_status' => 'approved',
        ]);
        $outsider = User::factory()->create(['role' => 'admin_bidang', 'bidang' => 'Bidang Lain']);
        $training = Training::create([
            'nama_pelatihan' => 'Pelatihan Uji', 'bidang' => 'Bidang Uji', 'model' => 'standar',
            'metode' => 'klasikal', 'lokasi' => 'BPSDM', 'angkatan' => 'I', 'jumlah_peserta' => 10,
            'jp' => 5, 'tgl_mulai' => '2026-12-02', 'tgl_selesai' => '2026-12-02', 'created_by' => $admin->id,
        ]);
        $session = $training->schedules()->create([
            'pengajar_id' => $teacher->id, 'pic' => $teacher->name, 'activity' => 'Materi Uji', 'date' => '2026-12-02',
            'start_time' => '09:00', 'end_time' => '10:00',
        ]);
        Storage::disk('public')->put('pengajar/kelengkapan/cv.pdf', 'cv');
        Storage::disk('public')->put('pengajar/sesi/materi.pptx', 'materi');
        $teacher->pengajar()->create(['cv_path' => 'pengajar/kelengkapan/cv.pdf']);
        $session->pengajarDocuments()->create(['user_id' => $teacher->id, 'bahan_ajar_path' => 'pengajar/sesi/materi.pptx']);

        $this->actingAs($teacher)->get(route('pengajar.biodata'))->assertOk()->assertSee('Pengalaman Mengajar');
        $this->put(route('pengajar.biodata.save'), [
            'pengalaman_mengajar' => 'Fasilitator nasional',
            'riwayat_sertifikasi' => 'Sertifikat fasilitator',
            'npwp' => '001234567890000',
            'nomor_rekening' => '0012345678',
            'nama_bank' => 'Bank Uji',
            'nama_rekening' => 'Pemilik Rekening Uji',
            'file_sertifikat' => UploadedFile::fake()->create('tot.pdf', 10, 'application/pdf'),
        ])->assertRedirect(route('pengajar.biodata'));
        Storage::disk('public')->assertExists($teacher->fresh()->pengajar->sertifikat_path);

        $index = route('trainings.speakers.index', $training);
        $download = route('trainings.speakers.download', [$training, $teacher]);
        $this->actingAs($outsider)->get($index)->assertForbidden();
        $this->get($download)->assertForbidden();
        $cvDownload = route('trainings.speakers.file', [$training, $teacher, hash('sha256', 'Dokumen Narasumber/cv_path')]);
        $this->get($cvDownload)->assertForbidden();
        $this->actingAs($admin)->get($index)->assertOk()->assertSee('Narasumber Uji')->assertSee('Bahan Ajar')
            ->assertSee('Fasilitator nasional')->assertSee('Sertifikat fasilitator')
            ->assertSee('001234567890000')->assertSee('0012345678')->assertSee('Bank Uji')->assertSee('Pemilik Rekening Uji');
        $this->get(route('trainings.speakers.download', [$training, $outsider]))->assertNotFound();
        $this->get($cvDownload)->assertOk()->assertDownload('cv.pdf')->assertStreamedContent('cv');
        $response = $this->get($download)->assertOk()->assertDownload();
        $path = $response->baseResponse->getFile()->getPathname();
        try {
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path));
            $wordPath = tempnam(sys_get_temp_dir(), 'biodata-test-');
            try {
                $word = $zip->getFromName('Biodata Narasumber.docx');
                $this->assertNotFalse($word);
                file_put_contents($wordPath, $word);
                $document = new ZipArchive;
                $this->assertTrue($document->open($wordPath));
                $xml = simplexml_load_string($document->getFromName('word/document.xml'));
                $document->close();
                $this->assertNotFalse($xml);
                $xml->registerXPathNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
                $values = array_map('strval', $xml->xpath('//w:t'));
                $this->assertContains('Narasumber Uji', $values);
                $this->assertContains('Fasilitator nasional', $values);
                $this->assertContains('0012345678', $values);
            } finally {
                unlink($wordPath);
            }
            $this->assertNotFalse($zip->locateName('Dokumen Narasumber/sertifikat-tot.pdf'));
            $this->assertSame('cv', $zip->getFromName('Dokumen Narasumber/cv.pdf'));
            $this->assertSame('materi', $zip->getFromName('Sesi-'.$session->id.'/bahan-ajar.pptx'));
            $zip->close();
        } finally {
            unlink($path);
        }

        $upload = route('trainings.speakers.upload', [$training, $teacher]);
        $uploadSession = route('trainings.speakers.session.upload', [$training, $teacher, $session]);
        $this->actingAs($outsider)->post($upload)->assertForbidden();
        $this->post($uploadSession)->assertForbidden();
        $manager = User::factory()->create(['role' => 'admin_bidang', 'bidang' => $training->bidang]);
        $this->actingAs($manager)->get($index)->assertOk()->assertSee('Unggah Kelengkapan');
        $this->from($index)->post($upload, [
            'file_cv' => UploadedFile::fake()->create('cv-baru.pdf', 10, 'application/pdf'),
        ])->assertRedirect($index)->assertSessionHasNoErrors();
        Storage::disk('public')->assertExists($teacher->fresh()->pengajar->cv_path);
        $this->from($index)->post($uploadSession, [
            'rbpmp_rp' => UploadedFile::fake()->create('rencana.pdf', 10, 'application/pdf'),
        ])->assertRedirect($index)->assertSessionHasNoErrors();
        Storage::disk('public')->assertExists($session->fresh()->pengajarDocuments->rbpmp_rp_path);
        $this->actingAs($admin)->from($index)->post($upload, [
            'file_surat_tugas' => UploadedFile::fake()->create('surat.pdf', 10, 'application/pdf'),
        ])->assertRedirect($index)->assertSessionHasNoErrors();
        Storage::disk('public')->assertExists($teacher->fresh()->pengajar->surat_tugas_path);
    }
}
