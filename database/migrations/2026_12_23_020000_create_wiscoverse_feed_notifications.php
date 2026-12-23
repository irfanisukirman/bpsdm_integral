<?php

use App\Models\{WiscoverseFeedNotification,WiscoversePost,WiscoverseComment};
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $name = (new WiscoverseFeedNotification)->getTable();
        $users = in_array(DB::getDriverName(),['mysql','mariadb'],true) ? DB::connection()->getDatabaseName().'.users' : 'users';
        $references = [
            'wfn_post_fk'=>['post_id',(new WiscoversePost)->getTable()],
            'wfn_recipient_fk'=>['recipient_id',$users],
            'wfn_actor_fk'=>['actor_id',$users],
            'wfn_comment_fk'=>['comment_id',(new WiscoverseComment)->getTable()],
        ];
        if (!Schema::hasTable($name)) {
            Schema::create($name, function (Blueprint $table) use ($references) {
                $table->id();
                $table->foreignId('post_id');
                $table->foreignId('recipient_id');
                $table->foreignId('actor_id');
                $table->foreignId('comment_id')->nullable();
                $table->string('type',10);
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
                foreach ($references as $key=>[$column,$target]) {
                    $table->foreign($column,$key)->references('id')->on($target)->cascadeOnDelete();
                }
                $table->index(['recipient_id','read_at','post_id','type'],'wfn_unread_index');
                $table->index(['post_id','actor_id','type'],'wfn_reaction_index');
            });
            return;
        }

        // MariaDB may create the table before a later constraint statement fails.
        $foreignKeys = collect(Schema::getForeignKeys($name))->pluck('name');
        $indexes = collect(Schema::getIndexes($name))->pluck('name');
        Schema::table($name, function (Blueprint $table) use ($references,$foreignKeys,$indexes) {
            foreach ($references as $key=>[$column,$target]) {
                if (!$foreignKeys->contains($key)) $table->foreign($column,$key)->references('id')->on($target)->cascadeOnDelete();
            }
            if (!$indexes->contains('wfn_unread_index')) $table->index(['recipient_id','read_at','post_id','type'],'wfn_unread_index');
            if (!$indexes->contains('wfn_reaction_index')) $table->index(['post_id','actor_id','type'],'wfn_reaction_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists((new WiscoverseFeedNotification)->getTable());
    }
};