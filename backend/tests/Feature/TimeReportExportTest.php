<?php

namespace Tests\Feature;

use App\Models\TimeEntry;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** TimeReportExportTest：處理任務通知與設定的對應責任。 */
class TimeReportExportTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 驗證匯出排除作廢、加總一致及公式注入防護。
     *
     * @return void
     */
    public function test_export_excludes_voids_preserves_total_and_escapes_formulas(): void
    {
        $this->postJson('/api/auth/register', ['name' => '=member', 'email' => Str::uuid().'@example.test', 'password' => 'time-report-test', 'workspaceName' => 'exports'])->assertOk();
        $project = $this->postJson('/api/rpc/createProject', ['name' => '+project', 'code' => 'CSV', 'requestId' => (string) Str::uuid()])->assertOk()->json('data');
        $issue = $this->postJson('/api/rpc/createIssue', ['projectId' => $project['id'], 'title' => '@title', 'requestId' => (string) Str::uuid()])->assertOk()->json('data');
        foreach (['=SUM(A1)', '+formula', '-formula', '@formula', "\tnote", "plain, \"quoted\"\nnext"] as $note) {
            $this->postJson('/api/rpc/logTime', ['issueId' => $issue['id'], 'workDate' => '2026-11-13', 'minutes' => 15, 'note' => $note, 'requestId' => (string) Str::uuid()])->assertOk();
        }
        // Synthetic void fixture, never use a business database for this test.
        $void = TimeEntry::query()->firstOrFail()->replicate();
        $void->public_id = (string) Str::uuid();
        $void->voided_at = now();
        $void->save();
        $filters = ['startDate' => '2026-11-01', 'endDate' => '2026-11-30', 'projectId' => $project['id']];
        $summary = $this->getJson('/api/v1/time-report?'.http_build_query($filters))->assertOk()->json('data.summary');
        $response = $this->get('/api/v1/time-report/export?'.http_build_query($filters))->assertOk();
        $csv = $response->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $stream = fopen('php://temp', 'w+');
        fwrite($stream, substr($csv, 3));
        rewind($stream);
        $this->assertSame(['日期', '成員', '專案', '卡號', '標題', '分鐘', '說明'], fgetcsv($stream, escape: ''));
        $rows = [];
        while (($row = fgetcsv($stream, escape: '')) !== false) {
            $rows[] = $row;
        }
        fclose($stream);
        $this->assertCount($summary['entryCount'], $rows);
        $this->assertSame($summary['totalMinutes'], array_sum(array_map(fn ($row) => (int) $row[5], $rows)));
        $this->assertSame(90, $summary['totalMinutes']);
        foreach ($rows as $row) {
            $this->assertSame('2026-11-13', $row[0]);
            $this->assertSame("'=member", $row[1]);
            $this->assertSame("'+project", $row[2]);
            $this->assertSame("'@title", $row[4]);
        }
        $notes = array_column($rows, 6);
        $this->assertContains("'=SUM(A1)", $notes);
        foreach (["'+formula", "'-formula", "'@formula"] as $note) {
            $this->assertContains($note, $notes);
        }
        $this->assertContains("plain, \"quoted\"\nnext", $notes);
        $this->getJson('/api/v1/time-report/export?'.http_build_query([...$filters, 'projectId' => 'outside-scope']))->assertStatus(404);
        $this->getJson('/api/v1/time-report/export?'.http_build_query([...$filters, 'startDate' => '2020-01-01']))->assertStatus(400);
        WorkspaceMember::query()->update(['role' => 'user']);
        $this->getJson('/api/v1/time-report/export?'.http_build_query($filters))->assertStatus(403);
        $this->postJson('/api/auth/logout')->assertOk();
        $this->getJson('/api/v1/time-report/export?'.http_build_query($filters))->assertStatus(401);
    }
}
