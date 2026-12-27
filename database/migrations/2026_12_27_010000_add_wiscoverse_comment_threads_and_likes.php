<?php

use App\Models\WiscoverseComment;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $comment = new WiscoverseComment();
        $comments = $comment->getTable();
        $likes = $comment->likes()->getTable();
        $users = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true) ? DB::connection()->getDatabaseName().'.users' : 'users';
        Schema::table($comments, function (Blueprint $table) use ($comments) {
            $table->foreignId('parent_id')->nullable()->constrained($comments)->nullOnDelete();
            $table->index(['post_id', 'parent_id', 'id'], 'wis_comments_thread_index');
        });
        Schema::create($likes, function (Blueprint $table) use ($comments, $users) {
            $table->foreignId('comment_id');
            $table->foreignId('user_id');
            $table->primary(['comment_id', 'user_id']);
            $table->foreign('comment_id', 'wis_comment_likes_comment_fk')->references('id')->on($comments)->cascadeOnDelete();
            $table->foreign('user_id', 'wis_comment_likes_user_fk')->references('id')->on($users)->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        $comment = new WiscoverseComment();
        Schema::dropIfExists($comment->likes()->getTable());
        Schema::table($comment->getTable(), function (Blueprint $table) {
            $table->dropIndex('wis_comments_thread_index');
            $table->dropConstrainedForeignId('parent_id');
        });
    }
};
