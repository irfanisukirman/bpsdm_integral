<?php

namespace App\Services;

use App\Models\ElectronicSignatureDocument;
use App\Models\InternshipParticipant;
use App\Models\ParticipantCertificate;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class AnnualCertificateRecap
{
    public function forYear(int $year, User $user, Builder $visibleSignatures): array
    {
        $start = sprintf('%04d-01-01 00:00:00', $year);
        $end = sprintf('%04d-01-01 00:00:00', $year + 1);
        $training = ParticipantCertificate::query()
            ->join('trainings', 'trainings.id', '=', 'participant_certificates.training_id')
            ->whereNotNull('participant_certificates.final_file_path')
            ->where('participant_certificates.sent_at', '>=', $start)
            ->where('participant_certificates.sent_at', '<', $end);

        if ($user->role !== 'superadmin') {
            $training->where(function (Builder $scope) use ($user, $visibleSignatures) {
                $scope->whereHas('electronicSignatureDocuments', fn ($document) => $document
                    ->whereIn('electronic_signature_request_id', (clone $visibleSignatures)->select('id')));
                if ($user->role === 'admin_bidang' && filled($user->bidang)) {
                    $scope->orWhere(fn ($own) => $own->whereNull('trainings.learning_organizer_id')->where('trainings.bidang', $user->bidang));
                }
                if ($user->role === 'penyelenggara_pelatihan' && $user->learning_organizer_id) {
                    $scope->orWhere(fn ($own) => $own->where('trainings.learning_organizer_id', $user->learning_organizer_id)
                        ->whereIn('trainings.program_space', array_keys(\App\Models\Training::PROGRAM_SPACES)));
                }
            });
        }

        $programCounts = $training->selectRaw('trainings.program_space as space, COUNT(*) as total')
            ->groupBy('trainings.program_space')->pluck('total', 'space');
        $sistapraja = (int) $programCounts->get('sistapraja', 0);
        $mytalenta = (int) $programCounts->get('my-talenta-jabar', 0);
        $integral = (int) $programCounts->sum();

        $documents = ElectronicSignatureDocument::query()
            ->join('electronic_signature_requests as request', 'request.id', '=', 'electronic_signature_documents.electronic_signature_request_id')
            ->whereIn('request.id', (clone $visibleSignatures)->select('id'))
            ->where('electronic_signature_documents.status', 'completed');
        $jctDocuments = (clone $documents)->where('request.source_type', 'jct_certificates')
            ->where('electronic_signature_documents.jct_sync_status', 'synced')
            ->where('electronic_signature_documents.jct_synced_at', '>=', $start)
            ->where('electronic_signature_documents.jct_synced_at', '<', $end)
            ->select('request.external_reference', 'request.external_template_id', 'electronic_signature_documents.external_user_id')
            ->selectRaw('CASE WHEN electronic_signature_documents.external_user_id IS NULL
                OR (request.external_reference IS NULL AND request.external_template_id IS NULL)
                THEN electronic_signature_documents.id END as unlinked_document')
            ->distinct();
        $jct = DB::query()->fromSub($jctDocuments, 'issued_jct')->count();

        $internships = InternshipParticipant::query()->whereNotNull('certificate_file_path')
            ->where('certificate_sent_at', '>=', $start)->where('certificate_sent_at', '<', $end);
        if ($user->role !== 'superadmin') {
            $internships->whereHas('electronicSignatureDocuments', fn ($document) => $document
                ->whereIn('electronic_signature_request_id', (clone $visibleSignatures)->select('id')));
        }
        $internship = $internships->count();

        $otherDocuments = (clone $documents)->where('request.source_type', 'other_documents')
            ->whereNull('electronic_signature_documents.participant_certificate_id')
            ->whereNull('electronic_signature_documents.internship_participant_id')
            ->where('electronic_signature_documents.completed_at', '>=', $start)
            ->where('electronic_signature_documents.completed_at', '<', $end)->count();

        return [
            'total' => $integral + $jct + $internship,
            'integral' => $integral,
            'sistapraja' => $sistapraja,
            'mytalenta' => $mytalenta,
            'khusus' => $integral - $sistapraja - $mytalenta,
            'jct' => $jct,
            'lainnya' => $internship,
            'dokumen' => $otherDocuments,
        ];
    }
}
