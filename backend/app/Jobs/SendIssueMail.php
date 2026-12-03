<?php

namespace App\Jobs;

use App\Services\IssueMailDelivery;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** 僅序列化通知識別碼, 由佇列注入寄送服務。 */
class SendIssueMail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    /**
     * 注入此用例所需的穩定協作者, 執行期身分由方法參數提供。
     *
     * @param  int  $id  資料識別碼
     */
    public function __construct(public int $id) {}

    /**
     * 提供連線失敗的佇列重試間隔。
     *
     * @return array
     */
    public function backoff(): array
    {
        return [30, 120];
    }

    /**
     * 由佇列注入寄送服務並處理指定通知。
     *
     * @param  IssueMailDelivery  $mail  寄送服務
     * @return void
     */
    public function handle(IssueMailDelivery $mail): void
    {
        $mail->deliver($this->id);
    }

    /**
     * 將重試耗盡的連線失敗記入寄送狀態。
     *
     * @param  ?\Throwable  $error  失敗原因
     * @return void
     */
    public function failed(?\Throwable $error): void
    {
        app(IssueMailDelivery::class)->failed($this->id);
    }
}
