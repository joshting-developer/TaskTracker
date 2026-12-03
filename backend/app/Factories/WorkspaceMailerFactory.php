<?php

namespace App\Factories;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Mail\Mailer;
use Illuminate\Mail\MailManager;

/**
 * 建立工作空間 SMTP 專用的 mailer；每次用自己的 MailManager, 不讀寫平台寄信設定, 測試替換全域 Mail 也不受影響。
 */
class WorkspaceMailerFactory
{
    /**
     * 注入應用程式容器, 只用來建立獨立的 MailManager。
     *
     * @param  Application  $app  應用程式容器
     */
    public function __construct(private Application $app) {}

    /**
     * 依傳入的 SMTP 設定建立 mailer。
     *
     * @param  array<string,mixed>  $config  mailer 設定（transport、host、port 等）
     * @return Mailer 尚未連線的 mailer
     */
    public function make(array $config): Mailer
    {
        return (new MailManager($this->app))->build($config);
    }
}
