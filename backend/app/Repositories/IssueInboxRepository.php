<?php

namespace App\Repositories;

use App\Authorization\ProjectAccess;
use App\Authorization\WorkspacePermissions;
use App\Data\PersonalReadContext;
use App\Data\WorkspaceContext;
use App\Database\DatabaseTimes;
use App\Models\Issue;
use App\Models\Project;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** 以目前成員讀權限制收件匣與追蹤資料存取。 */
class IssueInboxRepository
{
    /**
     * 注入此用例所需的穩定協作者, 執行期身分由方法參數提供。
     *
     * @param  TodoReadRepository  $todos  紙條資料存取
     */
    public function __construct(private TodoReadRepository $todos) {}

    /**
     * 建立專案範圍的任務值物件, 供新增任務的提及候選查詢。
     *
     * @param  Project  $project  專案識別或範圍
     * @return Issue
     */
    public function projectIssue(Project $project): Issue
    {
        return new Issue(['project_id' => $project->id, 'workspace_id' => $project->workspace_id]);
    }

    /**
     * 合併任務與紙條通知投影, 在分頁前套用讀取範圍。
     *
     * @param  WorkspaceContext  $context  可信工作空間身分
     * @param  PersonalReadContext  $personal  personal
     * @param  string  $tab  通知分類
     * @return Builder
     */
    public function inboxQuery(WorkspaceContext $context, PersonalReadContext $personal, string $tab): Builder
    {
        $issues = $this->notifications($context)->selectRaw("'issue' as type, n.public_id as id, n.kind, n.reason, n.subject, actor_user.name as actor, i.identifier, i.public_id as issueId, p.public_id as projectId, NULL as todoId, n.read_at as readAt, n.created_at as createdAt");
        $todos = $this->todos->notifications($personal)
            ->when(! in_array('todo.read', $context->permissions, true), fn ($q) => $q->whereRaw('1=0'))
            ->selectRaw("'todo' as type, n.public_id as id, n.event as kind, NULL as reason, t.title as subject, n.actor, NULL as identifier, NULL as issueId, NULL as projectId, t.public_id as todoId, n.read_at as readAt, n.created_at as createdAt");
        $source = match ($tab) {
            'issues' => $issues,
            'todos' => $todos,
            default => $issues->unionAll($todos),
        };

        return DB::query()->fromSub($source, 'inbox');
    }

    /**
     * 僅更新目前成員可見且符合截止時間的紙條通知。
     *
     * @param  WorkspaceContext  $context  可信工作空間身分
     * @param  PersonalReadContext  $personal  personal
     * @param  ?array  $ids  通知識別碼集合
     * @param  ?string  $before  更新截止時間
     * @return int
     */
    public function markTodosRead(WorkspaceContext $context, PersonalReadContext $personal, ?array $ids, ?string $before): int
    {
        $query = $this->todos->notifications($personal)->whereNull('n.read_at')
            ->when($ids !== null, fn ($q) => $q->whereIn('n.public_id', $ids))
            ->when($before !== null, fn ($q) => $q->where('n.created_at', '<=', DatabaseTimes::store($before)))->select('n.id');

        return DB::table('todo_notifications')->whereIn('id', DB::query()->fromSub($query, 'visible_todos')->select('id'))->update(['read_at' => now()->utc()]);
    }

    /**
     * 查詢目前工作空間內仍有效的成員資格。
     *
     * @param  WorkspaceContext  $context  可信工作空間身分
     * @return object
     */
    public function member(WorkspaceContext $context): object
    {
        return DB::table('workspace_members as m')->join('workspaces as w', 'w.id', '=', 'm.workspace_id')
            ->where('w.public_id', $context->workspaceId)->where('m.user_id', $context->userId)->whereNull('m.disabled_at')
            ->first(['m.id', 'm.workspace_id']);
    }

