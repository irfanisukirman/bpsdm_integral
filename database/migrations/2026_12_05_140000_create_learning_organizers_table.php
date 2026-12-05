<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_organizers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type', 12);
            $table->string('platform', 30);
            $table->string('logo_path')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
            $table->index(['platform', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('learning_organizers');
    }
};
