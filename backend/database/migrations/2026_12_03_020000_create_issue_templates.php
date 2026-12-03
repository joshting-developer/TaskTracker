<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** 新增專案範本空表, 不變更既有任務。 @return void */
    public function up(): void
    {
        Schema::create('issue_templates', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->json('fields');
            $table->unsignedInteger('revision')->default(1);
            $table->timestamp('deleted_at')->nullable();
            $table->index(['workspace_id', 'project_id', 'deleted_at']);
        });
    }

    /** 僅移除本次新增的範本表。 @return void */
    public function down(): void
    {
        Schema::dropIfExists('issue_templates');
    }
};
