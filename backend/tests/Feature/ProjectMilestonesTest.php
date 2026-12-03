<?php

namespace Tests\Feature;

use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/** 隔離 MySQL 驗證里程碑與封存的所有類別寫入門檻。 */
class ProjectMilestonesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 建立只有合成資料的專案及兩張卡。
     *
     * @return array
     */
    private function fixture(): array
    {
        Mail::fake();
        $identity = $this->postJson('/api/auth/register', ['name' => 'owner', 'email' => Str::uuid().'@example.test', 'password' => 'milestone-test-password', 'workspaceName' => 'milestones'])->assertOk()->json('data');
        $project = $this->postJson('/api/rpc/createProject', ['name' => 'milestones', 'code' => 'MILE', 'requestId' => (string) Str::uuid()])->assertOk()->json('data');
        $milestone = $this->postJson('/api/v1/projects/'.$project['id'].'/milestones', ['name' => 'v1', 'targetDate' => '2026-12-31', 'state' => 'active', 'requestId' => (string) Str::uuid()])->assertOk()->json('data');
        $issue = $this->postJson('/api/rpc/createIssue', ['projectId' => $project['id'], 'title' => 'one', 'state' => 'closed', 'milestoneId' => $milestone['id'], 'requestId' => (string) Str::uuid()])->assertOk()->json('data');
        $this->postJson('/api/rpc/createIssue', ['projectId' => $project['id'], 'title' => 'two', 'milestoneId' => $milestone['id'], 'requestId' => (string) Str::uuid()])->assertOk();

        return [$identity, $project, $milestone, $issue];
    }

    /**
     * 里程碑更新衝突、跨專案參照、卡片清除與 SQL 聚合保持一致。
     *
     * @return void
     */
    public function test_progress_revision_scope_and_query_bounds(): void
    {
        [$identity,$project,$milestone,$issue] = $this->fixture();
        $base = '/api/v1/projects/'.$project['id'].'/milestones';
        $this->getJson($base.'?perPage=100')->assertOk()->assertJsonPath('data.items.0.total', 2)->assertJsonPath('data.items.0.closed', 1)->assertJsonPath('data.items.0.progress', 50);
        $this->getJson($base.'?perPage=101')->assertStatus(400);
        $this->deleteJson($base.'/'.$milestone['id'], ['expectedRevision' => 1, 'requestId' => (string) Str::uuid()])->assertStatus(409);
        $update = ['name' => 'v2', 'targetDate' => null, 'state' => 'completed', 'expectedRevision' => 1, 'requestId' => (string) Str::uuid()];
        $this->putJson($base.'/'.$milestone['id'], $update)->assertOk()->assertJsonPath('data.revision', 2);
        $this->putJson($base.'/'.$milestone['id'], $update)->assertOk();
        $this->putJson($base.'/'.$milestone['id'], [...$update, 'requestId' => (string) Str::uuid()])->assertStatus(409);
        $other = $this->postJson('/api/rpc/createProject', ['name' => 'other', 'code' => 'OTHER', 'requestId' => (string) Str::uuid()])->assertOk()->json('data');
        $this->postJson('/api/rpc/createIssue', ['projectId' => $other['id'], 'title' => 'bad', 'milestoneId' => $milestone['id'], 'requestId' => (string) Str::uuid()])->assertNotFound();
        $this->postJson('/api/rpc/updateIssue', ['id' => $issue['id'], 'expectedRevision' => $issue['revision'], 'milestoneId' => '', 'requestId' => (string) Str::uuid()])->assertOk();
        $this->getJson($base)->assertOk()->assertJsonPath('data.items.0.total', 1)->assertJsonPath('data.items.0.closed', 0);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->getJson($base)->assertOk();
        $small = count(DB::getQueryLog());
        for ($i = 0; $i < 20; $i++) {
            $this->postJson($base, ['name' => 'extra '.$i, 'targetDate' => null, 'state' => 'active', 'requestId' => (string) Str::uuid()])->assertOk();
        }
        DB::flushQueryLog();
        $this->getJson($base.'?perPage=100')->assertOk()->assertJsonCount(21, 'data.items');
        $this->assertLessThanOrEqual($small + 1, count(DB::getQueryLog()));
        DB::disableQueryLog();
    }

    /**
     * 各類專案寫入在封存後統一拒絕, 讀取與還原仍可使用。
     *
     * @return void
     */
    public function test_archive_blocks_project_write_families_and_restore(): void
    {
        [$identity,$project,$milestone,$issue] = $this->fixture();
        $base = '/api/v1/projects/'.$project['id'];
        $token = $this->postJson('/api/v1/personal-tokens', ['name' => 'test', 'abilities' => ['read', 'write'], 'requestId' => (string) Str::uuid()])->assertOk()->json('data.plainTextToken');
        $board = $this->postJson('/api/rpc/createBoard', ['projectId' => $project['id'], 'name' => 'board', 'selectedIssueIds' => [], 'requestId' => (string) Str::uuid()])->assertOk()->json('data');
        $entry = $this->postJson('/api/rpc/logTime', ['issueId' => $issue['id'], 'workDate' => '2026-12-03', 'minutes' => 1, 'requestId' => (string) Str::uuid()])->assertOk()->json('data');
        $tag = $this->postJson($base.'/tags', ['name' => 'tag', 'requestId' => (string) Str::uuid()])->assertOk()->json('data');
        $templateInput = ['name' => 'template', 'type' => 'task', 'titlePrefix' => '', 'description' => '', 'priority' => 'normal', 'tagIds' => []];
        $template = $this->postJson($base.'/templates', [...$templateInput, 'requestId' => (string) Str::uuid()])->assertOk()->json('data');
        $revision = $this->getJson($base)->assertOk()->json('data.revision');
        $archived = $this->postJson($base.'/archive', ['expectedRevision' => $revision, 'requestId' => (string) Str::uuid()])->assertOk()->json('data');
        $this->getJson($base)->assertOk()->assertJsonPath('data.id', $project['id']);
        $this->getJson($base.'/issues/'.$issue['id'])->assertOk()->assertJsonPath('data.milestoneId', $milestone['id']);
        $rpc = [['createIssue', ['projectId' => $project['id'], 'title' => 'blocked']], ['updateIssue', ['id' => $issue['id'], 'expectedRevision' => 1, 'title' => 'blocked']], ['addComment', ['id' => $issue['id'], 'expectedRevision' => 1, 'content' => 'blocked']], ['deleteIssue', ['id' => $issue['id'], 'projectId' => $project['id'], 'expectedRevision' => 1]], ['updateProject', ['id' => $project['id'], 'expectedRevision' => $archived['revision'], 'name' => 'blocked']], ['updateStatuses', ['projectId' => $project['id'], 'expectedRevision' => $archived['revision'], 'statuses' => []]], ['createBoard', ['projectId' => $project['id'], 'name' => 'blocked']], ['logTime', ['issueId' => $issue['id'], 'workDate' => '2026-12-03', 'minutes' => 1]], ['setProjectMember', ['projectId' => $project['id'], 'userId' => $identity['user']['id'], 'roleId' => 'lead', 'expectedRevision' => 1]]];
        foreach ($rpc as [$operation,$input]) {
            $this->postJson('/api/rpc/'.$operation, [...$input, 'requestId' => (string) Str::uuid()])->assertStatus(409)->assertJsonPath('error.code', 'PROJECT_ARCHIVED');
        }
        $writes = [['POST', $base.'/tags', ['name' => 'blocked']], ['PUT', $base.'/notification-settings', ['disabledKinds' => [], 'expectedRevision' => 0]], ['POST', $base.'/templates', ['name' => 'blocked', 'type' => 'task', 'titlePrefix' => '', 'description' => '', 'priority' => 'normal', 'tagIds' => []]], ['POST', $base.'/milestones', ['name' => 'blocked', 'targetDate' => null, 'state' => 'active']], ['PUT', $base.'/milestones/'.$milestone['id'], ['name' => 'blocked', 'targetDate' => null, 'state' => 'active', 'expectedRevision' => 1]], ['DELETE', $base.'/milestones/'.$milestone['id'], ['expectedRevision' => 1]], ['PUT', $base.'/issues/'.$issue['id'].'/watch', ['watching' => true]]];
        foreach ($writes as [$method,$url,$input]) {
            $this->json($method, $url, [...$input, 'requestId' => (string) Str::uuid()])->assertStatus(409)->assertJsonPath('error.code', 'PROJECT_ARCHIVED');
        }
        $headers = ['Authorization' => 'Bearer '.$token];
        $this->getJson('/api/public/v1/projects/'.$project['id'].'/milestones', $headers)->assertOk()->assertJsonPath('data.items.0.total', 2);
        $this->postJson('/api/public/v1/projects/'.$project['id'].'/issues', ['title' => 'blocked', 'requestId' => (string) Str::uuid()], $headers)->assertStatus(409)->assertJsonPath('error.code', 'PROJECT_ARCHIVED');
        $this->getJson($base.'/milestones')->assertOk();
        $this->postJson($base.'/restore', ['expectedRevision' => $revision, 'requestId' => (string) Str::uuid()])->assertStatus(409);
        $this->postJson($base.'/restore', ['expectedRevision' => $archived['revision'], 'requestId' => (string) Str::uuid()])->assertOk();
        $this->postJson('/api/rpc/createIssue', ['projectId' => $project['id'], 'title' => 'restored', 'requestId' => (string) Str::uuid()])->assertOk();
        WorkspaceMember::where('user_id', $identity['user']['id'])->update(['role' => 'user']);
        $this->postJson($base.'/archive', ['expectedRevision' => 1, 'requestId' => (string) Str::uuid()])->assertForbidden();
    }
}
