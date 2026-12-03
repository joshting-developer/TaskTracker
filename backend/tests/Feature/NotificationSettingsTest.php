<?php

namespace Tests\Feature;

use App\Jobs\SendIssueMail;
use App\Models\Issue;
use App\Models\User;
use App\Models\WorkspaceMember;
use App\Repositories\IssueInboxRepository;
use App\Repositories\NotificationSettingsRepository;
use App\Repositories\RecordStore;
use App\Services\IssueMailDelivery;
use App\Services\NotificationSettings;
use App\Services\WorkspaceSmtp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

/** 驗證通知功能的資格、輸入與狀態邊界。 */
class NotificationSettingsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 驗證 SMTP 密碼不外洩、連線證明、版本與權限。
     *
     * @return void
     */
    public function test_smtp_secrets_verification_revision_and_permissions(): void
    {
        Mail::fake();
        Queue::fake();
        $platformMailer = config('mail.default');
        $identity = $this->postJson('/api/auth/register', ['name' => 'manager', 'email' => Str::uuid().'@example.test', 'password' => 'notification-test-password', 'workspaceName' => 'mail'])->assertOk()->json('data');
        $this->getJson('/api/v1/workspace/mail-settings')->assertOk()->assertJsonPath('data.enabled', false)->assertJsonPath('data.passwordSet', false);
        $secret = 'synthetic-smtp-secret';
        $input = ['host' => 'mailpit', 'port' => 1025, 'encryption' => 'none', 'username' => '', 'password' => $secret,
            'fromAddress' => 'sender@example.test', 'fromName' => 'team', 'enabled' => true, 'emailEvents' => ['assigned'],
            'expectedRevision' => 0, 'requestId' => (string) Str::uuid()];
        $this->putJson('/api/v1/workspace/mail-settings', $input)->assertStatus(400)->assertDontSee($secret, false);
        $this->mock(WorkspaceSmtp::class, function ($mock) use ($secret) {
            $mock->shouldReceive('test')->once()->withArgs(fn ($setting) => $setting->password === $secret);
        });
        $tested = $this->postJson('/api/v1/workspace/mail-settings/test', $input)->assertOk()->assertDontSee($secret, false);
        $input['expectedRevision'] = $tested->json('data.revision');
        $input['requestId'] = (string) Str::uuid();
        $saved = $this->putJson('/api/v1/workspace/mail-settings', $input)->assertOk()->assertJsonPath('data.enabled', true)->assertDontSee($secret, false);
        $this->putJson('/api/v1/workspace/mail-settings', $input)->assertOk()->assertExactJson($saved->json());
        $this->assertNotSame($secret, DB::table('workspace_mail_settings')->value('password'));
        $this->getJson('/api/v1/workspace/mail-settings')->assertOk()->assertDontSee($secret, false)->assertJsonMissingPath('data.password');
        $input['requestId'] = (string) Str::uuid();
        $this->putJson('/api/v1/workspace/mail-settings', $input)->assertStatus(409);
        $input['expectedRevision'] = $saved->json('data.revision');
        $input['host'] = 'changed.example.test';
        $input['requestId'] = (string) Str::uuid();
        $this->putJson('/api/v1/workspace/mail-settings', $input)->assertOk()->assertJsonPath('data.enabled', false);
        WorkspaceMember::where('user_id', $identity['user']['id'])->update(['role' => 'user']);
        $this->getJson('/api/v1/workspace/mail-settings')->assertStatus(403);
        $this->putJson('/api/v1/workspace/mail-settings', $input)->assertStatus(403);
        $this->assertStringNotContainsString($secret, serialize(new SendIssueMail(123)));
        $this->assertSame($platformMailer, config('mail.default'), 'Workspace SMTP never changes platform mail config.');
    }

    /**
     * 驗證專案設定版本、管理權限及 SMTP 網路限制。
     *
     * @return void
     */
    public function test_project_settings_revision_and_ssrf_policy(): void
    {
        $identity = $this->postJson('/api/auth/register', ['name' => 'owner', 'email' => Str::uuid().'@example.test', 'password' => 'notification-test-password', 'workspaceName' => 'mail'])->assertOk()->json('data');
        $project = $this->postJson('/api/rpc/createProject', ['name' => 'mail', 'code' => 'MAIL', 'requestId' => (string) Str::uuid()])->assertOk()->json('data');
        $path = '/api/v1/projects/'.$project['id'].'/notification-settings';
        $this->getJson($path)->assertOk()->assertJsonPath('data.disabledKinds', []);
        $input = ['disabledKinds' => ['comment'], 'expectedRevision' => 0, 'requestId' => (string) Str::uuid()];
        $saved = $this->putJson($path, $input)->assertOk()->assertJsonPath('data.revision', 1);
        $this->putJson($path, $input)->assertOk()->assertExactJson($saved->json());
        $input['requestId'] = (string) Str::uuid();
        $this->putJson($path, $input)->assertStatus(409);
        $p = DB::table('projects')->where('public_id', $project['id'])->first();
        $this->assertFalse(app(NotificationSettings::class)->enabledKind($p->workspace_id, $p->id, 'comment'));
        $this->assertTrue(app(NotificationSettings::class)->enabledKind($p->workspace_id, $p->id, 'assigned'));
        // 唯讀成員看得到專案, 但不能讀寫通知設定。
        $reader = User::create(['id' => (string) Str::uuid(), 'name' => 'reader', 'email' => Str::uuid().'@example.test', 'password' => Hash::make('notification-test-password')]);
        (new RecordStore)->forWorkspace($identity['workspace']['id'])->put('members', $reader->id, ['id' => $reader->id, 'name' => 'reader', 'email' => $reader->email, 'role' => 'user']);
        $revision = $this->postJson('/api/rpc/getProjectMembers', ['projectId' => $project['id']])->assertOk()->json('data.revision');
        $this->postJson('/api/rpc/setProjectMember', ['projectId' => $project['id'], 'userId' => $reader->id, 'roleId' => 'reader', 'expectedRevision' => $revision, 'requestId' => (string) Str::uuid()])->assertOk();
        Auth::logout();
        $this->postJson('/api/auth/login', ['email' => $reader->email, 'password' => 'notification-test-password'])->assertOk();
        $this->getJson($path)->assertStatus(403);
        $this->putJson($path, [...$input, 'requestId' => (string) Str::uuid()])->assertStatus(403);
        config(['app.env' => 'production']);
        foreach (['127.0.0.1', '10.0.0.1', '169.254.169.254', '::1', '::ffff:127.0.0.1'] as $host) {
            try {
                app(WorkspaceSmtp::class)->destination($host);
                $this->fail('Private destination accepted');
            } catch (\RuntimeException $error) {
                $this->assertSame('SMTP_HOST_REJECTED', $error->getMessage());
            }
        }
    }

    /**
     * 驗證寄送紀錄去重, 開關關閉後略過寄送。
     *
     * @return void
     */
    public function test_outbox_deduplicates_and_skips_delivery_when_switch_is_off(): void
    {
        Mail::fake();
        Queue::fake();
        $identity = $this->postJson('/api/auth/register', ['name' => 'owner', 'email' => Str::uuid().'@example.test', 'password' => 'notification-test-password', 'workspaceName' => 'mail'])->assertOk()->json('data');
        $project = $this->postJson('/api/rpc/createProject', ['name' => 'mail', 'code' => 'OUTBOX', 'requestId' => (string) Str::uuid()])->assertOk()->json('data');
        $issue = $this->postJson('/api/rpc/createIssue', ['projectId' => $project['id'], 'title' => 'mail', 'requestId' => (string) Str::uuid()])->assertOk()->json('data');
        $model = Issue::where('public_id', $issue['id'])->firstOrFail();
        $member = WorkspaceMember::where('user_id', $identity['user']['id'])->firstOrFail();
        $id = app(IssueInboxRepository::class)->insertNotification($model,
            (object) ['id' => $member->id, 'email' => $identity['user']['email']], $member->id, 'outbox', 'body', 'assigned', 'assignee');
        $settings = app(NotificationSettingsRepository::class);
        $setting = $settings->mail($member->workspace_id);
        $setting->fill(['host' => 'mailpit', 'port' => 1025, 'encryption' => 'none', 'password' => 'synthetic', 'from_address' => 'sender@example.test', 'enabled' => true]);
        $setting->verified_at = now();
        $setting->verified_fingerprint = app(NotificationSettings::class)->fingerprint($setting);
        $settings->save($setting, $member->id);
        config(['delivery.connection' => 'database']);
        $delivery = app(IssueMailDelivery::class);
        $delivery->enqueue($id);
        $delivery->enqueue($id);
        $this->assertSame(1, DB::table('issue_mail_deliveries')->where('issue_notification_id', $id)->count());
        $setting->enabled = false;
        $settings->save($setting, $member->id);
        $this->mock(WorkspaceSmtp::class, fn ($mock) => $mock->shouldNotReceive('mailer'));
        app(IssueMailDelivery::class)->deliver($id);
        $this->assertSame('skipped', DB::table('issue_mail_deliveries')->where('issue_notification_id', $id)->value('status'));
        $this->assertSame('skipped', DB::table('issue_notifications')->where('id', $id)->value('status'));
    }
}
