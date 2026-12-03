<?php

namespace App\Repositories;

use App\Models\WorkspaceMailSetting;
use Illuminate\Support\Facades\DB;

/** 保存租戶通知設定及可去重的寄信狀態。 */
class NotificationSettingsRepository
{
    /**
     * 讀取工作空間郵件設定, 尚未設定時提供預設值。
     *
     * @param  int  $workspace  工作空間內部識別碼
     * @return WorkspaceMailSetting
     */
    public function mail(int $workspace): WorkspaceMailSetting
    {
        return WorkspaceMailSetting::firstOrNew(['workspace_id' => $workspace], ['host' => '', 'port' => 587, 'encryption' => 'tls',
            'username' => '', 'from_address' => '', 'from_name' => '', 'enabled' => false, 'revision' => 0,
            'email_events' => ['assigned', 'mention', 'status_important']]);
    }

    /**
     * 保存目前設定並更新版本與操作者。
     *
     * @param  WorkspaceMailSetting  $setting  郵件設定
     * @param  int  $actor  操作者識別碼
     * @return void
     */
    public function save(WorkspaceMailSetting $setting, int $actor): void
    {
        $setting->revision = (int) $setting->revision + 1;
        $setting->updated_by_member_id = $actor;
        $setting->updated_at = now()->utc();
        $setting->save();
    }

    /**
     * 讀取專案通知設定, 寫入時核對權限及版本。
     *
     * @param  int  $workspace  工作空間內部識別碼
     * @param  int  $project  專案識別或範圍
     * @return array
     */
    public function project(int $workspace, int $project): array
    {
        $row = DB::table('project_notification_settings')->where('workspace_id', $workspace)->where('project_id', $project)->first();

        return ['disabledKinds' => $row ? json_decode($row->disabled_kinds, true) : [], 'revision' => $row ? (int) $row->revision : 0];
    }

    /**
     * 保存專案通知設定並增加版本。
     *
     * @param  int  $workspace  工作空間內部識別碼
     * @param  int  $project  專案識別或範圍
     * @param  array  $disabled  停用的通知類型
     * @param  int  $revision  預期版本
     * @return array
     */
    public function saveProject(int $workspace, int $project, array $disabled, int $revision): array
    {
        DB::table('project_notification_settings')->updateOrInsert(['workspace_id' => $workspace, 'project_id' => $project],
            ['disabled_kinds' => json_encode($disabled), 'revision' => $revision + 1]);

        return $this->project($workspace, $project);
    }

    /**
     * 讀取寄送所需的通知與租戶識別資訊。
     *
     * @param  int  $id  資料識別碼
     * @return ?object
     */
    public function notification(int $id): ?object
    {
        return DB::table('issue_notifications as n')->join('workspace_members as m', 'm.id', '=', 'n.recipient_id')
            ->join('projects as p', 'p.id', '=', 'n.project_id')->join('workspaces as w', 'w.id', '=', 'n.workspace_id')->join('issues as i', 'i.id', '=', 'n.issue_id')
            ->where('n.id', $id)->first(['n.*', 'm.user_id', 'w.public_id as workspace_public_id', 'i.public_id as issue_public_id', 'p.public_id as project_public_id']);
    }

    /**
     * 以唯一通知識別碼建立待寄紀錄, 避免重複排程。
     *
     * @param  int  $workspace  工作空間內部識別碼
     * @param  int  $notice  通知識別或資料
     * @return bool
     */
    public function queue(int $workspace, int $notice): bool
    {
        return (bool) DB::table('issue_mail_deliveries')->insertOrIgnore(['workspace_id' => $workspace,
            'issue_notification_id' => $notice, 'status' => 'queued', 'updated_at' => now()->utc()]);
    }

    /**
     * 僅從預期狀態轉移並同步通知紀錄。
     *
     * @param  int  $notice  通知識別或資料
     * @param  string  $from  預期原狀態
     * @param  string  $to  目標狀態
     * @param  ?string  $error  失敗原因
     * @return bool
     */
    public function state(int $notice, string $from, string $to, ?string $error = null): bool
    {
        $changed = DB::table('issue_mail_deliveries')->where('issue_notification_id', $notice)->where('status', $from)
            ->update(['status' => $to, 'error_code' => $error, 'updated_at' => now()->utc()]);
        if ($changed) {
            DB::table('issue_notifications')->where('id', $notice)->update(['status' => $to]);
        }

        return (bool) $changed;
    }

    /**
     * 確認通知目前仍等待寄送。
     *
     * @param  int  $notice  通知識別或資料
     * @return bool
     */
    public function queued(int $notice): bool
    {
        return DB::table('issue_mail_deliveries')->where('issue_notification_id', $notice)->where('status', 'queued')->exists();
    }

    /**
     * 同步站內通知的寄送狀態。
     *
     * @param  int  $notice  通知識別或資料
     * @param  string  $status  status
     * @return void
     */
    public function noticeStatus(int $notice, string $status): void
    {
        DB::table('issue_notifications')->where('id', $notice)->update(['status' => $status]);
    }
}
