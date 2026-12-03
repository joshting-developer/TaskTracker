<?php

namespace App\Services;

use App\Data\WorkspaceContext;
use App\Domain\DomainError;
use App\Factories\ProjectSignalsFactory;
use App\Factories\RecordStoreFactory;
use App\Models\Board;
use App\Models\Project;
use App\Repositories\BoardDisplayRepository;
use App\Repositories\BoardReadRepository;

/** 協調看板顯示的權限、版本與防重複提交。 */
class BoardDisplaySettings
{
    /**
     * 注入授權、看板資料、重播與訊號工廠。
     *
     * @param  ProjectReadService  $projects  專案授權服務
     * @param  BoardReadRepository  $boards  看板資料入口
     * @param  BoardDisplayRepository  $display  顯示設定資料或用例
     * @param  RecordStoreFactory  $stores  限定租戶 Store 工廠
     * @param  RequestReplay  $replay  重播用例
     * @param  ProjectSignalsFactory  $signals  專案訊號工廠
     */
    public function __construct(private ProjectReadService $projects, private BoardReadRepository $boards, private BoardDisplayRepository $display, private RecordStoreFactory $stores, private RequestReplay $replay, private ProjectSignalsFactory $signals) {}

    /**
     * 驗證同專案有效看板, default 不對應實體列。
     *
     * @param  Project  $project  已授權專案
     * @param  string  $id  id
     * @return ?Board
     */
    private function board(Project $project, string $id): ?Board
    {
        if ($id === 'default') {
            return null;
        } $board = $this->boards->find($project, $id);
        if (! $board || $board->archived_at) {
            DomainError::fail('NOT_FOUND', '找不到這個專案內的看板');
        }

        return $board;
    }

    /**
     * 讀取設定與未套畫面篩選的完整看板 WIP。
     *
     * @param  WorkspaceContext  $context  交易內重驗身分
     * @param  string  $projectId  專案公開識別碼
     * @param  string  $boardId  看板公開識別碼或 default
     * @return array
     */
    public function read(WorkspaceContext $context, string $projectId, string $boardId): array
    {
        $project = $this->projects->require($context, $projectId, 'issue.read');
        $board = $this->board($project, $boardId);

        return [...$this->display->read($project, $boardId), 'wip' => $this->display->wip($project, $board)];
    }

    /**
     * 重播前驗證可寫資格, 在工作空間鎖內比對版本。
     *
     * @param  WorkspaceContext  $context  交易內重驗身分
     * @param  string  $projectId  專案公開識別碼
     * @param  string  $boardId  看板公開識別碼或 default
     * @param  array  $input  已驗證輸入
     * @return array
     */
    public function saveDisplay(WorkspaceContext $context, string $projectId, string $boardId, array $input): array
    {
        $project = $this->projects->require($context, $projectId, 'board.manage');
        $this->board($project, $boardId);

        return $this->replay->execute($this->stores->forContext($context), 'requests', $context->userId, 'board.display', ['projectId' => $projectId, 'boardId' => $boardId, ...$input], function () use ($context, $projectId, $boardId, $project, $input) {
            $current = $this->display->read($project, $boardId);
            if ($current['revision'] !== $input['expectedRevision']) {
                DomainError::fail('REVISION_CONFLICT', '看板顯示設定已更新, 請重新載入');
            }
            $result = $current['group'] === $input['group'] && $current['wipLimit'] === $input['wipLimit'] ? $current : $this->display->save($project, $boardId, $input, $current['revision']);
            $this->signals->forContext($context)->changed($projectId);

            return $result;
        });
    }
}
