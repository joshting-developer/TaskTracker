<?php

namespace App\Services;

use App\Authorization\ProjectAccess;
use App\Data\WorkspaceContext;
use App\Domain\DomainError;
use App\Domain\Fields;
use App\Domain\RecordRevision;
use App\Repositories\IssueChildrenRepository;
use App\Repositories\RecordStore;
use Illuminate\Support\Str;

/**
 * 管理任務、父子與雙向關聯，維持同交易歷史和通知預覽。
 */
class IssueService
{
    /**
     * 注入任務操作與通知協作者。
     *
     * @param  RecordStore  $store  store
     * @param  array  $workspaceSession  workspaceSession
     * @param  ProjectAccess  $access  access
     * @param  \Closure  $boards  boards
     * @param  IssueChildrenRepository  $children  children
     * @param  AttachmentService  $attachments  attachments
     * @param  IssueEventNotifications  $issueNotifications  issueNotifications
     */
    public function __construct(private RecordStore $store, private array $workspaceSession, private ProjectAccess $access, private \Closure $boards, private IssueChildrenRepository $children, private AttachmentService $attachments, private IssueEventNotifications $issueNotifications) {}

    /**
     * 取得目前UTC ISO時間供紀錄與歷史使用。
     *
     * @return string
     */
    private function now(): string
    {
        return now()->utc()->toISOString();
    }

    /**
     * 提早開工或提早完成時, 計畫開始日改成實際開始的台北今天；只在狀態離開「待規劃」或改變時套用, 網頁、PAT 與 GPT Plugin 共用。
     *
     * @param  array|null  $current  更新前的任務, 建立時為 null
     * @param  array  $input  合併後準備驗證的欄位
     * @return array 必要時調整 startDate 的欄位
     */
    private function startedEarly(?array $current, array $input): array
    {
        $state = (string) ($input['state'] ?? 'open');
        $changed = $current === null || $state !== ($current['state'] ?? 'open');
        $today = now('Asia/Taipei')->toDateString();
        if ($state !== 'open' && $changed && is_string($input['startDate'] ?? null) && $input['startDate'] !== '' && $input['startDate'] > $today) {
            $input['startDate'] = $today;
        }

        return $input;
    }

    /**
     * 產生不依賴用戶輸入的紀錄識別碼。
     *
     * @return string
     */
    private function id(): string
    {
        return (string) Str::uuid();
    }

    /**
     * 建立任務並同步編號、關聯、看板收錄與指派通知。
     *
     * @param  array  $input  此次操作的原始輸入欄位
     * @return array
     */
    public function createIssue(array $input): array
    {
        $project = $this->store->require('projects', $input['projectId'] ?? '');
        $fields = Fields::issue($this->startedEarly(null, $input), $project);
        $this->validateLinks($project, $fields);
        $issue = [
            'id' => $this->id(),
            'projectId' => $project['id'],
            'identifier' => $project['code'].'-'.$project['nextNumber'],
            ...$fields,
            // TT-314：記下建卡的人, 之後狀態調整要通知他。
            'createdBy' => $this->store->get('members', $this->workspaceSession['user']['id']) ? $this->workspaceSession['user']['id'] : '',
            'revision' => 1,
            'createdAt' => $this->now(),
            'updatedAt' => $this->now(),
            'comments' => [],
            'history' => [[
                'id' => $this->id(),
                'kind' => 'created',
                'actor' => $this->workspaceSession['user']['name'],
                'at' => $this->now(),
                'changes' => [],
            ]],
        ];
        $this->store->put('projects', $project['id'], [
            ...$project,
            'nextNumber' => $project['nextNumber'] + 1,
        ]);
        $this->store->put('issues', $issue['id'], $issue);
        $this->attachments->bindMarkdownReferences(new WorkspaceContext($this->workspaceSession), $project['id'], $issue['id'], $issue['description']);
        $this->syncRelations($issue, []);
        $boardIds = $input['boardIds'] ?? [];
        if (! is_array($boardIds) || ! array_is_list($boardIds) || count($boardIds) > 20) {
            DomainError::fail('INVALID_INPUT', '建卡最多同時收錄到20個看板');
        }
        $boardIds = array_map(fn ($id) => Fields::text($id, '看板', 100, true), $boardIds);
        if (count(array_unique($boardIds)) !== count($boardIds)) {
            DomainError::fail('INVALID_INPUT', '看板不可重複');
        }
        if (! empty($input['boardId']) && $input['boardId'] !== 'default') {
            $boardIds[] = Fields::text($input['boardId'], '看板', 100, true);
        }
        foreach (array_unique($boardIds) as $boardId) {
            if ($boardId === 'default') {
                DomainError::fail('INVALID_INPUT', 'Default自動包含所有卡片, 不需明確收錄');
            }
            ($this->boards)()->includeCreatedIssue($boardId, $issue);
        }
        $this->issueNotifications->emit(new WorkspaceContext($this->workspaceSession), $issue,
            [['kind' => 'assigned', 'subject' => '指派任務', 'body' => $this->workspaceSession['user']['name'].' 將任務指派給你']],
            $issue['description'], '', array_filter([$issue['createdBy'] ?? '', $issue['assignee']]));

        return $issue;
    }

