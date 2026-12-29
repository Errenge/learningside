<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Tests\Support\DatabaseWebTestCase;

final class SecurityHeadersTest extends DatabaseWebTestCase
{
    public function testSecurityHeadersAndNonceArePresentWithoutHstsInTestEnvironment(): void
    {
        $client = self::createClient();
        $client->request('GET', '/login');
        self::assertResponseIsSuccessful();

        $response = $client->getResponse();
        $csp = (string) $response->headers->get('Content-Security-Policy');
        self::assertStringContainsString("default-src 'self'", $csp);
        self::assertStringContainsString("script-src 'self' 'nonce-", $csp);
        self::assertStringContainsString("style-src 'self' 'nonce-", $csp);
        self::assertStringContainsString("frame-ancestors 'none'", $csp);
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        self::assertSame('strict-origin-when-cross-origin', $response->headers->get('Referrer-Policy'));
        self::assertSame('DENY', $response->headers->get('X-Frame-Options'));
        self::assertSame('camera=(), microphone=(), geolocation=()', $response->headers->get('Permissions-Policy'));
        self::assertNull($response->headers->get('Strict-Transport-Security'));

        self::assertSame(1, preg_match("/'nonce-([^']+)'/", $csp, $matches));
        $nonce = $matches[1] ?? '';
        self::assertNotSame('', $nonce);

        $content = (string) $response->getContent();
        self::assertStringContainsString('<meta name="csp-nonce" content="'.$nonce.'">', $content);
        self::assertStringNotContainsString('ga.jspm.io', $content);
        self::assertGreaterThan(0, preg_match_all('/<script\b([^>]*)>/', $content, $scriptMatches));
        foreach ($scriptMatches[1] as $attributes) {
            if (!str_contains($attributes, 'src=')) {
                self::assertStringContainsString('nonce="'.$nonce.'"', $attributes);
            }
        }

        $client->request('GET', '/login');
        self::assertResponseIsSuccessful();
        $secondCsp = (string) $client->getResponse()->headers->get('Content-Security-Policy');
        self::assertSame(1, preg_match("/'nonce-([^']+)'/", $secondCsp, $secondMatches));
        $secondNonce = $secondMatches[1] ?? '';
        self::assertNotSame('', $secondNonce);
        self::assertNotSame($nonce, $secondNonce);
    }

    public function testErrorResponseStillContainsSecurityHeadersAndMatchingNonce(): void
    {
        $client = self::createClient(['debug' => false]);
        $client->request('GET', '/this-page-does-not-exist');

        self::assertResponseStatusCodeSame(404);
        $response = $client->getResponse();
        $csp = (string) $response->headers->get('Content-Security-Policy');
        self::assertStringContainsString("script-src 'self' 'nonce-", $csp);
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        self::assertSame(1, preg_match("/'nonce-([^']+)'/", $csp, $matches));
        $nonce = $matches[1] ?? '';
        self::assertNotSame('', $nonce);

        $content = (string) $response->getContent();
        self::assertStringContainsString('nonce="'.$nonce.'"', $content);
    }
}