    /**
     * 建立目前成員具有任務讀權的專案範圍。
     *
     * @param  WorkspaceContext  $context  可信工作空間身分
     * @return Builder
     */
    public function projects(WorkspaceContext $context): Builder
    {
        $roles = array_column(array_filter(ProjectAccess::roles(), fn ($role) => in_array('issue.read', $role['permissions'], true)), 'id');

        return DB::table('projects as p')->join('workspaces as w', 'w.id', '=', 'p.workspace_id')
            ->where('w.public_id', $context->workspaceId)
            ->when(! in_array('issue.readAny', $context->permissions, true), fn ($q) => $q->whereExists(fn ($q) => $q->selectRaw('1')
                ->from('project_members as pm')->join('workspace_members as m', 'm.id', '=', 'pm.member_id')
                ->whereColumn('pm.project_id', 'p.id')->whereColumn('pm.workspace_id', 'p.workspace_id')
                ->whereColumn('m.workspace_id', 'p.workspace_id')->where('m.user_id', $context->userId)
                ->whereNull('m.disabled_at')->whereNull('pm.removed_at')->whereIn('pm.role_id', $roles)))
            ->select('p.id');
    }

    /**
     * 以目前成員與專案讀權限制通知查詢。
     *
     * @param  WorkspaceContext  $context  可信工作空間身分
     * @return Builder
     */
    public function notifications(WorkspaceContext $context): Builder
    {
        $member = $this->member($context);

        return DB::table('issue_notifications as n')->join('issues as i', fn ($j) => $j->on('i.id', '=', 'n.issue_id')->on('i.workspace_id', '=', 'n.workspace_id')->on('i.project_id', '=', 'n.project_id'))
            ->join('projects as p', 'p.id', '=', 'n.project_id')
            ->leftJoin('workspace_members as actor', fn ($j) => $j->on('actor.id', '=', 'n.actor_member_id')->on('actor.workspace_id', '=', 'n.workspace_id'))
            ->leftJoin('users as actor_user', 'actor_user.id', '=', 'actor.user_id')
            ->where('n.workspace_id', $member->workspace_id)->where('n.recipient_id', $member->id)
            ->whereIn('n.project_id', $this->projects($context));
    }

    /**
     * 依目前成員讀權確認專案內的任務。
     *
     * @param  WorkspaceContext  $context  可信工作空間身分
     * @param  string  $project  專案識別或範圍
     * @param  string  $issue  任務資料或識別
     * @return ?Issue
     */
    public function issue(WorkspaceContext $context, string $project, string $issue): ?Issue
    {
        return Issue::whereIn('project_id', $this->projects($context))->where('public_id', $issue)
            ->whereHas('project', fn ($q) => $q->where('public_id', $project))->first(['id', 'workspace_id', 'project_id', 'public_id']);
    }

    /**
     * 讀取或切換目前成員的任務追蹤狀態。
     *
     * @param  Issue  $issue  任務資料或識別
     * @param  int  $member  成員內部識別碼
     * @return ?object
     */
    public function watch(Issue $issue, int $member): ?object
    {
        return DB::table('issue_watchers')->where('workspace_id', $issue->workspace_id)->where('issue_id', $issue->id)->where('member_id', $member)->first();
    }

    /**
     * 建立自動追蹤, 不覆蓋成員先前的手動取消。
     *
     * @param  Issue  $issue  任務資料或識別
     * @param  array  $members  成員集合
     * @return void
     */
    public function autoWatch(Issue $issue, array $members): void
    {
        foreach (array_unique($members) as $member) {
            DB::table('issue_watchers')->insertOrIgnore(['workspace_id' => $issue->workspace_id, 'project_id' => $issue->project_id,
                'issue_id' => $issue->id, 'member_id' => $member, 'source' => 'auto', 'created_at' => DatabaseTimes::store(now()->utc()->toISOString())]);
        }
    }

    /**
     * 保存明確的追蹤選擇並保留取消狀態。
     *
     * @param  Issue  $issue  任務資料或識別
     * @param  int  $member  成員內部識別碼
     * @param  bool  $watching  是否追蹤
     * @return void
     */
    public function setWatch(Issue $issue, int $member, bool $watching): void
    {
        DB::table('issue_watchers')->updateOrInsert(['workspace_id' => $issue->workspace_id, 'issue_id' => $issue->id, 'member_id' => $member],
            ['project_id' => $issue->project_id, 'source' => 'manual', 'unwatched_at' => $watching ? null : DatabaseTimes::store(now()->utc()->toISOString()), 'created_at' => DatabaseTimes::store(now()->utc()->toISOString())]);
    }