    /**
     * 檢查父子層級、Epic、雙向關聯及負責人的有效性。
     *
     * @param  array  $project  目前專案內容與設定
     * @param  array  $fields  已選取或驗證的異動欄位
     * @param  ?array  $current  目前版本的原始紀錄
     * @return void
     */
    private function validateLinks(array $project, array &$fields, ?array $current = null): void
    {
        if (($fields['milestoneId'] ?? '') !== '' && ! $this->store->milestoneExists($project['id'], $fields['milestoneId'])) {
            DomainError::fail('NOT_FOUND', '找不到這個專案的里程碑');
        }
        $links = $this->store->issueLinks([$fields['parentIssueId'], $fields['epicId'], ...$fields['relatedIssueIds']], $current['id'] ?? '');
        $children = $current && $this->store->issueHasChildren($project['id'], $current['id']);
        if ($fields['parentIssueId']) {
            $parent = $links[$fields['parentIssueId']] ?? DomainError::fail('NOT_FOUND', '找不到這筆資料, 請重新載入');
            $isSameProject = $parent->projectId === $project['id'];
            $isExecutionPair = $parent->type !== 'epic' && $fields['type'] !== 'epic';
            $isSelfParent = $parent->id === ($current['id'] ?? null);
            $createsExtraLevel = ! empty($parent->parentIssueId) || $children;
            if (! $isSameProject || ! $isExecutionPair || $isSelfParent || $createsExtraLevel) {
                DomainError::fail('INVALID_INPUT', '子任務限同專案一層, 請選擇其他一般任務作為父任務');
            }
            if (($current['parentIssueId'] ?? '') === $fields['parentIssueId'] && $fields['epicId'] !== $parent->epicId) {
                DomainError::fail('INVALID_INPUT', '子任務所屬 Epic 隨父任務, 請從父任務調整');
            }
            $fields['epicId'] = $parent->epicId;
        }
        foreach ($fields['relatedIssueIds'] as $id) {
            $target = $links[$id] ?? DomainError::fail('NOT_FOUND', '找不到這筆資料, 請重新載入');
            if ($target->projectId !== $project['id'] || $id === ($current['id'] ?? null)) {
                DomainError::fail('INVALID_INPUT', '只能關聯同專案的其他任務');
            }
            if (! $target->alreadyRelated && $target->relatedCount >= 200) {
                DomainError::fail('INVALID_INPUT', '目標的關聯任務已達上限');
            }
        }
        if ($fields['epicId']) {
            if (! isset($links[$fields['epicId']])) {
                $links += $this->store->issueLinks([$fields['epicId']]);
            }
            $epic = $links[$fields['epicId']] ?? DomainError::fail('NOT_FOUND', '找不到這筆資料, 請重新載入');
            if ($epic->projectId !== $project['id'] || $epic->type !== 'epic' || $fields['type'] === 'epic' || $epic->id === ($current['id'] ?? null)) {
                DomainError::fail('INVALID_INPUT', 'Epic 必須是同專案的父項目, 不可巢狀或自我連結');
            }
        }
        if ($fields['assignee'] && $fields['assignee'] !== ($current['assignee'] ?? '') && ! $this->access->forUser($fields['assignee'])->can($project['id'], 'project.read')) {
            DomainError::fail('INVALID_INPUT', '負責人必須有目前專案的存取權');
        }
        if ($fields['type'] === 'epic' && $fields['estimateMinutes']) {
            DomainError::fail('INVALID_INPUT', 'Epic 的預估工時由子任務加總, 請在子任務填寫');
        }
        if (! $current) {
            return;
        }
        $epicChildren = $this->store->issueHasChildren($project['id'], $current['id'], epic: true);
        if ($fields['type'] === 'epic') {
            if ($children) {
                DomainError::fail('INVALID_INPUT', '請先移轉子任務, 再改成 Epic');
            }
            if ($current['type'] !== 'epic') {
                if ($this->store->issueHasActiveTime($project['id'], $current['id'])) {
                    DomainError::fail('INVALID_INPUT', '已有工時的任務不可改成 Epic');
                }
            }
            if ($fields['state'] !== $current['state'] && Fields::isClosed($fields)) {
                if ($this->store->issueHasChildren($project['id'], $current['id'], epic: true, unclosed: true)) {
                    DomainError::fail('INVALID_INPUT', '還有未結案子任務, 請先關閉後再關閉 Epic');
                }
            }
        } elseif ($epicChildren) {
            DomainError::fail('INVALID_INPUT', '請先移轉子任務, 再變更 Epic 類型');
        }
    }

