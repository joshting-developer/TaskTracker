<?php

namespace App\Services;

use App\Authorization\WorkspacePermissions;
use App\Data\WorkspaceContext;
use App\Domain\ArchivedProjects;
use App\Domain\DomainError;
use App\Factories\ProjectSignalsFactory;
use App\Factories\RecordStoreFactory;
use App\Repositories\MilestoneRepository;

/** 協調里程碑版本、進度及工作空間管理者的封存操作。 */
class ProjectMilestones
{
    /**
     * 注入專案授權、里程碑存取、重播與訊號。
     *
     * @param  ProjectReadService  $projects  專案授權服務
     * @param  MilestoneRepository  $milestones  里程碑資料或用例
     * @param  RequestReplay  $replay  重播用例
     * @param  RecordStoreFactory  $stores  租戶 Store 工廠
     * @param  ProjectSignalsFactory  $signals  專案訊號工廠
     */
    public function __construct(private ProjectReadService $projects, private MilestoneRepository $milestones, private RequestReplay $replay, private RecordStoreFactory $stores, private ProjectSignalsFactory $signals) {}

    /**
     * 只回傳授權專案的有界進度列表。
     *
     * @param  WorkspaceContext  $context  交易內重驗身分
     * @param  string  $projectId  專案公開識別碼
     * @param  int  $page  頁碼
     * @param  int  $perPage  每頁上限
     * @return array
     */
    public function listing(WorkspaceContext $context, string $projectId, int $page, int $perPage): array
    {
        return $this->milestones->page($this->projects->require($context, $projectId, 'issue.read'), $page, $perPage);
    }

    /**
     * 重播前驗證權限, 同交易檢查版本後保存。
     *
     * @param  WorkspaceContext  $context  交易內重驗身分
     * @param  string  $projectId  專案公開識別碼
     * @param  string  $action  伺服器指定操作
     * @param  ?string  $id  里程碑公開識別碼
     * @param  array  $input  已驗證欄位
     * @return array
     */
    public function write(WorkspaceContext $context, string $projectId, string $action, ?string $id, array $input): array
    {
        $lifecycle = in_array($action, ['archive', 'restore'], true);
        if ($lifecycle) {
            WorkspacePermissions::authorize($context->legacyIdentity(), 'workspace.update');
        }
        $project = $this->projects->require($context, $projectId, $lifecycle ? 'project.read' : 'project.update');
        if ($action === 'archive' && $project->archived_at) {
            ArchivedProjects::reject();
        }
        $current = $id ? $this->milestones->find($project, $id) : null;
        if ($id && ! $current) {
            DomainError::fail('NOT_FOUND', '找不到這個專案的里程碑');
        }

        return $this->replay->execute($this->stores->forContext($context), 'requests', $context->userId, 'milestones.'.$action, ['projectId' => $projectId, 'milestoneId' => $id, ...$input], function () use ($context, $projectId, $action, $project, $current, $input, $lifecycle) {
            if ($lifecycle) {
                if ((int) $project->revision !== $input['expectedRevision']) {
                    DomainError::fail('REVISION_CONFLICT', '專案已更新, 請重新載入');
                }
                $result = $this->milestones->archive($project, $action === 'archive');
            } else {
                if ($current && ($current->deleted_at || (int) $current->revision !== $input['expectedRevision'])) {
                    DomainError::fail('REVISION_CONFLICT', '里程碑已更新, 請重新載入');
                }
                if ($action === 'delete' && $this->milestones->used($project, $current->public_id)) {
                    DomainError::fail('CONFLICT', '里程碑仍有卡片, 請先移除關聯');
                }
                if ($action === 'create' && $this->milestones->count($project) >= 100) {
                    DomainError::fail('INVALID_INPUT', '每個專案最多一百個里程碑');
                }
                $result = $this->milestones->save($project, $current, $action === 'delete' ? ['deleted_at' => now()->utc()] : ['name' => $input['name'], 'target_date' => $input['targetDate'] ?: null, 'state' => $input['state']]);
            }
            $this->signals->forContext($context)->changed($projectId);

            return $result;
        });
    }
}
