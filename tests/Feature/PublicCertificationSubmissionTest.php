<?php

namespace Tests\Feature;

use App\Models\CertificationEvent;
use App\Models\CertificationType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicCertificationSubmissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_successful_public_submissions_return_to_identity_with_confirmation(): void
    {
        Storage::fake('public');
        $event = CertificationEvent::create([
            'certification_type_id' => CertificationType::create(['name' => 'Sertifikasi Uji'])->id,
            'title' => 'Sertifikasi Publik Uji', 'start_date' => today(), 'end_date' => today(),
            'location' => 'Bandung', 'supervisor_name' => 'Pengawas Uji', 'created_by' => User::factory()->create()->id,
        ]);
        $participant = $event->participants()->create(['name' => 'Peserta Uji', 'nip_nik' => '123456', 'result' => 'lulus']);
        $token = $event->public_token;
        $participantRoute = [$token, $participant->biodata_token];
        $image = UploadedFile::fake()->image('signature.png');
        $signature = 'data:image/png;base64,'.base64_encode(file_get_contents($image->getRealPath()));

        $this->post(route('certifications.public.submit', $participantRoute), [
            'name' => 'Peserta Uji', 'birth_place_date' => 'Bandung, 1 Januari 1990', 'nip_nik' => '123456',
            'position' => 'Analis', 'institution' => 'Instansi Uji', 'religion' => 'Islam',
            'gender' => 'Perempuan', 'education' => 'S1', 'office_address' => 'Bandung',
            'phone' => '08123456789', 'email' => 'peserta@example.com', 'signature_data' => $signature,
        ])->assertRedirect(route('certifications.public', $token))->assertSessionHas('certification_saved');
        $this->get(route('certifications.public', $token))->assertOk()->assertSee('Data sudah tersimpan')->assertSee('name="nip_nik"', false);
        $this->get(route('certifications.public', $token))->assertDontSee('Data sudah tersimpan');

        $this->post(route('certifications.speakers.public.submit', $token), [
            'nama' => 'Narasumber Uji', 'nip' => '654321', 'nik' => null, 'tempat_tgllahir' => 'Bandung, 1 Januari 1990',
            'pangkat_golongan' => null, 'jabatan' => 'Analis', 'instansi' => 'Instansi Uji', 'jenis_kelamin' => 'Perempuan',
            'alamat_rumah' => 'Bandung', 'nomor_rekening' => '12345', 'nama_bank' => 'Bank Uji',
            'nama_sesuai_rekening' => 'Narasumber Uji', 'npwp' => null, 'signature_data' => $signature,
        ])->assertRedirect(route('certifications.speakers.public', $token))->assertSessionHas('certification_saved');
        $this->get(route('certifications.speakers.public', $token))->assertOk()->assertSee('Data sudah tersimpan')->assertSee('name="nip"', false);

        $this->post(route('certifications.certificates.public.submit', $participantRoute), [
            'certificate_number' => 'SERT-UJI', 'certification_rating' => 5,
            'certificate_file' => UploadedFile::fake()->create('sertifikat.pdf', 10, 'application/pdf'),
        ])->assertRedirect(route('certifications.certificates.public', $token))->assertSessionHas('certification_saved');
        $this->get(route('certifications.certificates.public', $token))->assertOk()->assertSee('Data sudah tersimpan')->assertSee('name="nip_nik"', false);
        $this->assertSame('SERT-UJI', $participant->fresh()->certificate_number);
        $document = route('certifications.documents.download', [$event, $participant->fresh()->certificate_file_id]);
        $this->actingAs(User::factory()->create(['role' => 'sertifikasi']))->get($document)->assertDownload();
        $this->actingAs(User::factory()->create(['role' => 'kerjasama']))->get($document)->assertForbidden();
    }
}
