<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trainings', function (Blueprint $table) {
            $table->boolean('learning_published')->default(false);
        });
        Schema::create('learning_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('training_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('learning_activities')->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('title');
            $table->text('body')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->boolean('required')->default(false);
            $table->string('path')->nullable();
            $table->string('filename')->nullable();
            $table->string('video_url')->nullable();
            $table->dateTime('due_at')->nullable();
            $table->json('quiz')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
        });
        Schema::create('learning_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('learning_activity_id')->constrained()->cascadeOnDelete();
            $table->foreignId('participant_id')->constrained()->cascadeOnDelete();
            $table->string('path')->nullable();
            $table->string('filename')->nullable();
            $table->json('result')->nullable();
            $table->timestamps();
            $table->unique(['learning_activity_id', 'participant_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('learning_progress');
        Schema::dropIfExists('learning_activities');
        Schema::table('trainings', fn (Blueprint $table) => $table->dropColumn('learning_published'));
    }
};
