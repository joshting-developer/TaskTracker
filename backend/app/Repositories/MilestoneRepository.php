<?php

namespace App\Repositories;

use App\Models\Project;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** 租戶限定的里程碑資料與進度聚合。 */
class MilestoneRepository
{
    /**
     * 以可信專案建立資料範圍。
     *
     * @param  Project  $project  已授權專案
     * @return Builder
     */
    private function query(Project $project): Builder
    {
        return DB::table('milestones')->where('workspace_id', $project->workspace_id)->where('project_id', $project->id);
    }

    /**
     * 一次查詢分頁里程碑及同專案卡片進度, 不逐筆讀卡。
     *
     * @param  Project  $project  已授權專案
     * @param  int  $page  頁碼
     * @param  int  $perPage  每頁上限
     * @return array
     */
    public function page(Project $project, int $page, int $perPage): array
    {
        $counts = DB::table('issues as i')->join('project_statuses as s', 's.id', '=', 'i.state_id')->where('i.workspace_id', $project->workspace_id)->where('i.project_id', $project->id)->whereNotNull('i.milestone_public_id')->groupBy('i.milestone_public_id')->selectRaw("i.milestone_public_id, COUNT(*) as total, SUM(CASE WHEN s.code = 'closed' THEN 1 ELSE 0 END) as closed");
        $result = $this->query($project)->leftJoinSub($counts, 'progress', 'progress.milestone_public_id', '=', 'milestones.public_id')->whereNull('milestones.deleted_at')->orderBy('milestones.public_id')->paginate($perPage, ['milestones.*', 'progress.total', 'progress.closed'], 'page', $page);

        return ['items' => array_map(fn ($m) => ['id' => $m->public_id, 'name' => $m->name, 'targetDate' => $m->target_date ?? '', 'state' => $m->state, 'revision' => (int) $m->revision, 'total' => (int) $m->total, 'closed' => (int) $m->closed, 'progress' => $m->total ? round(100 * $m->closed / $m->total, 2) : 0], $result->items()), 'page' => $result->currentPage(), 'lastPage' => $result->lastPage(), 'total' => $result->total(), 'perPage' => $perPage];
    }

    /**
     * 查詢單一同專案里程碑, 包含刪除標記供重播。
     *
     * @param  Project  $project  已授權專案
     * @param  string  $id  里程碑公開識別碼
     * @return ?object
     */
    public function find(Project $project, string $id): ?object
    {
        return $this->query($project)->where('public_id', $id)->first();
    }

    /**
     * 檢查仍被卡片使用的里程碑。
     *
     * @param  Project  $project  已授權專案
     * @param  string  $id  里程碑公開識別碼
     * @return bool
     */
    public function used(Project $project, string $id): bool
    {
        return DB::table('issues')->where('workspace_id', $project->workspace_id)->where('project_id', $project->id)->where('milestone_public_id', $id)->exists();
    }

    /**
     * 保存範圍內的里程碑, 每次修改增加版本。
     *
     * @param  Project  $project  已授權專案
     * @param  ?object  $current  目前資料版本
     * @param  array  $fields  本次修改欄位
     * @return array
     */
    public function save(Project $project, ?object $current, array $fields): array
    {
        $id = $current?->public_id ?? (string) Str::uuid();
        $revision = $current ? $current->revision + 1 : 1;
        $this->query($project)->updateOrInsert(['public_id' => $id], ['workspace_id' => $project->workspace_id, 'project_id' => $project->id, ...$fields, 'revision' => $revision]);

        return ['id' => $id, 'revision' => $revision];
    }

    /**
     * 計算有效里程碑數, 限制專案成長。
     *
     * @param  Project  $project  已授權專案
     * @return int
     */
    public function count(Project $project): int
    {
        return $this->query($project)->whereNull('deleted_at')->count();
    }

    /**
     * 只變更封存欄位與專案版本, 保留全部關聯資料。
     *
     * @param  Project  $project  已授權專案
     * @param  bool  $archived  是否封存
     * @return array
     */
    public function archive(Project $project, bool $archived): array
    {
        DB::table('projects')->where('id', $project->id)->where('workspace_id', $project->workspace_id)->update(['archived_at' => $archived ? now()->utc() : null, 'revision' => $project->revision + 1, 'updated_at' => now()->utc()]);

        return ['id' => $project->public_id, 'revision' => $project->revision + 1];
    }
}
