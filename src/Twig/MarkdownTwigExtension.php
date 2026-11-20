<?php

declare(strict_types=1);

namespace App\Twig;

use App\Service\MarkdownRenderer;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

final class MarkdownTwigExtension extends AbstractExtension
{
    public function __construct(private readonly MarkdownRenderer $renderer)
    {
    }

    /**
     * @return list<TwigFilter>
     */
    public function getFilters(): array
    {
        return [
            // "safe" ist hier vertretbar: der Renderer escaped Raw-HTML.
            new TwigFilter('markdown', $this->toHtml(...), ['is_safe' => ['html']]),
        ];
    }

    public function toHtml(string $markdown): string
    {
        return $this->renderer->toHtml($markdown);
    }
}
