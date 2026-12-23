<?php

use App\Models\WiscoversePost;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table((new WiscoversePost)->getTable(), function (Blueprint $table) {
            $table->json('inline_images')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table((new WiscoversePost)->getTable(), fn (Blueprint $table) => $table->dropColumn('inline_images'));
    }
};