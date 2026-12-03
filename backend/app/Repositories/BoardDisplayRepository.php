<?php

namespace App\Repositories;

use App\Domain\DomainError;
use App\Models\Board;
use App\Models\Issue;
use App\Models\Project;
use App\Queries\BoardIssueScope;
use Illuminate\Support\Facades\DB;

/** 看板顯示設定與完整收錄範圍的有界 WIP 聚合。 */
class BoardDisplayRepository
{
    /**
     * 注入與既有看板相同的收錄條件。
     *
     * @param  BoardIssueScope  $scope  既有看板收錄條件
     */
    public function __construct(private BoardIssueScope $scope) {}

    /**
     * 讀取單一看板設定, 舊看板提供相容預設。
     *
     * @param  Project  $project  已授權專案
     * @param  string  $board  看板範圍或識別碼
     * @return array
     */
    public function read(Project $project, string $board): array
    {
        $row = DB::table('board_display_settings')->where('workspace_id', $project->workspace_id)->where('project_id', $project->id)->where('board_key', $board)->first();

        return ['group' => $row->group_by ?? 'type', 'wipLimit' => (int) ($row->wip_limit ?? 0), 'revision' => (int) ($row->revision ?? 0)];
    }

    /**
     * 只保存顯示欄位, 不寫卡片／收錄或排序。
     *
     * @param  Project  $project  已授權專案
     * @param  string  $board  看板範圍或識別碼
     * @param  array  $input  已驗證輸入
     * @param  int  $revision  目前設定版本
     * @return array
     */
    public function save(Project $project, string $board, array $input, int $revision): array
    {
        DB::table('board_display_settings')->updateOrInsert(['workspace_id' => $project->workspace_id, 'project_id' => $project->id, 'board_key' => $board], ['group_by' => $input['group'], 'wip_limit' => $input['wipLimit'], 'revision' => $revision + 1]);

        return ['group' => $input['group'], 'wipLimit' => $input['wipLimit'], 'revision' => $revision + 1];
    }

    /**
     * 完整看板收錄先過濾後聚合, 不載入卡片內容或逐人查詢。
     *
     * @param  Project  $project  已授權專案
     * @param  ?Board  $board  看板範圍或識別碼
     * @return array
     */
    public function wip(Project $project, ?Board $board): array
    {
        $query = Issue::where('issues.workspace_id', $project->workspace_id)->where('issues.project_id', $project->id);
        if ($board) {
            $this->scope->apply($query, $board->id);
        }
        $rows = $query->join('project_statuses as s', 's.id', '=', 'issues.state_id')->leftJoin('workspace_members as m', 'm.id', '=', 'issues.assignee_id')->leftJoin('users as u', 'u.id', '=', 'm.user_id')->whereNotIn('s.code', ['open', 'closed'])->groupBy('m.user_id', 'u.name')->orderBy('m.user_id')->limit(101)->selectRaw("COALESCE(m.user_id, '') as member, u.name as member_name, COUNT(*) as total")->get();
        if ($rows->count() > 100) {
            DomainError::fail('CONFLICT', '看板負責人組超過一百組, 請先整理');
        }

        return $rows->map(fn ($row) => ['memberId' => $row->member, 'memberName' => $row->member_name ?? '', 'count' => (int) $row->total])->all();
    }
}
