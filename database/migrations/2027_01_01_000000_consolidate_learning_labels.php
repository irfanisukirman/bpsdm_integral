<?php

use App\Models\LearningActivity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $table = (new LearningActivity)->getTable();

        if (!Schema::hasColumn($table, 'body_is_html')) {
            Schema::table($table, fn (Blueprint $table) => $table->boolean('body_is_html')->default(false));
        }

        DB::table($table)->whereIn('type', ['announcement', 'image'])->update(['type' => 'label']);
    }

    public function down(): void
    {
        $table = (new LearningActivity)->getTable();

        DB::table($table)->where('body_is_html', true)->select('id', 'body')->chunkById(100, function ($rows) use ($table) {
            foreach ($rows as $row) {
                DB::table($table)->where('id', $row->id)->update([
                    'body' => \App\Support\WiscoverseFeedContent::text($row->body ?? ''),
                ]);
            }
        });

        Schema::table($table, fn (Blueprint $table) => $table->dropColumn('body_is_html'));
    }
};
