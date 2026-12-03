<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_project_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('learning_activity_id')->constrained()->cascadeOnDelete();
            $table->foreignId('grader_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->json('participant_ids');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('learning_project_groups');
    }
};
