<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('training_certificate_settings', function (Blueprint $table) {
            $table->boolean('requires_signature')->default(true);
            $table->boolean('include_photo')->default(true);
        });

        Schema::table('participant_certificates', function (Blueprint $table) {
            $table->uuid('verification_token')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('participant_certificates', function (Blueprint $table) {
            $table->dropUnique(['verification_token']);
            $table->dropColumn('verification_token');
        });

        Schema::table('training_certificate_settings', function (Blueprint $table) {
            $table->dropColumn(['requires_signature', 'include_photo']);
        });
    }
};
