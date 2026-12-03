<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trainings', fn (Blueprint $table) => $table->json('pkp_level2')->nullable());
        Schema::create('pkp_level2_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('participant_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('coach_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('ndh', 30)->nullable();
            $table->decimal('sociometry_rank', 12, 6)->nullable();
            $table->json('scores')->nullable();
            $table->json('submitted_sections')->nullable();
            $table->timestamps();
            $table->index('coach_user_id');
        });
        Schema::create('pkp_level2_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('training_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('actor_name');
            $table->string('action');
            $table->text('reason')->nullable();
            $table->json('changes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pkp_level2_changes');
        Schema::dropIfExists('pkp_level2_assessments');
        Schema::table('trainings', fn (Blueprint $table) => $table->dropColumn('pkp_level2'));
    }
};
