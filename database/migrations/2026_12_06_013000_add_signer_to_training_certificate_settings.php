<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('training_certificate_settings', function (Blueprint $table) {
            $table->foreignId('signer_user_id')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('training_certificate_settings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('signer_user_id');
        });
    }
};
