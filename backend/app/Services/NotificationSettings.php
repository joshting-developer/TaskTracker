<?php

namespace App\Services;

use App\Authorization\WorkspacePermissions;
use App\Data\WorkspaceContext;
use App\Domain\DomainError;
use App\Models\WorkspaceMailSetting;
use App\Repositories\IssueInboxRepository;
use App\Repositories\NotificationSettingsRepository;
use Illuminate\Contracts\Config\Repository;

/** 驗證工作空間郵件及專案通知政策。 */
class NotificationSettings
{
    public const KINDS = ['assigned', 'comment', 'status', 'status_important', 'epic', 'mention'];

    /**
     * 專案設定重播前重驗可寫資格, 封存時不回傳舊成功結果。
     *
     * @param  WorkspaceContext  $context  交易內重驗身分
     * @param  string  $project  已授權專案
     * @return void
     */
    public function projectWriteAccess(WorkspaceContext $context, string $project): void
    {
        $this->projects->require($context, $project, 'project.update');
    }

    /**
     * 注入此用例所需的穩定協作者, 執行期身分由方法參數提供。
     *
     * @param  NotificationSettingsRepository  $settings  通知設定資料或政策
     * @param  IssueInboxRepository  $inbox  收件資料存取
     * @param  ProjectReadService  $projects  專案授權服務
     * @param  WorkspaceSmtp  $smtp  獨立 SMTP 傳輸
     * @param  Repository  $config  執行環境設定
     */
    public function __construct(private NotificationSettingsRepository $settings, private IssueInboxRepository $inbox,
        private ProjectReadService $projects, private WorkspaceSmtp $smtp, private Repository $config) {}

    /**
     * 驗證目前成員具有工作空間郵件管理權限。
     *
     * @param  WorkspaceContext  $context  可信工作空間身分
     * @return object
     */
    public function authorized(WorkspaceContext $context): object
    {
        WorkspacePermissions::authorize($context->legacyIdentity(), 'workspace.mail.manage');

        return $this->inbox->member($context);
    }

    /**
     * 計算連線設定的驗證指紋, 不回傳密碼。
     *
     * @param  WorkspaceMailSetting  $setting  郵件設定
     * @return string
     */
    public function fingerprint(WorkspaceMailSetting $setting): string
    {
        return hash_hmac('sha256', json_encode([$setting->host, (int) $setting->port, $setting->encryption,
            $setting->username, $setting->password], JSON_THROW_ON_ERROR), config('app.key'));
    }

    /**
     * 輸出不含密碼的郵件設定與驗證狀態。
     *
     * @param  WorkspaceMailSetting  $setting  郵件設定
     * @return array
     */
    public function view(WorkspaceMailSetting $setting): array
    {
        return ['host' => $setting->host, 'port' => (int) $setting->port, 'encryption' => $setting->encryption,
            'username' => $setting->username, 'fromAddress' => $setting->from_address, 'fromName' => $setting->from_name,
            'passwordSet' => $setting->password !== null && $setting->password !== '', 'enabled' => (bool) $setting->enabled,
            'emailEvents' => $setting->email_events, 'revision' => (int) $setting->revision,
            'verified' => $setting->verified_at !== null && hash_equals($setting->verified_fingerprint ?? '', $this->fingerprint($setting))];
    }

    /**
     * 讀取工作空間郵件設定, 尚未設定時提供預設值。
     *
     * @param  WorkspaceContext  $context  可信工作空間身分
     * @return array
     */
    public function mail(WorkspaceContext $context): array
    {
        return $this->view($this->settings->mail($this->authorized($context)->workspace_id));
    }

    /**
     * 驗證版本及連線證明後測試或保存郵件設定。
     *
     * @param  WorkspaceContext  $context  可信工作空間身分
     * @param  array  $input  已驗證輸入
     * @param  bool  $test  是否只測試連線
     * @return array
     */
    public function saveMail(WorkspaceContext $context, array $input, bool $test): array
    {
        $actor = $this->authorized($context);
        $setting = $this->settings->mail($actor->workspace_id);
        if ((int) $setting->revision !== $input['expectedRevision']) {
            DomainError::fail('REVISION_CONFLICT', '設定已更新, 請重新載入');
        }
        $draft = clone $setting;
        $draft->fill(['host' => $input['host'], 'port' => $input['port'], 'encryption' => $input['encryption'],
            'username' => $input['username'] ?? '', 'from_address' => $input['fromAddress'], 'from_name' => $input['fromName'] ?? '']);
        if (array_key_exists('password', $input)) {
            $draft->password = $input['password'];
        }
        if ($draft->encryption === 'none' && ! in_array($this->config->get('app.env'), ['local', 'testing'], true)) {
            DomainError::fail('INVALID_INPUT', 'SMTP需要TLS加密');
        }
        if ($test) {
            try {
                $this->smtp->test($draft);
            } catch (\Throwable) {
                DomainError::fail('INVALID_INPUT', 'SMTP連線或驗證失敗');
            }
            // 只保存草稿的連線證明, 不保存尚未儲存的密碼。
            $setting->verified_at = now()->utc();
            $setting->verified_fingerprint = $this->fingerprint($draft);
            $setting->enabled = false;
            $this->settings->save($setting, $actor->id);

            return [...$this->view($setting), 'tested' => true];
        }
        $matches = $draft->verified_at !== null && hash_equals($draft->verified_fingerprint ?? '', $this->fingerprint($draft));
        if (($input['enabled'] ?? false) && ! $matches && ! ($setting->enabled && $this->fingerprint($setting) !== $this->fingerprint($draft))) {
            DomainError::fail('MAIL_NOT_VERIFIED', '請先成功測試SMTP連線');
        }
        $draft->enabled = $matches && ($input['enabled'] ?? false);
        $draft->email_events = $input['emailEvents'] ?? ['assigned', 'mention', 'status_important'];
        $this->settings->save($draft, $actor->id);

        return $this->view($draft);
    }

    /**
     * 讀取專案通知設定, 寫入時核對權限及版本。
     *
     * @param  WorkspaceContext  $context  可信工作空間身分
     * @param  string  $project  專案識別或範圍
     * @param  ?array  $input  已驗證輸入
     * @return array
     */
    public function project(WorkspaceContext $context, string $project, ?array $input = null): array
    {
        $access = $this->projects->authorized($context, $project, 'project.update', $input === null);
        $model = $access->project;
        $current = $this->settings->project($model->workspace_id, $model->id);
        if ($input === null) {
            return $current;
        }
        if ($current['revision'] !== $input['expectedRevision']) {
            DomainError::fail('REVISION_CONFLICT', '設定已更新, 請重新載入');
        }
        $disabled = $input['disabledKinds'];
        sort($disabled);
        $old = $current['disabledKinds'];
        sort($old);

        return $disabled === $old ? $current : $this->settings->saveProject($model->workspace_id, $model->id, $disabled, $current['revision']);
    }

    /**
     * 判斷專案是否允許產生指定類型的通知。
     *
     * @param  int  $workspace  工作空間內部識別碼
     * @param  int  $project  專案識別或範圍
     * @param  string  $kind  通知類型
     * @return bool
     */
    public function enabledKind(int $workspace, int $project, string $kind): bool
    {
        return ! in_array($kind, $this->settings->project($workspace, $project)['disabledKinds'], true);
    }
}
