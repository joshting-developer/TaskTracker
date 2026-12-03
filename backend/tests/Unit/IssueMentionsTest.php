<?php

namespace Tests\Unit;

use App\Services\IssueMentions;
use PHPUnit\Framework\TestCase;

/** 驗證通知功能的資格、輸入與狀態邊界。 */
class IssueMentionsTest extends TestCase
{
    /**
     * 驗證提及排除程式碼、引用及巢狀連結, 並去重與限制人數。
     *
     * @return void
     */
    public function test_explicit_mentions_skip_code_quotes_links_and_duplicates(): void
    {
        $parser = new IssueMentions;
        $markdown = "@[A](member:a) @[A](member:a) @plain\n"
            ."`@[inline](member:inline)`\n\n> @[quote](member:quote)\n\n"
            ."~~~\n@[code](member:code)\n~~~\n\n"
            ."[outer @[nested](member:nested)](https://example.test)\n";
        $this->assertSame(['a'], $parser->ids($markdown));
        $this->assertCount(20, $parser->ids(implode(' ', array_map(fn ($n) => "@[user](member:user-$n)", range(1, 25)))));
    }
}
