<?php

namespace App\Repositories;

use App\Models\Project;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** 專案範本的有界查詢與版本保存。 */
class IssueTemplateRepository
{
    /**
     * 限定可信專案的範本範圍。
     *
     * @param  Project  $project  已授權專案範圍
     * @return Builder
     */
    private function query(Project $project): Builder
    {
        return DB::table('issue_templates')->where('workspace_id', $project->workspace_id)->where('project_id', $project->id);
    }

    /**
     * 最多回傳五十筆摘要, 不載入描述。
     *
     * @param  Project  $project  已授權專案範圍
     * @return list<array{id:string,name:string,revision:int}>
     */
    public function listing(Project $project): array
    {
        return $this->query($project)->whereNull('deleted_at')->orderBy('name')->orderBy('public_id')->limit(50)->get(['public_id as id', 'name', 'revision'])->map(fn ($row) => (array) $row)->all();
    }

    /**
     * 以公開識別碼讀取同專案範本, 包含刪除版本供重播。
     *
     * @param  Project  $project  已授權專案範圍
     * @param  string  $id  範本公開識別碼
     * @return ?object
     */
    public function find(Project $project, string $id): ?object
    {
        return $this->query($project)->where('public_id', $id)->first();
    }

    /**
     * 計算仍有效的範本數量。
     *
     * @param  Project  $project  已授權專案範圍
     * @return int
     */
    public function count(Project $project): int
    {
        return $this->query($project)->whereNull('deleted_at')->count();
    }

    /**
     * 新增範本, 由伺服器產生公開識別碼。
     *
     * @param  Project  $project  已授權專案範圍
     * @param  string  $name  範本名稱
     * @param  array  $fields  預填欄位副本
     * @return array
     */
    public function create(Project $project, string $name, array $fields): array
    {
        $id = (string) Str::uuid();
        $this->query($project)->insert(['public_id' => $id, 'workspace_id' => $project->workspace_id, 'project_id' => $project->id, 'name' => $name, 'fields' => json_encode($fields, JSON_THROW_ON_ERROR), 'revision' => 1]);

        return ['id' => $id, 'revision' => 1];
    }

    /**
     * 更新欄位或寫入刪除標記, 不碰既有卡片。
     *
     * @param  Project  $project  已授權專案範圍
     * @param  object  $current  目前儲存版本
     * @param  array  $values  本次修改欄位
     * @return array
     */
    public function change(Project $project, object $current, array $values): array
    {
        $this->query($project)->where('id', $current->id)->update([...$values, 'revision' => $current->revision + 1]);

        return ['id' => $current->public_id, 'revision' => $current->revision + 1];
    }
}
