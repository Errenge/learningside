<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Tests\Support\DatabaseWebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class ErrorPagesTest extends DatabaseWebTestCase
{
    public function testNotFoundUsesCustomPageWithoutTechnicalDetails(): void
    {
        $client = self::createClient(['debug' => false]);
        $client->request('GET', '/this-page-does-not-exist');

        self::assertResponseStatusCodeSame(404);
        self::assertSelectorTextContains('h1', 'Page not found');
        self::assertSelectorExists('a[href="/"]');
        $content = (string) $client->getResponse()->getContent();
        self::assertStringNotContainsString('Stack trace', $content);
        self::assertStringNotContainsString('Exception', $content);
    }

    public function testGenericErrorTemplateHidesTechnicalDetails(): void
    {
        self::createClient();
        $requestStack = self::getContainer()->get('request_stack');
        self::assertInstanceOf(RequestStack::class, $requestStack);
        $requestStack->push(Request::create('/'));

        try {
            $twig = self::getContainer()->get('twig');
            self::assertInstanceOf(\Twig\Environment::class, $twig);
            $html = $twig->render('bundles/TwigBundle/Exception/error.html.twig', [
                'status_code' => 500,
                'status_text' => 'Internal Server Error',
            ]);
        } finally {
            $requestStack->pop();
        }

        self::assertStringContainsString('Something went wrong', $html);
        self::assertStringContainsString('500', $html);
        self::assertStringNotContainsString('Stack trace', $html);
        self::assertStringNotContainsString('Exception', $html);
    }

    public function testTooManyRequestsTemplateHidesTechnicalDetails(): void
    {
        self::createClient();
        $requestStack = self::getContainer()->get('request_stack');
        self::assertInstanceOf(RequestStack::class, $requestStack);
        $requestStack->push(Request::create('/'));

        try {
            $twig = self::getContainer()->get('twig');
            self::assertInstanceOf(\Twig\Environment::class, $twig);
            $html = $twig->render('bundles/TwigBundle/Exception/error429.html.twig', [
                'status_code' => 429,
                'status_text' => 'Too Many Requests',
            ]);
        } finally {
            $requestStack->pop();
        }

        self::assertStringContainsString('Too many requests', $html);
        self::assertStringContainsString('429', $html);
        self::assertStringNotContainsString('Stack trace', $html);
        self::assertStringNotContainsString('Exception', $html);
    }
}
