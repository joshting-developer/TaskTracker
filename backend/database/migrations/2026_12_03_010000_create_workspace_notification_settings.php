<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 新增通知資料結構, 保留既有資料的已讀相容性。
     *
     * @return void
     */
    public function up(): void
    {
        Schema::create('workspace_mail_settings', function (Blueprint $t) {
            $t->foreignId('workspace_id')->primary()->constrained()->restrictOnDelete();
            $t->string('host')->default('');
            $t->unsignedInteger('port')->default(587);
            $t->string('encryption', 10)->default('tls');
            $t->string('username')->default('');
            $t->text('password')->nullable();
            $t->string('from_address')->default('');
            $t->string('from_name')->default('');
            $t->boolean('enabled')->default(false);
            $t->dateTime('verified_at', 6)->nullable();
            $t->string('verified_fingerprint', 64)->nullable();
            $t->json('email_events');
            $t->unsignedInteger('revision')->default(0);
            $t->unsignedBigInteger('updated_by_member_id')->nullable();
            $t->foreign(['workspace_id', 'updated_by_member_id'], 'workspace_mail_actor_fk')->references(['workspace_id', 'id'])->on('workspace_members')->restrictOnDelete();
            $t->dateTime('updated_at', 6)->nullable();
        });
        Schema::create('project_notification_settings', function (Blueprint $t) {
            $t->unsignedBigInteger('project_id')->primary();
            $t->foreignId('workspace_id')->constrained()->restrictOnDelete();
            $t->foreign(['workspace_id', 'project_id'], 'project_notice_scope_fk')->references(['workspace_id', 'id'])->on('projects')->restrictOnDelete();
            $t->json('disabled_kinds');
            $t->unsignedInteger('revision')->default(0);
        });
        Schema::create('issue_mail_deliveries', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('workspace_id');
            $t->unsignedBigInteger('issue_notification_id');
            $t->string('status', 20)->default('queued');
            $t->string('error_code', 40)->nullable();
            $t->dateTime('updated_at', 6)->nullable();
            $t->unique(['workspace_id', 'issue_notification_id'], 'issue_mail_unique');
            $t->foreign(['workspace_id', 'issue_notification_id'], 'issue_mail_notice_fk')->references(['workspace_id', 'id'])->on('issue_notifications')->restrictOnDelete();
        });
    }

    /**
     * 回復本次通知資料結構異動。
     *
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('issue_mail_deliveries');
        Schema::dropIfExists('project_notification_settings');
        Schema::dropIfExists('workspace_mail_settings');
    }
};
