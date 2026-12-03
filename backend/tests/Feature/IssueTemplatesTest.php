<?php

namespace Tests\Feature;

use App\Repositories\RecordStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Concerns\SignsInProjectReader;
use Tests\TestCase;

/** 隔離 MySQL 驗證專案範本權限、版本與建卡副本。 */
class IssueTemplatesTest extends TestCase
{
    use RefreshDatabase, SignsInProjectReader;

    /**
     * 建立合成帳號與專案。
     *
     * @return array
     */
    private function setupProject(): array
    {
        Mail::fake();
        $identity = $this->postJson('/api/auth/register', ['name' => 'owner', 'email' => Str::uuid().'@example.test', 'password' => 'template-test-password', 'workspaceName' => 'templates'])->assertOk()->json('data');
        $project = $this->postJson('/api/rpc/createProject', ['name' => 'templates', 'code' => 'TPL', 'requestId' => (string) Str::uuid()])->assertOk()->json('data');

        return [$identity, $project];
    }

    /**
     * 提供完整且可重播的範本輸入。
     *
     * @param  array  $extra  額外測試欄位
     * @return array
     */
    private function input(array $extra = []): array
    {
        return [...['name' => 'Bug', 'type' => 'bug', 'titlePrefix' => '[Bug] ', 'description' => "## 重現步驟\n\n- 第一步", 'priority' => 'high', 'tagIds' => [], 'requestId' => (string) Str::uuid()], ...$extra];
    }

    /**
     * 確認套用副本、標籤、版本衝突、去重與刪除不影響舊卡。
     *
     * @return void
     */
    public function test_template_snapshot_revision_replay_and_tags(): void
    {
        [$identity, $project] = $this->setupProject();
        $base = '/api/v1/projects/'.$project['id'];
        $tag = $this->postJson($base.'/tags', ['name' => 'Bug', 'requestId' => (string) Str::uuid()])->assertOk()->json('data');
        $create = $this->input(['tagIds' => [$tag['id']]]);
        $template = $this->postJson($base.'/templates', $create)->assertOk()->json('data');
        $this->postJson($base.'/templates', $create)->assertOk()->assertJsonPath('data.id', $template['id']);
        $path = $base.'/templates/'.$template['id'];
        $this->getJson($base.'/templates')->assertOk()->assertJsonCount(1, 'data.items')->assertJsonMissingPath('data.items.0.description');
        $this->getJson($path)->assertOk()->assertJsonPath('data.description', $create['description']);
        $apply = ['expectedRevision' => 1, 'requestId' => (string) Str::uuid(), 'issue' => ['title' => '[Bug] Snapshot'], 'tagIds' => [$tag['id']]];
        $issue = $this->postJson($path.'/issues', $apply)->assertOk()->json('data');
        $this->postJson($path.'/issues', $apply)->assertOk()->assertJsonPath('data.id', $issue['id']);
        $this->assertSame(1, DB::table('issues')->count());
        $stored = (new RecordStore)->forWorkspace($identity['workspace']['id'])->require('issues', $issue['id']);
        $this->assertSame('bug', $stored['type']);
        $this->assertSame('high', $stored['priority']);
        $this->assertSame($create['description'], $stored['description']);
        $this->assertSame(1, DB::table('issue_tags')->count());
        $update = $this->input(['expectedRevision' => 1, 'description' => '新版本']);
        $this->putJson($path, $update)->assertOk()->assertJsonPath('data.revision', 2);
        $this->putJson($path, $this->input(['expectedRevision' => 1]))->assertStatus(409);
        $this->postJson($path.'/issues', [...$apply, 'requestId' => (string) Str::uuid()])->assertStatus(409);
        $this->deleteJson($path, ['expectedRevision' => 1, 'requestId' => (string) Str::uuid()])->assertStatus(409);
        $delete = ['expectedRevision' => 2, 'requestId' => (string) Str::uuid()];
        $this->deleteJson($path, $delete)->assertOk();
        $this->deleteJson($path, $delete)->assertOk();
        $this->getJson($path)->assertNotFound();
        $this->assertSame($create['description'], (new RecordStore)->forWorkspace($identity['workspace']['id'])->require('issues', $issue['id'])['description']);
    }

    /**
     * 同專案權限與版本都不能被跨專案識別碼繞過。
     *
     * @return void
     */
    public function test_project_isolation_permissions_and_invalid_fields(): void
    {
        [$identity, $project] = $this->setupProject();
        $base = '/api/v1/projects/'.$project['id'].'/templates';
        $template = $this->postJson($base, $this->input())->assertOk()->json('data');
        $other = $this->postJson('/api/rpc/createProject', ['name' => 'other', 'code' => 'OTHER', 'requestId' => (string) Str::uuid()])->assertOk()->json('data');
        $foreign = '/api/v1/projects/'.$other['id'].'/templates/'.$template['id'];
        $this->getJson($foreign)->assertNotFound();
        $this->putJson($foreign, $this->input(['expectedRevision' => 1]))->assertNotFound();
        $this->deleteJson($foreign, ['expectedRevision' => 1, 'requestId' => (string) Str::uuid()])->assertNotFound();
        $this->postJson($foreign.'/issues', ['expectedRevision' => 1, 'issue' => ['title' => 'foreign'], 'tagIds' => [], 'requestId' => (string) Str::uuid()])->assertNotFound();
        $this->postJson($base, $this->input(['description' => 'attachment:'.Str::uuid()]))->assertStatus(400);
        $this->postJson($base, $this->input(['type' => 'custom']))->assertStatus(400);
        $this->postJson($base, $this->input(['tagIds' => [(string) Str::uuid()]]))->assertNotFound();
        $this->signInProjectReader($identity['workspace']['id'], $project['id']);
        $this->postJson($base, $this->input())->assertStatus(403);
        $this->getJson($base)->assertStatus(403);
        $this->postJson($base.'/'.$template['id'].'/issues', ['expectedRevision' => 1, 'issue' => ['title' => 'denied'], 'tagIds' => [], 'requestId' => (string) Str::uuid()])->assertStatus(403);
        $this->putJson($base.'/'.$template['id'], $this->input(['expectedRevision' => 1]))->assertStatus(403);
        $this->deleteJson($base.'/'.$template['id'], ['expectedRevision' => 1, 'requestId' => (string) Str::uuid()])->assertStatus(403);
    }
}
