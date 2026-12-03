<?php

namespace App\Http\Controllers;

use App\Data\WorkspaceContext;
use App\Http\Requests\IssueTemplateRequest;
use App\Http\Resources\ApiResponse;
use App\Http\WorkspaceTransaction;
use App\Services\IssueTemplates;
use Illuminate\Http\Request;

/** 將 Session 範本請求轉交已授權的應用服務。 */
class IssueTemplatesController extends Controller
{
    /**
     * 注入交易邊界與範本用例。
     *
     * @param  WorkspaceTransaction  $workspace  workspace
     * @param  IssueTemplates  $templates  templates
     */
    public function __construct(private WorkspaceTransaction $workspace, private IssueTemplates $templates) {}

    /**
     * 列出有界專案範本摘要。
     *
     * @param  Request  $request  HTTP 輸入
     * @param  string  $project  已授權專案範圍
     * @return ApiResponse
     */
    public function index(Request $request, string $project): ApiResponse
    {
        return new ApiResponse($this->workspace->read($request, fn (WorkspaceContext $context) => $this->templates->listing($context, $project)));
    }

    /**
     * 讀取單一範本, 不接受其他專案的識別碼。
     *
     * @param  Request  $request  HTTP 輸入
     * @param  string  $project  已授權專案範圍
     * @param  string  $template  範本公開識別碼
     * @return ApiResponse
     */
    public function show(Request $request, string $project, string $template): ApiResponse
    {
        return new ApiResponse($this->workspace->read($request, fn (WorkspaceContext $context) => $this->templates->show($context, $project, $template)));
    }

    /**
     * 驗證 JSON 傳輸後在同交易執行版本化寫入。
     *
     * @param  IssueTemplateRequest  $request  HTTP 輸入
     * @param  string  $project  已授權專案範圍
     * @return ApiResponse
     */
    public function write(IssueTemplateRequest $request, string $project): ApiResponse
    {
        $request->payload();

        return new ApiResponse($this->workspace->write($request, fn (WorkspaceContext $context) => $this->templates->write($context, $project, $request->route('templateAction'), $request->route('template'), $request->validated())));
    }
}
