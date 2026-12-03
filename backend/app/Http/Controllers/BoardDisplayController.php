<?php

namespace App\Http\Controllers;

use App\Data\WorkspaceContext;
use App\Http\Requests\BoardDisplayRequest;
use App\Http\Resources\ApiResponse;
use App\Http\WorkspaceTransaction;
use App\Services\BoardDisplaySettings;
use Illuminate\Http\Request;

/** Session 看板顯示設定的 HTTP 適配器。 */
class BoardDisplayController extends Controller
{
    /**
     * 注入交易邊界與顯示用例。
     *
     * @param  WorkspaceTransaction  $workspace  工作空間交易邊界
     * @param  BoardDisplaySettings  $display  顯示設定資料或用例
     */
    public function __construct(private WorkspaceTransaction $workspace, private BoardDisplaySettings $display) {}

    /**
     * 回傳已授權看板的顯示與 WIP 計數。
     *
     * @param  Request  $request  HTTP 請求
     * @param  string  $project  已授權專案
     * @param  string  $board  看板範圍或識別碼
     * @return ApiResponse
     */
    public function show(Request $request, string $project, string $board): ApiResponse
    {
        return new ApiResponse($this->workspace->read($request, fn (WorkspaceContext $c) => $this->display->read($c, $project, $board)));
    }

    /**
     * 傳輸驗證後以原子交易保存版本化設定。
     *
     * @param  BoardDisplayRequest  $request  HTTP 請求
     * @param  string  $project  已授權專案
     * @param  string  $board  看板範圍或識別碼
     * @return ApiResponse
     */
    public function save(BoardDisplayRequest $request, string $project, string $board): ApiResponse
    {
        $request->payload();

        return new ApiResponse($this->workspace->write($request, fn (WorkspaceContext $c) => $this->display->saveDisplay($c, $project, $board, $request->validated())));
    }
}
