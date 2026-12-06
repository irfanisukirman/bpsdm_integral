<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learning_organizers', function (Blueprint $table) {
            $table->string('portal_slug', 140)->nullable()->unique();
            $table->string('brand_color', 7)->default('#005A3A');
            $table->boolean('portal_active')->default(false);
            $table->boolean('show_collaboration_card')->default(false);
        });

        DB::table('learning_organizers')->select('id', 'name')->chunkById(250, function ($organizers) {
            foreach ($organizers as $organizer) {
                DB::table('learning_organizers')->where('id', $organizer->id)->update([
                    'portal_slug' => (Str::slug(Str::limit($organizer->name, 100, '')) ?: 'mitra').'-'.$organizer->id,
                ]);
            }
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('learning_organizer_id')->nullable()->constrained()->restrictOnDelete();
        });
        Schema::table('trainings', function (Blueprint $table) {
            $table->foreignId('learning_organizer_id')->nullable()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('trainings', fn (Blueprint $table) => $table->dropConstrainedForeignId('learning_organizer_id'));
        Schema::table('users', fn (Blueprint $table) => $table->dropConstrainedForeignId('learning_organizer_id'));
        Schema::table('learning_organizers', function (Blueprint $table) {
            $table->dropUnique(['portal_slug']);
            $table->dropColumn(['portal_slug', 'brand_color', 'portal_active', 'show_collaboration_card']);
        });
    }
};