    // 關聯是雙向資料, 所有端點在同一交易更新 revision／history
    /**
     * 在同一交易同步關聯兩端的版本與歷史。
     *
     * @param  array  $issue  目前任務內容
     * @param  array  $previous  異動前的關聯識別碼
     * @return void
     */
    private function syncRelations(array $issue, array $previous): void
    {
        foreach (array_unique([...$previous, ...$issue['relatedIssueIds']]) as $id) {
            $peer = $this->store->require('issues', $id);
            $ids = $peer['relatedIssueIds'] ?? [];
            $next = array_values(array_diff($ids, [$issue['id']]));
            if (in_array($id, $issue['relatedIssueIds'], true)) {
                $next[] = $issue['id'];
            }
            sort($next);
            if ($ids !== $next) {
                $this->writeIssue($peer, ['relatedIssueIds' => $next]);
            }
        }
    }

    /**
     * 只為實際變動的任務欄位增加版本與異動歷史。
     *
     * @param  array  $current  目前版本的原始紀錄
     * @param  array  $fields  已選取或驗證的異動欄位
     * @return array
     */
    private function writeIssue(array $current, array $fields): array
    {
        $changes = [];
        foreach ($fields as $field => $value) {
            $before = $current[$field] ?? ($field === 'relatedIssueIds' ? [] : '');
            if ($before !== $value) {
                $changes[] = [
                    'field' => $field,
                    'before' => $before,
                    'after' => $value,
                ];
            }
        }
        if (! $changes) {
            return $current;
        }
        $issue = [
            ...$current,
            ...$fields,
            'revision' => $current['revision'] + 1,
            'updatedAt' => $this->now(),
            'history' => [
                ...$current['history'],
                [
                    'id' => $this->id(),
                    'kind' => 'updated',
                    'actor' => $this->workspaceSession['user']['name'],
                    'at' => $this->now(),
                    'changes' => $changes,
                ],
            ],
        ];
        $this->store->put('issues', $issue['id'], $issue);

        return $issue;
    }

