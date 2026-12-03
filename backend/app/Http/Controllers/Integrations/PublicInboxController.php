<?php

namespace App\Http\Controllers\Integrations;

use App\Data\TokenContext;
use App\Http\Controllers\Controller;
use App\Http\Integrations\BearerTokenSession;
use App\Http\Requests\InboxRequest;
use App\Http\Requests\IssueWatchRequest;
use App\Http\Resources\ApiResponse;
use App\Services\IssueInbox;
use Illuminate\Http\Request;

/** 提供 PAT 收件匣已讀及追蹤操作。 */
class PublicInboxController extends Controller
{
    /**
     * 注入此用例所需的穩定協作者, 執行期身分由方法參數提供。
     *
     * @param  BearerTokenSession  $tokens  tokens
     * @param  IssueInbox  $inbox  收件資料存取
     */
    public function __construct(private BearerTokenSession $tokens, private IssueInbox $inbox) {}

    /**
     * 將目前可見範圍內符合條件的通知標記已讀。
     *
     * @param  InboxRequest  $request  已驗證 HTTP 請求
     * @return ApiResponse
     */
    public function read(InboxRequest $request): ApiResponse
    {
        $input = $request->safe()->except(['tab', 'watching']);

        return new ApiResponse($this->tokens->writeOnce($request, 'public.inbox.read', $input,
            fn (TokenContext $t) => $this->inbox->unread($t->workspace),
            fn (TokenContext $t) => $this->inbox->read($t->workspace, 'issues', $input['ids'] ?? null, $input['before'] ?? null), null));
    }

    /**
     * 讀取或切換目前成員的任務追蹤狀態。
     *
     * @param  Request  $request  已驗證 HTTP 請求
     * @param  string  $project  專案識別或範圍
     * @param  string  $issue  任務資料或識別
     * @return ApiResponse
     */
    public function watch(Request $request, string $project, string $issue): ApiResponse
    {
        return new ApiResponse($this->tokens->read($request, fn (TokenContext $t) => $this->inbox->watch($t->workspace, $project, $issue), $project));
    }

    /**
     * 保存明確的追蹤選擇並保留取消狀態。
     *
     * @param  IssueWatchRequest  $request  已驗證 HTTP 請求
     * @param  string  $project  專案識別或範圍
     * @param  string  $issue  任務資料或識別
     * @return ApiResponse
     */
    public function setWatch(IssueWatchRequest $request, string $project, string $issue): ApiResponse
    {
        $input = [...$request->validated(), 'projectId' => $project, 'issueId' => $issue];

        return new ApiResponse($this->tokens->writeOnce($request, 'public.issue.watch', $input,
            fn (TokenContext $t) => $this->inbox->watchAccess($t->workspace, $project, $issue),
            fn (TokenContext $t) => $this->inbox->watch($t->workspace, $project, $issue, $input['watching']), $project, 'issue.read'));
    }
}
