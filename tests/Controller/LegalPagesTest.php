<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Tests\Support\DatabaseWebTestCase;

final class LegalPagesTest extends DatabaseWebTestCase
{
    public function testLegalPagesAreAvailableInEnglishAndLinkedInFooter(): void
    {
        $client = self::createClient();
        $client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('footer a[href="/imprint"]');
        self::assertSelectorExists('footer a[href="/privacy"]');
        self::assertSelectorExists('footer a[href="/terms"]');

        $client->request('GET', '/imprint');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Imprint');
        self::assertSelectorTextContains('body', 'Test Operator GmbH');
        self::assertSelectorTextContains('body', '+49 123 456789');
        self::assertSelectorTextContains('body', 'HRB 12345');
        self::assertSelectorExists('a[href="mailto:legal@example.test"]');

        $client->request('GET', '/privacy');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Privacy Policy');
        self::assertSelectorTextContains('body', 'Art. 6(1)(b) GDPR');
        self::assertSelectorTextContains('body', 'Test Hosting GmbH (EU)');
        self::assertSelectorTextContains('body', 'Eigenversand auf dem Server in der EU (kein Drittlandbezug)');

        $client->request('GET', '/terms');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Terms of Use');
        self::assertSelectorTextContains('body', 'German law applies');
        self::assertSelectorExists('a[href="/privacy"]');
    }

    public function testLegalPagesAreTranslatedInGerman(): void
    {
        $client = self::createClient();
        $client->request('GET', '/locale/de');
        $client->followRedirect();

        $client->request('GET', '/imprint');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Impressum');
        self::assertSelectorTextContains('body', 'Test Operator GmbH');
        self::assertSelectorTextContains('body', 'Anbieter');

        $client->request('GET', '/privacy');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Datenschutzerklärung');
        self::assertSelectorTextContains('body', 'Verantwortlicher');

        $client->request('GET', '/terms');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Nutzungsbedingungen');
        self::assertSelectorTextContains('body', 'Minderjährige');
    }
}
