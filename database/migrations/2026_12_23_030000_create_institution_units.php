<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('institution_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->restrictOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('institution_units')->restrictOnDelete();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['institution_id', 'parent_id', 'is_active']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('institution_unit_id')->nullable()->constrained('institution_units')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropConstrainedForeignId('institution_unit_id'));
        Schema::dropIfExists('institution_units');
    }
};
