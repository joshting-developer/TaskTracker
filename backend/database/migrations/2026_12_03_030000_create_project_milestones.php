<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** 新增里程碑空表與相容舊程式的 nullable 欄位。 @return void */
    public function up(): void
    {
        Schema::create('milestones', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->date('target_date')->nullable();
            $table->string('state', 20)->default('active');
            $table->unsignedInteger('revision')->default(1);
            $table->timestamp('deleted_at')->nullable();
            $table->index(['workspace_id', 'project_id', 'deleted_at']);
        });
        Schema::table('projects', fn (Blueprint $table) => $table->timestamp('archived_at')->nullable());
        Schema::table('issues', function (Blueprint $table) {
            $table->uuid('milestone_public_id')->nullable();
            $table->foreign('milestone_public_id')->references('public_id')->on('milestones')->restrictOnDelete();
            $table->index(['project_id', 'milestone_public_id']);
        });
    }

    /** 移除本次新增欄位及空間, 僅供隔離副本驗證。 @return void */
    public function down(): void
    {
        Schema::table('issues', function (Blueprint $table) {
            $table->dropForeign(['milestone_public_id']);
            $table->dropIndex(['project_id', 'milestone_public_id']);
            $table->dropColumn('milestone_public_id');
        });
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn('archived_at'));
        Schema::dropIfExists('milestones');
    }
};
