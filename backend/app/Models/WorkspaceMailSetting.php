<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** 保存加密的工作空間 SMTP 設定。 */
class WorkspaceMailSetting extends Model
{
    protected $primaryKey = 'workspace_id';

    // 主鍵就是工作空間ID, 不是自動編號；否則第一次寫入後主鍵會被換掉, 之後的更新對不到資料。
    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    protected $hidden = ['password', 'verified_fingerprint'];

    /**
     * 定義設定欄位的型別與加密轉換。
     *
     * @return array
     */
    protected function casts(): array
    {
        return ['password' => 'encrypted', 'enabled' => 'boolean', 'email_events' => 'array'];
    }
}
