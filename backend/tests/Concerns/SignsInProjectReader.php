<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Repositories\RecordStore;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** 走產品流程建立專案唯讀成員並改用他登入；直接改 project_members 會讀到同一測試 app 已載入的成員資料 */
trait SignsInProjectReader
{
    /**
     * 目前登入者把新成員設為唯讀, 再登出改用該成員登入。
     *
     * @param  string  $workspaceId  工作空間公開ID
     * @param  string  $projectId  專案公開ID
     * @return User 唯讀成員
     */
    private function signInProjectReader(string $workspaceId, string $projectId): User
    {
        $reader = User::create(['id' => (string) Str::uuid(), 'name' => 'reader', 'email' => Str::uuid().'@example.test', 'password' => Hash::make('project-reader-password')]);
        (new RecordStore)->forWorkspace($workspaceId)->put('members', $reader->id, ['id' => $reader->id, 'name' => 'reader', 'email' => $reader->email, 'role' => 'user']);
        $revision = $this->postJson('/api/rpc/getProjectMembers', ['projectId' => $projectId])->assertOk()->json('data.revision');
        $this->postJson('/api/rpc/setProjectMember', ['projectId' => $projectId, 'userId' => $reader->id, 'roleId' => 'reader', 'expectedRevision' => $revision, 'requestId' => (string) Str::uuid()])->assertOk();
        Auth::logout();
        $this->postJson('/api/auth/login', ['email' => $reader->email, 'password' => 'project-reader-password'])->assertOk();

        return $reader;
    }
}
