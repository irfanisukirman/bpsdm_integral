<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('training_message_mentions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('training_message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unique(['training_message_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('training_message_mentions');
    }
};
