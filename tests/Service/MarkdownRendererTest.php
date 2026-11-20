<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\MarkdownRenderer;
use PHPUnit\Framework\TestCase;

final class MarkdownRendererTest extends TestCase
{
    private MarkdownRenderer $renderer;

    protected function setUp(): void
    {
        $this->renderer = new MarkdownRenderer();
    }

    public function testRendersHeadingsAndEmphasis(): void
    {
        $html = $this->renderer->toHtml("## Titel\n\n**fett** und *kursiv*");

        self::assertStringContainsString('<h2>Titel</h2>', $html);
        self::assertStringContainsString('<strong>fett</strong>', $html);
        self::assertStringContainsString('<em>kursiv</em>', $html);
    }

    public function testEscapesRawHtml(): void
    {
        $html = $this->renderer->toHtml('<script>alert("xss")</script>');

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
    }

    public function testEscapesHtmlInsideMarkdown(): void
    {
        $html = $this->renderer->toHtml('Normaler Text <img src=x onerror=alert(1)>');

        self::assertStringNotContainsString('<img', $html);
        self::assertStringContainsString('&lt;img', $html);
    }

    public function testRendersCodeBlocks(): void
    {
        $html = $this->renderer->toHtml("```php\necho 'hi';\n```");

        self::assertStringContainsString('<pre>', $html);
        self::assertStringContainsString('<code', $html);
        self::assertStringContainsString("echo 'hi';", $html);
    }

    public function testRendersTables(): void
    {
        $html = $this->renderer->toHtml("| A | B |\n|---|---|\n| 1 | 2 |");

        self::assertStringContainsString('<table>', $html);
        self::assertStringContainsString('<td>1</td>', $html);
    }

    public function testDisablesUnsafeLinks(): void
    {
        $html = $this->renderer->toHtml('[klick](javascript:alert(1))');

        self::assertStringNotContainsString('javascript:', $html);
    }
}
