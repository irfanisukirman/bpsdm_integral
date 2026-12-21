<?php

use App\Models\WiscoverseKnowledge;
use App\Models\WiscoversePost;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([new WiscoverseKnowledge, new WiscoversePost] as $model) {
            Schema::table($model->getTable(), function (Blueprint $table) {
                $table->unsignedBigInteger('view_count')->default(0);
            });
        }
    }

    public function down(): void
    {
        foreach ([new WiscoverseKnowledge, new WiscoversePost] as $model) {
            Schema::table($model->getTable(), fn (Blueprint $table) => $table->dropColumn('view_count'));
        }
    }
};