    /**
     * TT-250：依版本永久刪除卡片。有工時、Epic所屬卡或子任務時拒絕；關聯另一端與收錄看板在同一交易增加revision。
     *
     * @param  array  $input  id、projectId、expectedRevision與requestId
     * @return array{id:string,projectId:string,identifier:string,revision:int} 刪除前最後版本＋1，供重播回傳相同結果
     *
     * @throws DomainError 版本衝突或仍有不可刪除的關聯資料
     */
    public function deleteIssue(array $input): array
    {
        $issue = $this->store->require('issues', $input['id'] ?? '');
        if ($issue['projectId'] !== ($input['projectId'] ?? '')) {
            DomainError::fail('NOT_FOUND', '找不到這個專案內的任務');
        }
        RecordRevision::assertCurrent($issue, $input);
        if ($this->store->issueHasAttachments($issue['projectId'], $issue['id'])) {
            DomainError::fail('CONFLICT', '這張任務有附件歷史, 請改為關閉');
        }
        if ($this->store->issueHasAnyTime($issue['projectId'], $issue['id'])) {
            DomainError::fail('CONFLICT', '這張卡片已有工時紀錄，不能刪除；請改為關閉');
        }
        if ($this->store->issueHasChildren($issue['projectId'], $issue['id'], true) || $this->store->issueHasChildren($issue['projectId'], $issue['id'])) {
            DomainError::fail('CONFLICT', '請先移出所屬卡片或子任務，再刪除這張卡片');
        }
        foreach ($issue['relatedIssueIds'] ?? [] as $peerId) {
            $peer = $this->store->require('issues', $peerId);
            $this->writeIssue($peer, ['relatedIssueIds' => array_values(array_diff($peer['relatedIssueIds'] ?? [], [$issue['id']]))]);
        }
        foreach ($this->store->all('boards') as $board) {
            if ($board['projectId'] === $issue['projectId'] && in_array($issue['id'], $board['selectedIssueIds'] ?? [], true)) {
                $this->store->put('boards', $board['id'], [...$board, 'selectedIssueIds' => array_values(array_diff($board['selectedIssueIds'], [$issue['id']])),
                    'revision' => $board['revision'] + 1, 'updatedAt' => $this->now()]);
            }
        }
        $this->store->deleteIssue($issue['id'], ['actor' => $this->workspaceSession['user']['name'], 'at' => $this->now(),
            'issueId' => $issue['id'], 'identifier' => $issue['identifier'], 'title' => $issue['title']]);

        return ['id' => $issue['id'], 'projectId' => $issue['projectId'], 'identifier' => $issue['identifier'], 'revision' => $issue['revision'] + 1];
    }

