<?php

namespace App\Http\Controllers;

use App\Data\TokenContext;
use App\Data\WorkspaceContext;
use App\Http\Integrations\BearerTokenSession;
use App\Http\Requests\MilestoneRequest;
use App\Http\Requests\PageQueryRequest;
use App\Http\Resources\ApiResponse;
use App\Http\WorkspaceTransaction;
use App\Services\ProjectMilestones;

/** 站內里程碑寫入及 Session／PAT 只讀列表適配器。 */
class ProjectMilestonesController extends Controller
{
    /**
     * 注入身分交易與里程碑用例。
     *
     * @param  WorkspaceTransaction  $workspace  工作空間交易邊界
     * @param  ProjectMilestones  $milestones  里程碑資料或用例
     * @param  BearerTokenSession  $tokens  PAT 交易邊界
     */
    public function __construct(private WorkspaceTransaction $workspace, private ProjectMilestones $milestones, private BearerTokenSession $tokens) {}

    /**
     * 依已驗證分頁回傳站內進度。
     *
     * @param  PageQueryRequest  $request  HTTP 輸入
     * @param  string  $project  已授權專案
     * @return ApiResponse
     */
    public function index(PageQueryRequest $request, string $project): ApiResponse
    {
        $page = $request->pagination();

        return new ApiResponse($this->workspace->read($request, fn (WorkspaceContext $c) => $this->milestones->listing($c, $project, $page->page, $page->perPage)));
    }

    /**
     * 依 PAT 讀權回傳相同有界里程碑列表。
     *
     * @param  PageQueryRequest  $request  HTTP 輸入
     * @param  string  $project  已授權專案
     * @return ApiResponse
     */
    public function publicIndex(PageQueryRequest $request, string $project): ApiResponse
    {
        $page = $request->pagination();

        return new ApiResponse($this->tokens->read($request, fn (TokenContext $c) => $this->milestones->listing($c->workspace, $project, $page->page, $page->perPage), $project));
    }

    /**
     * 在同一工作空間寫入交易內執行版本化操作。
     *
     * @param  MilestoneRequest  $request  HTTP 輸入
     * @param  string  $project  已授權專案
     * @return ApiResponse
     */
    public function write(MilestoneRequest $request, string $project): ApiResponse
    {
        $request->payload();

        return new ApiResponse($this->workspace->write($request, fn (WorkspaceContext $c) => $this->milestones->write($c, $project, $request->route('milestoneAction'), $request->route('milestone'), $request->validated())));
    }
}
