<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Concerns\SignsInProjectReader;
use Tests\TestCase;

/** 隔離資料庫驗證看板設定的版本、範圍、WIP 與權限。 */
class BoardDisplaySettingsTest extends TestCase
{
    use RefreshDatabase, SignsInProjectReader;

    /**
     * 分組設定不改卡片, WIP 只計看板收錄的進行中卡片。
     *
     * @return void
     */
    public function test_settings_revision_board_scope_and_advisory_wip(): void
    {
        Mail::fake();
        $identity = $this->postJson('/api/auth/register', ['name' => 'owner', 'email' => Str::uuid().'@example.test', 'password' => 'board-display-password', 'workspaceName' => 'display'])->assertOk()->json('data');
        $project = $this->postJson('/api/rpc/createProject', ['name' => 'display', 'code' => 'DISP', 'requestId' => (string) Str::uuid()])->assertOk()->json('data');
        $make = function (string $state) use ($project, $identity) {
            return $this->postJson('/api/rpc/createIssue', ['projectId' => $project['id'], 'title' => $state, 'state' => $state, 'assignee' => $identity['user']['id'], 'requestId' => (string) Str::uuid()])->assertOk()->json('data');
        };
        $active = $make('inprogress');
        $outside = $make('inprogress');
        $open = $make('open');
        $closed = $make('closed');
        $board = $this->postJson('/api/rpc/createBoard', ['projectId' => $project['id'], 'name' => 'one', 'selectedIssueIds' => [$active['id'], $open['id'], $closed['id']], 'requestId' => (string) Str::uuid()])->assertOk()->json('data');
        $path = '/api/v1/projects/'.$project['id'].'/boards/'.$board['id'].'/display-settings';
        $this->getJson($path)->assertOk()->assertJsonPath('data.revision', 0)->assertJsonPath('data.group', 'type')->assertJsonPath('data.wip.0.count', 1);
        $before = DB::table('issues')->orderBy('id')->get(['public_id', 'assignee_id', 'revision'])->toJson();
        $input = ['group' => 'assignee', 'wipLimit' => 1, 'expectedRevision' => 0, 'requestId' => (string) Str::uuid()];
        $this->putJson($path, $input)->assertOk()->assertJsonPath('data.revision', 1);
        $this->putJson($path, $input)->assertOk()->assertJsonPath('data.revision', 1);
        $this->assertSame($before, DB::table('issues')->orderBy('id')->get(['public_id', 'assignee_id', 'revision'])->toJson());
        $this->putJson($path, [...$input, 'requestId' => (string) Str::uuid()])->assertStatus(409);
        $this->putJson($path, [...$input, 'expectedRevision' => 1, 'wipLimit' => 501, 'requestId' => (string) Str::uuid()])->assertStatus(400);
        $other = $this->postJson('/api/rpc/createProject', ['name' => 'other', 'code' => 'OTHER', 'requestId' => (string) Str::uuid()])->assertOk()->json('data');
        $foreign = '/api/v1/projects/'.$other['id'].'/boards/'.$board['id'].'/display-settings';
        $this->getJson($foreign)->assertNotFound();
        $this->putJson($foreign, $input)->assertNotFound();
        $default = '/api/v1/projects/'.$project['id'].'/boards/default/display-settings';
        $this->putJson($default, $input)->assertStatus(409); // 同一 requestId 不可換看板重用。
        $this->putJson($default, [...$input, 'requestId' => (string) Str::uuid()])->assertOk();
        $this->getJson($default)->assertOk()->assertJsonPath('data.wip.0.count', 2);
        // 上限已滿仍可移動另一張卡到進行中, WIP 不作硬限制。
        $this->postJson('/api/rpc/updateIssue', ['id' => $open['id'], 'state' => 'inprogress', 'expectedRevision' => $open['revision'], 'requestId' => (string) Str::uuid()])->assertOk();
        $this->getJson($path)->assertOk()->assertJsonPath('data.wip.0.count', 2);
        $this->postJson('/api/rpc/reorderBoardCards', ['projectId' => $project['id'], 'boardId' => $board['id'], 'issueIds' => [$open['id'], $active['id']], 'requestId' => (string) Str::uuid()])->assertOk();
        $this->getJson($path)->assertOk()->assertJsonPath('data.wipLimit', 1);
        $this->signInProjectReader($identity['workspace']['id'], $project['id']);
        $this->getJson($path)->assertOk();
        $this->putJson($path, [...$input, 'expectedRevision' => 1, 'requestId' => (string) Str::uuid()])->assertForbidden();
    }
}
