<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('participant_certificates', fn (Blueprint $table) =>
            $table->index(['training_id', 'sequence_number'], 'participant_certificate_sequence_idx'));
    }

    public function down(): void
    {
        Schema::table('participant_certificates', fn (Blueprint $table) =>
            $table->dropIndex('participant_certificate_sequence_idx'));
    }
};
