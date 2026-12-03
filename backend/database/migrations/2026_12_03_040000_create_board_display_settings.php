<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** 新增獨立看板顯示設定, 不回填舊資料。 @return void */
    public function up(): void
    {
        Schema::create('board_display_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('board_key', 100);
            $table->string('group_by', 20)->default('type');
            $table->unsignedInteger('wip_limit')->default(0);
            $table->unsignedInteger('revision')->default(1);
            $table->unique(['workspace_id', 'project_id', 'board_key'], 'board_display_scope');
        });
    }

    /** 移除本次新增設定表, 僅供隔離驗證。 @return void */
    public function down(): void
    {
        Schema::dropIfExists('board_display_settings');
    }
};
