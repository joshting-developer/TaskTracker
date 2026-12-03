<?php

namespace App\Services;

use App\Data\WorkspaceContext;
use App\Domain\DomainError;
use App\Factories\RecordStoreFactory;
use App\Factories\WorkspaceServicesFactory;
use App\Repositories\IssueTemplateRepository;

/** 協調專案範本權限、版本、重播與原子建卡。 */
class IssueTemplates
{
    /**
     * 注入專案授權、範本資料及既有建卡協作者。
     *
     * @param  ProjectReadService  $projects  projects
     * @param  IssueTemplateRepository  $templates  templates
     * @param  TagService  $tags  tags
     * @param  RequestReplay  $replay  replay
     * @param  RecordStoreFactory  $stores  stores
     * @param  WorkspaceServicesFactory  $services  services
     */
    public function __construct(private ProjectReadService $projects, private IssueTemplateRepository $templates, private TagService $tags, private RequestReplay $replay, private RecordStoreFactory $stores, private WorkspaceServicesFactory $services) {}

    /**
     * 只列目前有建卡權限專案的範本摘要。
     *
     * @param  WorkspaceContext  $context  交易內重驗的身分
     * @param  string  $project  已授權專案範圍
     * @return array
     */
    public function listing(WorkspaceContext $context, string $project): array
    {
        return ['items' => $this->templates->listing($this->projects->require($context, $project, 'issue.write', true))];
    }

    /**
     * 讀取同專案有效範本的欄位副本。
     *
     * @param  WorkspaceContext  $context  交易內重驗的身分
     * @param  string  $project  已授權專案範圍
     * @param  string  $id  範本公開識別碼
     * @return array
     */
    public function show(WorkspaceContext $context, string $project, string $id): array
    {
        $row = $this->templates->find($this->projects->require($context, $project, 'issue.write', true), $id);
        if (! $row || $row->deleted_at) {
            DomainError::fail('NOT_FOUND', '找不到這個專案的範本');
        }

        return ['id' => $row->public_id, 'name' => $row->name, 'revision' => (int) $row->revision, ...json_decode($row->fields, true, flags: JSON_THROW_ON_ERROR)];
    }

    /**
     * 同交易重驗資格與目標, 再以 requestId 重播或保存。
     *
     * @param  WorkspaceContext  $context  交易內重驗的身分
     * @param  string  $projectId  專案公開識別碼
     * @param  string  $action  伺服器指定操作
     * @param  ?string  $id  範本公開識別碼
     * @param  array  $input  已驗證輸入
     * @return array
     */
    public function write(WorkspaceContext $context, string $projectId, string $action, ?string $id, array $input): array
    {
        $project = $this->projects->require($context, $projectId, $action === 'apply' ? 'issue.write' : 'project.update');
        $current = $id ? $this->templates->find($project, $id) : null;
        if ($id && ! $current) {
            DomainError::fail('NOT_FOUND', '找不到這個專案的範本');
        }

        return $this->replay->execute($this->stores->forContext($context), 'requests', $context->userId, 'templates.'.$action, ['projectId' => $projectId, 'templateId' => $id, ...$input], function () use ($context, $projectId, $project, $action, $current, $input) {
            if ($current && ($current->deleted_at || (int) $current->revision !== $input['expectedRevision'])) {
                DomainError::fail('REVISION_CONFLICT', '範本已更新, 請重新載入');
            }
            if ($action === 'delete') {
                return $this->templates->change($project, $current, ['deleted_at' => now()->utc()]);
            }
            foreach ($input['tagIds'] as $tag) {
                $this->tags->show($context, $projectId, $tag);
            }
            if ($action === 'apply') {
                $services = $this->services->forSession($context->legacyIdentity());
                $defaults = json_decode($current->fields, true, flags: JSON_THROW_ON_ERROR);
                $issue = $services->issues()->createIssue(['type' => $defaults['type'], 'title' => $defaults['titlePrefix'], 'description' => $defaults['description'], 'priority' => $defaults['priority'], ...$input['issue'], 'projectId' => $projectId]);
                if ($input['tagIds']) {
                    $scope = $this->tags->authorize($context, $projectId, 'apply', $issue['id']);
                    $result = $this->tags->execute($context, $scope, 'apply', ['expectedRevision' => $issue['revision'], 'addTagIds' => $input['tagIds'], 'removeTagIds' => []]);
                    $issue['revision'] = $result['revision'];
                }
                $services->signals()->changed($projectId);

                return ['id' => $issue['id'], 'revision' => $issue['revision']];
            }
            $fields = array_intersect_key($input, array_flip(['type', 'titlePrefix', 'description', 'priority', 'tagIds']));
            if ($action === 'create') {
                if ($this->templates->count($project) >= 50) {
                    DomainError::fail('INVALID_INPUT', '每個專案最多五十個範本');
                }

                return $this->templates->create($project, $input['name'], $fields);
            }

            return $this->templates->change($project, $current, ['name' => $input['name'], 'fields' => json_encode($fields, JSON_THROW_ON_ERROR)]);
        });
    }
}
