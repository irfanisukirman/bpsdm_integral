<?php

namespace App\Jobs;

use App\Models\ParticipantCertificate;
use App\Services\ProgramCertificateGeneration;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class GenerateProgramCertificate implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public int $timeout = 300;
    public array $backoff = [10, 30];

    public function __construct(
        public int $certificateId,
        public string $token,
        public int $activityId,
        public int $userId,
    ) {
        $this->onConnection('certificate-generation')->onQueue('certificates')->beforeCommit();
    }

    public function handle(ProgramCertificateGeneration $generation): void
    {
        $generation->generate($this->certificateId, $this->token, $this->activityId, $this->userId);
    }

    public function failed(): void
    {
        ParticipantCertificate::whereKey($this->certificateId)
            ->where('generation_token', $this->token)->where('generation_status', 'queued')
            ->update(['generation_status' => 'failed']);
    }
}