    /**
     * 驗證版本及關聯後更新任務，必要時同步子項Epic與通知。
     *
     * @param  array  $input  此次操作的原始輸入欄位
     * @return array
     */
    public function updateIssue(array $input): array
    {
        $current = $this->store->require('issues', $input['id'] ?? '');
        RecordRevision::assertCurrent($current, $input);
        $project = $this->store->require('projects', $current['projectId']);
        $fields = Fields::issue($this->startedEarly($current, [...$current, ...$input]), $project);
        $this->validateLinks($project, $fields, $current);
        $issue = $this->writeIssue($current, $fields);
        if ($fields['description'] !== $current['description']) {
            $this->attachments->bindMarkdownReferences(new WorkspaceContext($this->workspaceSession), $project['id'], $issue['id'], $issue['description']);
        }
        if ($issue['revision'] === $current['revision']) {
            return $issue;
        }
        $this->syncRelations($issue, $current['relatedIssueIds'] ?? []);
        if ($issue['epicId'] !== $current['epicId']) {
            $this->syncChildrenEpic($issue);
        }
        $labels = array_column($project['statuses'] ?? Fields::STATES, 'label', 'id');
        $events = [];
        if ($issue['assignee'] !== $current['assignee']) {
            $events[] = ['kind' => 'assigned', 'subject' => '指派任務', 'body' => $this->workspaceSession['user']['name'].' 將任務指派給你'];
        }
        if ($issue['state'] !== $current['state']) {
            $events[] = ['kind' => in_array($issue['state'], ['closed', 'review'], true) ? 'status_important' : 'status',
                'subject' => in_array($issue['state'], ['closed', 'review'], true) ? ($labels[$issue['state']] ?? $issue['state']) : '狀態調整', 'body' => $this->workspaceSession['user']['name'].' 將狀態從 '.($labels[$current['state']] ?? $current['state']).' 改成 '.($labels[$issue['state']] ?? $issue['state'])];
        }
        $this->issueNotifications->emit(new WorkspaceContext($this->workspaceSession), $issue, $events,
            $issue['description'], $current['description'], array_filter([$issue['assignee']]));
        if ($issue['epicId']) {
            $parent = $this->store->require('issues', $issue['epicId']);
            if (Fields::isClosed($parent) && ! Fields::isClosed($issue)) {
                $this->issueNotifications->emit(new WorkspaceContext($this->workspaceSession), $parent,
                    [['kind' => 'epic', 'subject' => 'Epic 需要重新確認', 'body' => $this->workspaceSession['user']['name'].' 更新了未結案子任務 '.$issue['identifier']]]);
            }
        }

        return $issue;
    }

    /**
     * 只為實際換Epic的子卡追加版本與歷史, 不載舊活動
     *
     * @param  array  $issue  已更新且授權的父任務
     * @return void
     */
    private function syncChildrenEpic(array $issue): void
    {
        $scope = $this->children->scope($this->workspaceSession['workspace']['id'], $issue['projectId'], $issue['id'], $issue['epicId']);
        foreach ($this->children->batches($scope) as $rows) {
            $changes = [];
            $at = $this->now();
            foreach ($rows as $row) {
                $before = $row->epic_public_id ?? '';
                if ($before === $issue['epicId']) {
                    continue;
                }
                $changes[] = ['id' => (int) $row->id, 'revision' => (int) $row->revision, 'position' => (int) $row->history_position,
                    'event' => ['id' => $this->id(), 'kind' => 'updated', 'actor' => $this->workspaceSession['user']['name'], 'at' => $at,
                        'changes' => [['field' => 'epicId', 'before' => $before, 'after' => $issue['epicId']]]]];
            }
            if ($this->children->apply($scope, $changes, $at) !== count($changes)) {
                DomainError::fail('CONFLICT', '子任務版本已更新, 請重新載入');
            }
        }
    }

    /**
     * 驗證任務版本後新增留言並通知負責人。
     *
     * @param  array  $input  此次操作的原始輸入欄位
     * @return array
     */
    public function addComment(array $input): array
    {
        $current = $this->store->require('issues', $input['id'] ?? '');
        RecordRevision::assertCurrent($current, $input);
        $comment = [
            'id' => $this->id(),
            'content' => Fields::markdown($input['content'] ?? null, '留言', 2000, true),
            'author' => $this->workspaceSession['user']['name'],
            'authorMemberId' => $this->workspaceSession['user']['id'],
            'createdAt' => $this->now(),
        ];
        $issue = [
            ...$current,
            'revision' => $current['revision'] + 1,
            'updatedAt' => $this->now(),
            'comments' => [...$current['comments'], $comment],
        ];
        $this->store->put('issues', $issue['id'], $issue);
        $this->attachments->bindMarkdownReferences(new WorkspaceContext($this->workspaceSession), $issue['projectId'], $issue['id'], $comment['content']);
        $this->issueNotifications->emit(new WorkspaceContext($this->workspaceSession), $issue,
            [['kind' => 'comment', 'subject' => '新留言', 'body' => $comment['author'].'：'.$comment['content']]],
            $comment['content'], '', [$this->workspaceSession['user']['id']]);

        return $issue;
    }
}
