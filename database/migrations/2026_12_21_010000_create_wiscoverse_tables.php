<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('wiscoverse_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });
        Schema::create('wiscoverse_knowledge', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('wiscoverse_categories')->nullOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('institution_key')->nullable()->index();
            $table->string('title');
            $table->text('summary');
            $table->string('keywords')->nullable();
            $table->date('knowledge_date');
            $table->string('visibility', 20);
            $table->string('status', 20)->default('draft');
            $table->json('contents');
            $table->text('review_note')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'visibility', 'published_at']);
            $table->index(['reviewer_id', 'status']);
        });
        foreach (['authors', 'audience', 'favorites'] as $name) {
            Schema::create('wiscoverse_'.$name, function (Blueprint $table) {
                $table->foreignId('knowledge_id')->constrained('wiscoverse_knowledge')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->primary(['knowledge_id', 'user_id']);
            });
        }
        Schema::create('wiscoverse_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('knowledge_id')->constrained('wiscoverse_knowledge')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action');
            $table->json('snapshot');
            $table->timestamps();
        });
        Schema::create('wiscoverse_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('knowledge_id')->nullable()->constrained('wiscoverse_knowledge')->nullOnDelete();
            $table->text('body');
            $table->string('photo')->nullable();
            $table->timestamps();
        });
        foreach (['likes', 'post_saves'] as $name) {
            Schema::create('wiscoverse_'.$name, function (Blueprint $table) {
                $table->foreignId('post_id')->constrained('wiscoverse_posts')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->primary(['post_id', 'user_id']);
            });
        }
        Schema::create('wiscoverse_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained('wiscoverse_posts')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['comments', 'post_saves', 'likes', 'posts', 'revisions', 'favorites', 'audience', 'authors', 'knowledge', 'categories'] as $name) {
            Schema::dropIfExists('wiscoverse_'.$name);
        }
    }
};
