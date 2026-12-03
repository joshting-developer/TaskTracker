<?php

namespace App\Http\Controllers\Queries;

use App\Data\WorkspaceContext;
use App\Domain\DomainError;
use App\Factories\RecordStoreFactory;
use App\Http\Controllers\Controller;
use App\Http\Requests\NotificationSettingsRequest;
use App\Http\Resources\ApiResponse;
use App\Http\WorkspaceTransaction;
use App\Services\NotificationSettings;
use App\Services\RequestReplay;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/** 處理通知設定 HTTP 輸入, 重播前重新驗證權限。 */
class NotificationSettingsController extends Controller
{
    /**
     * 注入此用例所需的穩定協作者, 執行期身分由方法參數提供。
     *
     * @param  WorkspaceTransaction  $workspace  工作空間交易邊界
     * @param  NotificationSettings  $settings  通知設定資料或政策
     * @param  RequestReplay  $replay  replay
     * @param  RecordStoreFactory  $stores  stores
     */
    public function __construct(private WorkspaceTransaction $workspace, private NotificationSettings $settings, private RequestReplay $replay, private RecordStoreFactory $stores) {}

    /**
     * 讀取工作空間郵件設定, 尚未設定時提供預設值。
     *
     * @param  Request  $r  HTTP 請求
     * @return ApiResponse
     */
    public function mail(Request $r): ApiResponse
    {
        return new ApiResponse($this->workspace->read($r, fn (WorkspaceContext $c) => $this->settings->mail($c)));
    }

    /**
     * 保存目前設定並更新版本與操作者。
     *
     * @param  NotificationSettingsRequest  $r  HTTP 請求
     * @return ApiResponse
     */
    public function save(NotificationSettingsRequest $r): ApiResponse
    {
        return new ApiResponse($this->workspace->write($r, fn (WorkspaceContext $c) => $this->execute($c, $r->validated(), 'mail.save', fn () => $this->settings->saveMail($c, $r->validated(), false))));
    }

    /**
     * 驗證 SMTP 連線與認證, 不送出信件。
     *
     * @param  NotificationSettingsRequest  $r  HTTP 請求
     * @return ApiResponse
     */
    public function test(NotificationSettingsRequest $r): ApiResponse
    {
        return new ApiResponse($this->workspace->write($r, function (WorkspaceContext $c) use ($r) {
            $this->settings->authorized($c);
            $key = 'workspace-smtp-test:'.$c->workspaceId;
            if (RateLimiter::tooManyAttempts($key, 5)) {
                DomainError::fail('RATE_LIMIT', 'SMTP測試過於頻繁');
            }
            RateLimiter::hit($key, 60);

            return $this->execute($c, $r->validated(), 'mail.test', fn () => $this->settings->saveMail($c, $r->validated(), true));
        }));
    }

    /**
     * 讀取專案通知設定, 寫入時核對權限及版本。
     *
     * @param  Request  $r  HTTP 請求
     * @param  string  $project  專案識別或範圍
     * @return ApiResponse
     */
    public function project(Request $r, string $project): ApiResponse
    {
        return new ApiResponse($this->workspace->read($r, fn (WorkspaceContext $c) => $this->settings->project($c, $project)));
    }

    /**
     * 保存專案通知設定並增加版本。
     *
     * @param  NotificationSettingsRequest  $r  HTTP 請求
     * @param  string  $project  專案識別或範圍
     * @return ApiResponse
     */
    public function saveProject(NotificationSettingsRequest $r, string $project): ApiResponse
    {
        return new ApiResponse($this->workspace->write($r, fn (WorkspaceContext $c) => $this->execute($c, [...$r->validated(), 'projectId' => $project], 'project.notifications', fn () => $this->settings->project($c, $project, $r->validated()), $project)));
    }

    /**
     * 重播前重驗目前權限, 再執行設定操作。
     *
     * @param  WorkspaceContext  $context  可信工作空間身分
     * @param  array  $input  已驗證輸入
     * @param  string  $operation  重播操作名稱
     * @param  \Closure  $use  通過授權後執行的操作
     * @param  ?string  $project  專案識別或範圍
     * @return array
     */
    private function execute(WorkspaceContext $context, array $input, string $operation, \Closure $use, ?string $project = null): array
    {
        if ($project !== null) {
            $this->settings->projectWriteAccess($context, $project);
        } else {
            $this->settings->authorized($context);
        }

        return $this->replay->execute($this->stores->forContext($context), 'requests', $context->userId, $operation, $input, $use);
    }
}
