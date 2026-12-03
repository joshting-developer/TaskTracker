<?php

namespace Tests\Feature;

use App\Authorization\WorkspacePermissions;
use App\Data\WorkspaceContext;
use App\Models\User;
use App\Models\WorkspaceMember;
use App\Services\IssueEventNotifications;
use App\Services\IssueInbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** 驗證通知功能的資格、輸入與狀態邊界。 */
class IssueInboxTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 驗證收件資格、取消追蹤、已讀狀態及有界查詢。
     *
     * @return void
     */
    public function test_recipients_optout_read_state_visibility_and_bounded_queries(): void
    {
        $identity = $this->postJson('/api/auth/register', ['name' => 'actor', 'email' => Str::uuid().'@example.test', 'password' => 'inbox-test-password', 'workspaceName' => 'inbox'])->assertOk()->json('data');
        $project = $this->postJson('/api/rpc/createProject', ['name' => 'inbox', 'code' => 'INBOX', 'requestId' => (string) Str::uuid()])->assertOk()->json('data');
        $issue = $this->postJson('/api/rpc/createIssue', ['projectId' => $project['id'], 'title' => 'notify', 'requestId' => (string) Str::uuid()])->assertOk()->json('data');
        $owner = WorkspaceMember::where('user_id', $identity['user']['id'])->firstOrFail();
        $user = User::findOrFail($identity['user']['id'])->replicate();
        $user->id = (string) Str::uuid();
        $user->name = 'recipient';
        $user->email = Str::uuid().'@example.test';
        $user->save();
        $member = $owner->replicate();
        $member->user_id = $user->id;
        $member->role = 'user';
        $member->save();
        $p = DB::table('projects')->where('public_id', $project['id'])->first();
        // 走產品流程加入唯讀成員, 專案權限才會跟著更新（直接寫表會讀到同一請求週期載入的舊成員資料）。
        $revision = $this->postJson('/api/rpc/getProjectMembers', ['projectId' => $project['id']])->assertOk()->json('data.revision');
        $this->postJson('/api/rpc/setProjectMember', ['projectId' => $project['id'], 'userId' => $user->id, 'roleId' => 'reader', 'expectedRevision' => $revision, 'requestId' => (string) Str::uuid()])->assertOk();
        $actor = new WorkspaceContext(['user' => $identity['user'], 'workspace' => $identity['workspace'], 'role' => 'owner', 'permissions' => WorkspacePermissions::resolve('owner')]);
        $recipient = new WorkspaceContext(['user' => ['id' => $user->id, 'name' => $user->name], 'workspace' => $identity['workspace'], 'role' => 'user', 'permissions' => WorkspacePermissions::resolve('user')]);
        $events = app(IssueEventNotifications::class);
        $inbox = app(IssueInbox::class);
        $content = "@[recipient](member:$user->id)";
        $events->emit($actor, $issue, [['kind' => 'comment', 'subject' => 'comment', 'body' => 'text']], $content);
        $this->assertSame(1, $inbox->unread($recipient)['issues']);
        $this->assertSame(0, $inbox->unread($actor)['issues']);
        $first = $inbox->page($recipient, 'issues', true, 1, 20);
        $this->assertSame('mention', $first['items'][0]['reason']);
        $this->assertTrue($inbox->watch($recipient, $project['id'], $issue['id'])['watching']);
        $inbox->watch($recipient, $project['id'], $issue['id'], false);
        $events->emit($actor, $issue, [], $content);
        $this->assertFalse($inbox->watch($recipient, $project['id'], $issue['id'])['watching']);
        $events->emit($actor, $issue, [], $content, $content);
        $this->assertSame(2, $inbox->unread($recipient)['issues'], 'Unchanged description mentions do not repeat.');
        $count = DB::table('issue_notifications')->count();
        $events->emit($actor, $issue, [], '@[self](member:'.$identity['user']['id'].')');
        $this->assertSame($count, DB::table('issue_notifications')->count());

        $inbox->read($recipient, 'issues', [$first['items'][0]['id']], null);
        $this->assertSame(1, $inbox->unread($recipient)['issues']);
        $inbox->read($recipient, 'issues', null, $first['loadedAt']);
        $this->assertSame(1, $inbox->unread($recipient)['issues'], 'A notification after the loaded cutoff stays unread.');
        foreach (['assigned', 'comment', 'status', 'status_important', 'epic'] as $kind) {
            $matrixIssue = [...$issue, 'assignee' => $user->id, 'createdBy' => $user->id];
            $previous = DB::table('issue_notifications')->count();
            $events->emit($actor, $matrixIssue, [['kind' => $kind, 'subject' => $kind, 'body' => 'matrix']]);
            $this->assertSame($previous + 1, DB::table('issue_notifications')->count());
            $latest = DB::table('issue_notifications')->orderByDesc('id')->first();
            $this->assertSame('assignee', $latest->reason);
            $this->assertSame($kind, $latest->kind);
        }
        $queries = [];
        DB::enableQueryLog();
        $inbox->page($recipient, 'all', false, 1, 20);
        $inbox->unread($recipient);
        $before = count(DB::getQueryLog());
        DB::flushQueryLog();
        for ($n = 0; $n < 25; $n++) {
            $events->emit($actor, $issue, [], $content);
        }
        DB::flushQueryLog();
        $inbox->page($recipient, 'all', false, 1, 20);
        $inbox->unread($recipient);
        $this->assertSame($before, count(DB::getQueryLog()), 'Query count does not grow with notifications.');
        DB::disableQueryLog();
        DB::table('project_members')->where('member_id', $member->id)->update(['removed_at' => now()]);
        $this->assertSame(0, $inbox->unread($recipient)['total']);
        $this->assertSame([], $inbox->page($recipient, 'all', false, 1, 20)['items']);
        $beforeDenied = DB::table('issue_notifications')->count();
        $events->emit($actor, [...$issue, 'assignee' => $user->id], [['kind' => 'assigned', 'subject' => 'denied', 'body' => 'denied']], $content);
        $this->assertSame($beforeDenied, DB::table('issue_notifications')->count());
        $this->assertSame(0, $inbox->read($recipient, 'issues', null, now()->toISOString())['updated']);
        DB::table('project_members')->where('member_id', $member->id)->update(['removed_at' => null]);
        $this->assertGreaterThan(0, $inbox->unread($recipient)['issues']);
        $this->getJson('/api/v1/inbox?perPage=51')->assertStatus(400);
        $this->getJson('/api/v1/inbox?page=502')->assertStatus(400);
        $this->postJson('/api/v1/inbox/read', ['ids' => array_map(fn () => (string) Str::uuid(), range(1, 101)), 'requestId' => (string) Str::uuid()])->assertStatus(400);
    }
}
