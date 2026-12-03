<?php

namespace App\Services;

use App\Data\PersonalReadContext;
use App\Data\WorkspaceContext;
use App\Database\DatabaseTimes;
use App\Domain\ArchivedProjects;
use App\Domain\DomainError;
use App\Models\Issue;
use App\Repositories\IssueInboxRepository;
use App\Repositories\TodoReadRepository;
use Illuminate\Database\Query\Builder;

/** 依目前權限建立統一收件匣查詢。 */
class IssueInbox
{
    /**
     * 追蹤寫入在 receipt 重播前檢查專案封存, 不要求讀者具有改卡權。
     *
     * @param  WorkspaceContext  $context  交易內重驗身分
     * @param  string  $project  已授權專案
     * @param  string  $issue  任務公開識別碼
     * @return Issue
     */
    public function watchAccess(WorkspaceContext $context, string $project, string $issue): Issue
    {
        $model = $this->projects->require($context, $project, 'issue.read');
        if ($model->archived_at) {
            ArchivedProjects::reject();
        }

        return $this->issue($context, $project, $issue);
    }

    /**
     * 注入此用例所需的穩定協作者, 執行期身分由方法參數提供。
     *
     * @param  IssueInboxRepository  $inbox  收件資料存取
     * @param  TodoReadRepository  $todos  紙條資料存取
     * @param  ProjectReadService  $projects  專案授權服務
     */
    public function __construct(private IssueInboxRepository $inbox, private TodoReadRepository $todos, private ProjectReadService $projects) {}

    /**
     * 依目前成員讀權確認專案內的任務。
     *
     * @param  WorkspaceContext  $context  可信工作空間身分
     * @param  string  $project  專案識別或範圍
     * @param  string  $issue  任務資料或識別
     * @return Issue
     */
    public function issue(WorkspaceContext $context, string $project, string $issue): Issue
    {
        return $this->inbox->issue($context, $project, $issue) ?? DomainError::fail('NOT_FOUND', '找不到這個專案內的任務');
    }

    /**
     * 建立目前成員的個人讀取範圍。
     *
     * @param  WorkspaceContext  $context  可信工作空間身分
     * @return PersonalReadContext
     */
    private function personal(WorkspaceContext $context): PersonalReadContext
    {
        $member = $this->inbox->member($context);

        return new PersonalReadContext($member->workspace_id, $member->id, $context->userId);
    }

    /**
     * 依目前權限建立統一收件匣查詢。
     *
     * @param  WorkspaceContext  $context  可信工作空間身分
     * @param  string  $tab  通知分類
     * @return Builder
     */
    private function query(WorkspaceContext $context, string $tab): Builder
    {
        return $this->inbox->inboxQuery($context, $this->personal($context), $tab);
    }

    /**
     * 依分頁與未讀條件列出目前可見通知。
     *
     * @param  WorkspaceContext  $context  可信工作空間身分
     * @param  string  $tab  通知分類
     * @param  bool  $unread  僅列未讀
     * @param  int  $page  頁碼
     * @param  int  $perPage  每頁筆數
     * @return array
     */
    public function page(WorkspaceContext $context, string $tab, bool $unread, int $page, int $perPage): array
    {
        $result = $this->query($context, $tab)->when($unread, fn ($q) => $q->whereNull('readAt'))
            ->orderByDesc('createdAt')->orderBy('id')->paginate($perPage, ['*'], 'page', $page);
        $items = array_map(fn ($row) => [...(array) $row, 'readAt' => DatabaseTimes::public($row->readAt), 'createdAt' => DatabaseTimes::public($row->createdAt)], $result->items());

        return ['items' => $items, 'page' => $result->currentPage(), 'perPage' => $perPage, 'lastPage' => $result->lastPage(), 'total' => $result->total(), 'loadedAt' => now()->utc()->toISOString()];
    }

    /**
     * 統計目前仍具讀權的任務與紙條未讀數。
     *
     * @param  WorkspaceContext  $context  可信工作空間身分
     * @return array
     */
    public function unread(WorkspaceContext $context): array
    {
        $issues = $this->inbox->notifications($context)->whereNull('n.read_at')->count();
        $todos = in_array('todo.read', $context->permissions, true) ? $this->todos->unread($this->personal($context)) : 0;

        return ['issues' => $issues, 'todos' => $todos, 'total' => $issues + $todos];
    }

    /**
     * 將目前可見範圍內符合條件的通知標記已讀。
     *
     * @param  WorkspaceContext  $context  可信工作空間身分
     * @param  string  $tab  通知分類
     * @param  ?array  $ids  通知識別碼集合
     * @param  ?string  $before  更新截止時間
     * @return array
     */
    public function read(WorkspaceContext $context, string $tab, ?array $ids, ?string $before): array
    {
        $updated = $tab === 'todos' ? 0 : $this->inbox->markRead($context, $ids, $before);
        if ($tab !== 'issues' && in_array('todo.read', $context->permissions, true)) {
            $updated += $this->inbox->markTodosRead($context, $this->personal($context), $ids, $before);
        }

        return ['updated' => $updated];
    }

    /**
     * 讀取或切換目前成員的任務追蹤狀態。
     *
     * @param  WorkspaceContext  $context  可信工作空間身分
     * @param  string  $project  專案識別或範圍
     * @param  string  $issue  任務資料或識別
     * @param  ?bool  $watching  是否追蹤
     * @return array
     */
    public function watch(WorkspaceContext $context, string $project, string $issue, ?bool $watching = null): array
    {
        $model = $this->issue($context, $project, $issue);
        $member = $this->inbox->member($context);
        if ($watching !== null) {
            $projectModel = $this->projects->require($context, $project, 'issue.read');
            if ($projectModel->archived_at) {
                ArchivedProjects::reject();
            }
            $this->inbox->setWatch($model, $member->id, $watching);
        }
        $watch = $this->inbox->watch($model, $member->id);
        $active = $this->inbox->activeWatchers($model);
        $members = $this->inbox->recipients($model);

        return ['watching' => $watch !== null && $watch->unwatched_at === null, 'source' => $watch->source ?? null,
            'watchers' => array_values(array_map(fn ($m) => ['id' => $m->user_id, 'name' => $m->name], array_filter($members, fn ($m) => in_array($m->id, $active, true))))];
    }

    /**
     * 列出具有任務讀權且符合搜尋的提及候選人。
     *
     * @param  WorkspaceContext  $context  可信工作空間身分
     * @param  string  $project  專案識別或範圍
     * @param  string  $issue  任務資料或識別
     * @param  string  $search  候選人搜尋文字
     * @return array
     */
    public function candidates(WorkspaceContext $context, string $project, string $issue, string $search): array
    {
        if ($issue === '') {
            $access = $this->projects->authorized($context, $project, 'issue.read');
            $model = $this->inbox->projectIssue($access->project);
        } else {
            $model = $this->issue($context, $project, $issue);
        }
        $members = $this->inbox->recipients($model);

        return array_values(array_slice(array_map(fn ($m) => ['id' => $m->user_id, 'name' => $m->name, 'email' => $m->email],
            array_filter($members, fn ($m) => $search === '' || str_contains(mb_strtolower($m->name.' '.$m->email), mb_strtolower($search)))), 0, 20));
    }
}
