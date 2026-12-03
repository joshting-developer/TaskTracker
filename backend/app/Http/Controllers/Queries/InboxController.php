<?php

namespace App\Http\Controllers\Queries;

use App\Data\WorkspaceContext;
use App\Factories\RecordStoreFactory;
use App\Http\Controllers\Controller;
use App\Http\Requests\InboxRequest;
use App\Http\Requests\IssueWatchRequest;
use App\Http\Resources\ApiResponse;
use App\Http\WorkspaceTransaction;
use App\Services\IssueInbox;
use App\Services\RequestReplay;
use Illuminate\Http\Request;

/** 處理 Session 收件匣輸入與回應。 */
class InboxController extends Controller
{
    /**
     * 注入此用例所需的穩定協作者, 執行期身分由方法參數提供。
     *
     * @param  WorkspaceTransaction  $workspace  工作空間交易邊界
     * @param  IssueInbox  $inbox  收件資料存取
     * @param  RequestReplay  $replay  replay
     * @param  RecordStoreFactory  $stores  stores
     */
    public function __construct(private WorkspaceTransaction $workspace, private IssueInbox $inbox, private RequestReplay $replay, private RecordStoreFactory $stores) {}

    /**
     * 回傳經目前權限篩選的收件匣分頁。
     *
     * @param  InboxRequest  $request  已驗證 HTTP 請求
     * @return ApiResponse
     */
    public function index(InboxRequest $request): ApiResponse
    {
        return new ApiResponse($this->workspace->read($request, fn (WorkspaceContext $c) => $this->inbox->page($c, $request->input('tab', 'all'), $request->input('unread') === '1', (int) $request->input('page', 1), (int) $request->input('perPage', 20))));
    }

    /**
     * 統計目前仍具讀權的任務與紙條未讀數。
     *
     * @param  Request  $request  已驗證 HTTP 請求
     * @return ApiResponse
     */
    public function unread(Request $request): ApiResponse
    {
        return new ApiResponse($this->workspace->read($request, fn (WorkspaceContext $c) => $this->inbox->unread($c)));
    }

    /**
     * 將目前可見範圍內符合條件的通知標記已讀。
     *
     * @param  InboxRequest  $request  已驗證 HTTP 請求
     * @return ApiResponse
     */
    public function read(InboxRequest $request): ApiResponse
    {
        $input = $request->validated();

        return new ApiResponse($this->workspace->write($request, function (WorkspaceContext $c) use ($input) {
            $this->inbox->unread($c);

            return $this->replay->execute($this->stores->forWorkspace($c->workspaceId), 'requests', $c->userId, 'inbox.read', $input,
                fn () => $this->inbox->read($c, $input['tab'] ?? 'all', $input['ids'] ?? null, $input['before'] ?? null));
        }));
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
        return new ApiResponse($this->workspace->read($request, fn (WorkspaceContext $c) => $this->inbox->watch($c, $project, $issue)));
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

        return new ApiResponse($this->workspace->write($request, function (WorkspaceContext $c) use ($input, $project, $issue) {
            $this->inbox->watchAccess($c, $project, $issue);

            return $this->replay->execute($this->stores->forWorkspace($c->workspaceId), 'requests', $c->userId, 'issue.watch', $input,
                fn () => $this->inbox->watch($c, $project, $issue, $input['watching']));
        }));
    }

    /**
     * 列出具有任務讀權且符合搜尋的提及候選人。
     *
     * @param  InboxRequest  $request  已驗證 HTTP 請求
     * @param  string  $project  專案識別或範圍
     * @param  string  $issue  任務資料或識別
     * @return ApiResponse
     */
    public function candidates(InboxRequest $request, string $project, string $issue = ''): ApiResponse
    {
        return new ApiResponse($this->workspace->read($request, fn (WorkspaceContext $c) => ['items' => $this->inbox->candidates($c, $project, $issue, $request->input('search', ''))]));
    }
}
