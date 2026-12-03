<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * TT-190：任務通知加上已讀、收件原因與操作者, 新增追蹤者表, 留言記下作者成員ID。
 */
return new class extends Migration
{
    /**
     * 新增通知資料結構, 保留既有資料的已讀相容性。
     *
     * @return void
     */
    public function up(): void
    {
        Schema::table('issue_notifications', function (Blueprint $table) {
            $table->dateTime('read_at', 6)->nullable();
            $table->string('reason', 20)->default('assignee');
            $table->unsignedBigInteger('actor_member_id')->nullable();
            $table->foreign(['workspace_id', 'actor_member_id'], 'issue_notice_actor_fk')->references(['workspace_id', 'id'])->on('workspace_members')->restrictOnDelete();
            $table->index(['workspace_id', 'recipient_id', 'read_at', 'id'], 'issue_notice_unread_idx');
            $table->index(['workspace_id', 'recipient_id', 'id'], 'issue_notice_cursor_idx');
        });
        // Existing preview records are history, not newly unread messages.
        DB::table('issue_notifications')->whereNull('read_at')->update(['read_at' => now()->utc()]);
        Schema::create('issue_watchers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('issue_id');
            $table->unsignedBigInteger('member_id');
            $table->string('source', 10);
            $table->dateTime('unwatched_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->unique(['workspace_id', 'issue_id', 'member_id'], 'issue_watch_member_unique');
            $table->foreign(['workspace_id', 'project_id', 'issue_id'], 'issue_watch_issue_fk')->references(['workspace_id', 'project_id', 'id'])->on('issues')->restrictOnDelete();
            $table->foreign(['workspace_id', 'member_id'], 'issue_watch_member_fk')->references(['workspace_id', 'id'])->on('workspace_members')->restrictOnDelete();
        });
        Schema::table('issue_comments', function (Blueprint $table) {
            $table->unsignedBigInteger('author_member_id')->nullable();
            $table->foreign('author_member_id')->references('id')->on('workspace_members')->restrictOnDelete();
        });
    }

    /**
     * 回復本次通知資料結構異動。
     *
     * @return void
     */
    public function down(): void
    {
        Schema::table('issue_comments', function (Blueprint $table) {
            $table->dropForeign(['author_member_id']);
            $table->dropColumn('author_member_id');
        });
        Schema::dropIfExists('issue_watchers');
        // MySQL 會改用新索引支撐既有的收件者外鍵, 要先拆掉外鍵才能刪索引, 刪完再照原定義建回。
        Schema::table('issue_notifications', function (Blueprint $table) {
            $table->dropForeign('issue_notice_actor_fk');
            $table->dropForeign('issue_notifications_recipient_id_fk');
        });
        Schema::table('issue_notifications', function (Blueprint $table) {
            $table->dropIndex('issue_notice_unread_idx');
            $table->dropIndex('issue_notice_cursor_idx');
            $table->dropColumn(['read_at', 'reason', 'actor_member_id']);
        });
        Schema::table('issue_notifications', function (Blueprint $table) {
            $table->foreign(['workspace_id', 'recipient_id'], 'issue_notifications_recipient_id_fk')->references(['workspace_id', 'id'])->on('workspace_members')->restrictOnDelete();
        });
    }
};
