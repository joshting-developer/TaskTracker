<?php

namespace App\Services;

use App\Data\WorkspaceContext;
use App\Repositories\IssueInboxRepository;

/** 沿用既有任務事件協調追蹤者、提及與寄信。 */
class IssueEventNotifications
{
    /**
     * 注入收件、提及與寄送政策協作者。
     *
     * @param  IssueInboxRepository  $inbox  收件資料存取
     * @param  IssueMentions  $mentions  提及解析器
     * @param  NotificationSettings  $settings  通知設定資料或政策
     * @param  IssueMailDelivery  $mail  寄送服務
     */
    public function __construct(private IssueInboxRepository $inbox, private IssueMentions $mentions, private NotificationSettings $settings, private IssueMailDelivery $mail) {}

    /**
     * 沿用任務事件產生收件人通知, 排除自己並去重。
     *
     * @param  WorkspaceContext  $context  可信工作空間身分
     * @param  array  $issue  任務資料或識別
     * @param  list<array{kind:string,subject:string,body:string}>  $events  既有任務事件
     * @param  string  $content  本次文字內容
     * @param  string  $before  更新截止時間
     * @param  list<string>  $autoUsers  自動追蹤成員公開識別碼
     * @return void
     */
    public function emit(WorkspaceContext $context, array $issue, array $events, string $content = '', string $before = '', array $autoUsers = []): void
    {
        $model = $this->inbox->eventIssue($context->workspaceId, $issue['id']);
        $members = $this->inbox->recipients($model);
        $actor = $this->inbox->member($context);
        $mentioned = array_values(array_diff($this->mentions->ids($content), $this->mentions->ids($before)));
        // 提及語法使用成員公開識別碼, 本產品以 User ID 識別成員。
        $autoUsers = array_unique([...$autoUsers, ...$mentioned]);
        $this->inbox->autoWatch($model, array_values(array_map(fn ($id) => $members[$id]->id,
            array_filter($autoUsers, fn ($id) => isset($members[$id])))));
        $watchers = $this->inbox->activeWatchers($model);
        $deliveries = [];
        foreach ($events as $event) {
            foreach ($members as $user => $member) {
                $reason = null;
                if ($user === ($issue['assignee'] ?? '')) {
                    $reason = 'assignee';
                } elseif (in_array($event['kind'], ['comment', 'status', 'status_important'], true) && $user === ($issue['createdBy'] ?? '')) {
                    $reason = 'reporter';
                } elseif (in_array($event['kind'], ['comment', 'status', 'status_important', 'epic'], true) && in_array($member->id, $watchers, true)) {
                    $reason = 'watcher';
                }
                if ($reason && $user !== $context->userId) {
                    $deliveries[$user] ??= [...$event, 'reason' => $reason];
                }
            }
        }
        foreach ($mentioned as $user) {
            if (isset($members[$user]) && $user !== $context->userId) {
                $deliveries[$user] = ['kind' => 'mention', 'subject' => '提及你', 'body' => $context->legacyIdentity()['user']['name'].'：'.$content, 'reason' => 'mention'];
            }
        }
        foreach ($deliveries as $user => $delivery) {
            if (! $this->settings->enabledKind($model->workspace_id, $model->project_id, $delivery['kind'])) {
                continue;
            }
            $id = $this->inbox->insertNotification($model, $members[$user], $actor->id, '['.$model->identifier.'] '.$delivery['subject'],
                $delivery['body']."\n".$model->title, $delivery['kind'], $delivery['reason']);
            $this->mail->enqueue($id);
        }
    }
}
