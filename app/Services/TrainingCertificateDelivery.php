<?php

namespace App\Services;

use App\Models\ElectronicSignatureRequest as SignatureRequest;
use App\Models\Training;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class TrainingCertificateDelivery
{
    public static function requestSignature(Training $training, Collection $generated, array $data, ?int $issuedBy): SignatureRequest
    {
        $signatureRequest = SignatureRequest::create([
            'uuid' => (string) Str::uuid(),
            'title' => 'Sertifikat - '.$training->nama_pelatihan,
            'description' => 'Penandatanganan '.$generated->count().' sertifikat peserta hasil generate Integral.',
            'bidang' => $training->bidang,
            'source_type' => 'training_certificates',
            'training_id' => $training->id,
            'status' => 'in_progress',
            'created_by' => $issuedBy,
        ]);
        $actors = collect($data['reviewer_ids'] ?? [])->filter()->values()
            ->map(fn ($id, $index) => $signatureRequest->actors()->create(['user_id' => $id, 'role' => 'reviewer', 'sequence' => $index + 1]));
        $actors->push($signatureRequest->actors()->create(['user_id' => $data['signer_id'], 'role' => 'signer', 'sequence' => $actors->count() + 1]));

        foreach ($generated as $certificate) {
            $document = $signatureRequest->documents()->create([
                'participant_certificate_id' => $certificate->id,
                'original_name' => self::safeNip($certificate->participant->nip_nik).'.pdf',
                'original_path' => $certificate->generated_file_path,
                'current_path' => $certificate->generated_file_path,
                'file_size' => Storage::disk('local')->size($certificate->generated_file_path),
                'status' => 'waiting',
            ]);
            foreach ($actors as $index => $actor) {
                $document->actions()->create(['electronic_signature_actor_id' => $actor->id, 'status' => $index === 0 ? 'pending' : 'waiting']);
            }
        }

        return $signatureRequest;
    }

    public static function formatNumber(string $format, int $sequence, int $year): string
    {
        $number = preg_replace_callback('/\{X(?::([1-9][0-9]?))?\}/', fn ($match) =>
            isset($match[1]) ? str_pad((string) $sequence, (int) $match[1], '0', STR_PAD_LEFT) : (string) $sequence, $format);
        $month = now()->month;
        $roman = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

        return str_replace(['{TAHUN}', '{BULAN}', '{BULAN_ROMAWI}'], [(string) $year, sprintf('%02d', $month), $roman[$month - 1]], $number);
    }

    public static function safeNip(?string $nip): string
    {
        return preg_replace('/[^A-Za-z0-9_-]/', '', (string) $nip);
    }
}