    /**
     * 批次讀取有效成員及專案權限, 篩出可收件對象。
     *
     * @param  Issue  $issue  任務資料或識別
     * @return array
     */
    public function recipients(Issue $issue): array
    {
        $rows = DB::table('workspace_members as m')->join('users as u', 'u.id', '=', 'm.user_id')
            ->leftJoin('project_members as pm', fn ($j) => $j->on('pm.member_id', '=', 'm.id')->on('pm.workspace_id', '=', 'm.workspace_id')->where('pm.project_id', $issue->project_id)->whereNull('pm.removed_at'))
            ->where('m.workspace_id', $issue->workspace_id)->whereNull('m.disabled_at')
            ->get(['m.id', 'm.user_id', 'm.role', 'u.name', 'u.email', 'pm.role_id']);
        $projectRoles = array_column(ProjectAccess::roles(), 'permissions', 'id');

        return $rows->filter(fn ($m) => in_array('issue.readAny', WorkspacePermissions::resolve($m->role), true)
            || in_array('issue.read', $projectRoles[$m->role_id] ?? [], true))->keyBy('user_id')->all();
    }

    /**
     * 列出尚未取消追蹤的成員識別碼。
     *
     * @param  Issue  $issue  任務資料或識別
     * @return array
     */
    public function activeWatchers(Issue $issue): array
    {
        return DB::table('issue_watchers')->where('workspace_id', $issue->workspace_id)->where('issue_id', $issue->id)->whereNull('unwatched_at')->pluck('member_id')->all();
    }

    /**
     * 在既有任務交易內新增一則收件通知。
     *
     * @param  Issue  $issue  任務資料或識別
     * @param  object  $recipient  recipient
     * @param  int  $actor  操作者識別碼
     * @param  string  $subject  通知主旨
     * @param  string  $body  通知內容
     * @param  string  $kind  通知類型
     * @param  string  $reason  收件原因
     * @return int
     */
    public function insertNotification(Issue $issue, object $recipient, int $actor, string $subject, string $body, string $kind, string $reason): int
    {
        return DB::table('issue_notifications')->insertGetId(['public_id' => (string) Str::uuid(), 'workspace_id' => $issue->workspace_id,
            'project_id' => $issue->project_id, 'issue_id' => $issue->id, 'recipient_id' => $recipient->id, 'actor_member_id' => $actor,
            'email' => $recipient->email, 'subject' => $subject, 'body' => $body, 'kind' => $kind, 'reason' => $reason,
            'read_at' => null, 'status' => 'preview', 'created_at' => DatabaseTimes::store(now()->utc()->toISOString())]);
    }

    /**
     * 依事件所屬工作空間載入任務。
     *
     * @param  string  $workspace  工作空間內部識別碼
     * @param  string  $id  資料識別碼
     * @return Issue
     */
    public function eventIssue(string $workspace, string $id): Issue
    {
        return Issue::whereHas('project.workspace', fn ($q) => $q->where('public_id', $workspace))->where('public_id', $id)->firstOrFail();
    }

    /**
     * 使用相同讀取資格限制任務通知的已讀更新。
     *
     * @param  WorkspaceContext  $context  可信工作空間身分
     * @param  ?array  $ids  通知識別碼集合
     * @param  ?string  $before  更新截止時間
     * @return int
     */
    public function markRead(WorkspaceContext $context, ?array $ids, ?string $before): int
    {
        $query = $this->notifications($context)->whereNull('n.read_at')
            ->when($ids !== null, fn ($q) => $q->whereIn('n.public_id', $ids))
            ->when($before !== null, fn ($q) => $q->where('n.created_at', '<=', DatabaseTimes::store($before)));
        // 避免聯結更新的引擎差異, 並維持與讀取相同的資格限制。
        $idsQuery = $query->select('n.id');

        return DB::table('issue_notifications')->whereIn('id', DB::query()->fromSub($idsQuery, 'visible_notices')->select('id'))
            ->update(['read_at' => DatabaseTimes::store(now()->utc()->toISOString())]);
    }
}
