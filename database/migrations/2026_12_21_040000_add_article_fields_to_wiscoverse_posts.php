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
            $table->string('title')->nullable();
            $table->longText('body_html')->nullable();
            $table->timestamp('responsibility_accepted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table((new WiscoversePost)->getTable(), function (Blueprint $table) {
            $table->dropColumn(['title', 'body_html', 'responsibility_accepted_at']);
        });
    }
};