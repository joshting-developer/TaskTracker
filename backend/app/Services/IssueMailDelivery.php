<?php

namespace App\Services;

use App\Jobs\SendIssueMail;
use App\Mail\TransactionalMessage;
use App\Repositories\IssueInboxRepository;
use App\Repositories\NotificationSettingsRepository;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** 協調交易後寄信與寄送前資格重驗。 */
class IssueMailDelivery
{
    /**
     * 注入此用例所需的穩定協作者, 執行期身分由方法參數提供。
     *
     * @param  NotificationSettingsRepository  $settings  通知設定資料或政策
     * @param  IssueInboxRepository  $inbox  收件資料存取
     * @param  NotificationSettings  $policy  通知資格政策
     * @param  WorkspaceSmtp  $smtp  獨立 SMTP 傳輸
     * @param  Dispatcher  $bus  背景工作派送器
     */
    public function __construct(private NotificationSettingsRepository $settings, private IssueInboxRepository $inbox,
        private NotificationSettings $policy, private WorkspaceSmtp $smtp, private Dispatcher $bus) {}

    /**
     * 寄送前重新確認郵件設定、事件開關與收件資格。
     *
     * @param  object  $notice  通知識別或資料
     * @return ?array
     */
    private function eligible(object $notice): ?array
    {
        $setting = $this->settings->mail($notice->workspace_id);
        if (! $setting->enabled || ! $setting->verified_at || ! hash_equals($setting->verified_fingerprint ?? '', $this->policy->fingerprint($setting))
            || ! in_array($notice->kind, $setting->email_events, true)
            || ! $this->policy->enabledKind($notice->workspace_id, $notice->project_id, $notice->kind)) {
            return null;
        }
        $issue = $this->inbox->eventIssue($notice->workspace_public_id, $notice->issue_public_id);
        $recipient = $this->inbox->recipients($issue)[$notice->user_id] ?? null;

        return $recipient && $recipient->email !== '' ? [$setting, $recipient] : null;
    }

    /**
     * 建立去重寄信紀錄, 交易提交後交給背景佇列。
     *
     * @param  int  $id  資料識別碼
     * @return void
     */
    public function enqueue(int $id): void
    {
        $notice = $this->settings->notification($id);
        if (! $notice || ! $this->eligible($notice)) {
            $this->settings->noticeStatus($id, 'in_app');

            return;
        }
        if (! $this->settings->queue($notice->workspace_id, $id)) {
            return;
        }
        $this->settings->noticeStatus($id, 'queued');
        DB::afterCommit(function () use ($id) {
            try {
                if (in_array(config('delivery.connection'), ['sync', 'null', null], true)) {
                    throw new RuntimeException('ASYNC_QUEUE_REQUIRED');
                }
                $this->bus->dispatch((new SendIssueMail($id))->onConnection(config('delivery.connection'))->onQueue(config('delivery.queue')));
            } catch (\Throwable) {
                $this->settings->state($id, 'queued', 'failed', 'QUEUE_UNAVAILABLE');
            }
        });
    }

    /**
     * 重新檢查資格後寄信, 不重送投遞結果不明的信件。
     *
     * @param  int  $id  資料識別碼
     * @return void
     */
    public function deliver(int $id): void
    {
        if (! $this->settings->queued($id)) {
            return;
        }
        $notice = $this->settings->notification($id);
        if (! $notice) {
            return;
        }
        $eligible = $this->eligible($notice);
        if (! $eligible) {
            $this->settings->state($id, 'queued', 'skipped');

            return;
        }
        [$setting, $recipient] = $eligible;
        // 預先連線不提交 DATA, 只有此階段失敗可以安全重試。
        try {
            $mailer = $this->smtp->mailer($setting);
            $mailer->getSymfonyTransport()->start();
        } catch (\Throwable) {
            throw new RuntimeException('SMTP_CONNECTION_FAILED');
        }
        if (! $this->eligible($notice)) {
            $mailer->getSymfonyTransport()->stop();
            $this->settings->state($id, 'queued', 'skipped');

            return;
        }
        if (! $this->settings->state($id, 'queued', 'sending')) {
            $mailer->getSymfonyTransport()->stop();

            return;
        }
        try {
            $url = rtrim(config('app.url'), '/').'/'.'#/projects/'.$notice->project_public_id.'/issues/'.$notice->issue_public_id;
            $message = (new TransactionalMessage($notice->subject, mb_substr($notice->body, 0, 500)."\n".$url))
                ->from($setting->from_address, $setting->from_name)->to($recipient->email);
            $mailer->send($message);
            $this->settings->state($id, 'sending', 'sent');
        } catch (\Throwable) {
            // SMTP 確認結果可能不明, 此時不再送出同一封信。
            $this->settings->state($id, 'sending', 'failed', 'SMTP_DELIVERY_UNCERTAIN');
        } finally {
            try {
                $mailer->getSymfonyTransport()->stop();
            } catch (\Throwable) {
            }
        }
    }

    /**
     * 將重試耗盡的連線失敗記入寄送狀態。
     *
     * @param  int  $id  資料識別碼
     * @return void
     */
    public function failed(int $id): void
    {
        $this->settings->state($id, 'queued', 'failed', 'SMTP_CONNECTION_FAILED');
    }
}
