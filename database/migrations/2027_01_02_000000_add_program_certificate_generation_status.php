<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('participant_certificates', function (Blueprint $table) {
            $table->string('generation_status', 16)->nullable();
            $table->uuid('generation_token')->nullable();
            $table->boolean('generation_requires_signature')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('participant_certificates', fn (Blueprint $table) =>
            $table->dropColumn(['generation_status', 'generation_token', 'generation_requires_signature']));
    }
};
