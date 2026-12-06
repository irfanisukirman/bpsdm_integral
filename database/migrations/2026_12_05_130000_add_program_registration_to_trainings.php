<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trainings', function (Blueprint $table) {
            $table->string('registration_mode', 12)->default('private');
            $table->string('registration_password_hash')->nullable();
        });
        Schema::table('participants', fn (Blueprint $table) => $table->string('program_space', 30)->default('pelatihan')->index());
        foreach (['sistapraja', 'my-talenta-jabar'] as $space) {
            DB::table('participants')->whereIn('training_id', DB::table('trainings')->where('program_space', $space)->select('id'))
                ->update(['program_space' => $space]);
        }
    }

    public function down(): void
    {
        Schema::table('participants', function (Blueprint $table) {
            $table->dropIndex(['program_space']);
            $table->dropColumn('program_space');
        });
        Schema::table('trainings', fn (Blueprint $table) => $table->dropColumn(['registration_mode', 'registration_password_hash']));
    }
};
