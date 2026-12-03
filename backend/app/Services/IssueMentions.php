<?php

namespace App\Services;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\BlockQuote;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Parser\MarkdownParser;

/** 解析明確的 Markdown 成員提及連結。 */
class IssueMentions
{
    /**
     * 解析 Markdown 的明確提及連結, 排除程式碼與引用且最多二十人。
     *
     * @param  string  $markdown  Markdown 原文
     * @return list<string>
     */
    public function ids(string $markdown): array
    {
        $environment = new Environment;
        $environment->addExtension(new CommonMarkCoreExtension);
        $document = (new MarkdownParser($environment))->parse($markdown);
        $ids = [];
        $walker = $document->walker();
        while ($event = $walker->next()) {
            $node = $event->getNode();
            if (! $event->isEntering() || ! $node instanceof Link || ! preg_match('/^member:([A-Za-z0-9-]{1,200})$/D', $node->getUrl(), $match)) {
                continue;
            }
            $previous = $node->previous();
            $literal = $previous instanceof Text ? $previous->getLiteral() : '';
            if (! str_ends_with($literal, '@')) {
                continue;
            }
            $next = $node->next();
            if (substr_count($literal, '[') > substr_count($literal, ']')
                && $next instanceof Text && str_starts_with($next->getLiteral(), '](')) {
                continue;
            }
            for ($parent = $node->parent(); $parent !== null; $parent = $parent->parent()) {
                if ($parent instanceof BlockQuote || $parent instanceof Link) {
                    continue 2;
                }
            }
            $ids[$match[1]] = true;
            if (count($ids) === 20) {
                break;
            }
        }

        return array_keys($ids);
    }
}
