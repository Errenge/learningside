<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\DailyFact;
use App\Enum\ContentSource;
use App\Enum\ContentStatus;
use App\Repository\DailyFactRepository;
use App\Tests\Support\AdminWebTestCase;

final class AdminFactControllerTest extends AdminWebTestCase
{
    public function testFactIndexShowsAllAndFiltersByStatus(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);
        $this->createFact('pending-fact', ContentStatus::Submitted);
        $this->createFact('draft-fact', ContentStatus::Draft);

        $client->request('GET', '/admin/facts');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'pending-fact');
        self::assertSelectorTextContains('body', 'draft-fact');

        $client->request('GET', '/admin/facts?status=submitted');
        self::assertResponseIsSuccessful();
        $content = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('pending-fact', $content);
        self::assertStringNotContainsString('draft-fact', $content);
    }

    public function testFactCanBeCreatedAsDraftAndSubmitted(): void
    {
        $client = self::createClient();
        $staff = $this->actingAsStaff($client);
        $profession = $this->createProfession();

        $crawler = $client->request('GET', '/admin/facts/new');
        $client->submit($crawler->filter('form[name="fact_create"]')->form(), [
            'fact_create[key]' => 'neuer-fakt',
            'fact_create[profession]' => $profession->getId()->toRfc4122(),
            'fact_create[text]' => 'Ein neuer Fakt.',
            'fact_create[source]' => 'Quelle',
            'fact_create[sourceUrl]' => 'https://example.com/quelle',
            'fact_create[active]' => true,
        ]);

        $this->entityManager()->clear();
        $fact = $this->facts()->findOneByKey('neuer-fakt');
        self::assertInstanceOf(DailyFact::class, $fact);
        $baseUrl = '/admin/facts/'.$fact->getId()->toRfc4122();
        $editUrl = $baseUrl.'/edit';
        self::assertResponseRedirects($editUrl);

        self::assertSame(ContentStatus::Draft, $fact->getStatus());
        self::assertSame(ContentSource::Human, $fact->getOrigin());
        self::assertTrue($fact->isActive());
        self::assertSame('https://example.com/quelle', $fact->getSourceUrl());
        self::assertSame($profession->getId()->toRfc4122(), $fact->getProfession()?->getId()->toRfc4122());
        self::assertNotNull($fact->getCreatedBy());
        self::assertSame($staff->getEmail(), $fact->getCreatedBy()->getEmail());

        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Fact created as draft.');

        $crawler = $client->request('GET', $editUrl);
        $client->submit($crawler->filter('form[action="'.$baseUrl.'/submit"]')->form());

        self::assertResponseRedirects($editUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Fact submitted for review.');

        $this->entityManager()->clear();
        $reloaded = $this->facts()->findOneById($fact->getId()->toRfc4122());
        self::assertInstanceOf(DailyFact::class, $reloaded);
        self::assertSame(ContentStatus::Submitted, $reloaded->getStatus());
    }

    public function testDuplicateFactKeyIsRejected(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);
        $this->createFact('php-1995');

        $crawler = $client->request('GET', '/admin/facts/new');
        $client->submit($crawler->filter('form[name="fact_create"]')->form(), [
            'fact_create[key]' => 'php-1995',
            'fact_create[text]' => 'Doppelt',
            'fact_create[source]' => 'Quelle',
            'fact_create[origin]' => 'ai',
            'fact_create[active]' => true,
        ]);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'already exists');
        self::assertSame(1, $this->facts()->count([]));
    }

    public function testFactCanBePublishedAndRejectedWithReason(): void
    {
        $client = self::createClient();
        $staff = $this->actingAsStaff($client);
        $toPublish = $this->createFact('publish-fact', ContentStatus::Submitted);
        $toReject = $this->createFact('reject-fact', ContentStatus::Submitted);

        $publishBase = '/admin/facts/'.$toPublish->getId()->toRfc4122();
        $publishUrl = $publishBase.'/edit';
        $crawler = $client->request('GET', $publishUrl);
        $client->submit($crawler->filter('form[action="'.$publishBase.'/publish"]')->form());

        self::assertResponseRedirects($publishUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Fact published.');

        $this->entityManager()->clear();
        $published = $this->facts()->findOneById($toPublish->getId()->toRfc4122());
        self::assertInstanceOf(DailyFact::class, $published);
        self::assertSame(ContentStatus::Published, $published->getStatus());
        self::assertNotNull($published->getReviewedBy());
        self::assertSame($staff->getEmail(), $published->getReviewedBy()->getEmail());
        self::assertNotNull($published->getReviewedAt());
        self::assertNull($published->getReviewNote());

        $rejectUrl = '/admin/facts/'.$toReject->getId()->toRfc4122().'/edit';
        $crawler = $client->request('GET', $rejectUrl);
        $client->submit($crawler->filter('form[name="reject_content"]')->form(), [
            'reject_content[reason]' => 'Quelle fehlt.',
        ]);

        self::assertResponseRedirects($rejectUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Fact rejected.');
        self::assertSelectorTextContains('body', 'Quelle fehlt.');

        $this->entityManager()->clear();
        $rejected = $this->facts()->findOneById($toReject->getId()->toRfc4122());
        self::assertInstanceOf(DailyFact::class, $rejected);
        self::assertSame(ContentStatus::Rejected, $rejected->getStatus());
        self::assertSame('Quelle fehlt.', $rejected->getReviewNote());
        self::assertNotNull($rejected->getReviewedBy());
        self::assertNotNull($rejected->getReviewedAt());
    }

    public function testRejectWithoutReasonShowsValidationError(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);
        $fact = $this->createFact('reject-empty', ContentStatus::Submitted);
        $editUrl = '/admin/facts/'.$fact->getId()->toRfc4122().'/edit';

        $crawler = $client->request('GET', $editUrl);
        $client->submit($crawler->filter('form[name="reject_content"]')->form(), [
            'reject_content[reason]' => '',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Please enter a rejection reason.');

        $this->entityManager()->clear();
        $reloaded = $this->facts()->findOneById($fact->getId()->toRfc4122());
        self::assertInstanceOf(DailyFact::class, $reloaded);
        self::assertSame(ContentStatus::Submitted, $reloaded->getStatus());
    }

    public function testFactEditValidatesInput(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);
        $fact = $this->createFact('validation-fact', ContentStatus::Submitted);
        $editUrl = '/admin/facts/'.$fact->getId()->toRfc4122().'/edit';

        $crawler = $client->request('GET', $editUrl);
        $client->submit($crawler->filter('form[name="fact_edit"]')->form(), [
            'fact_edit[text]' => '',
            'fact_edit[source]' => 'Quelle',
            'fact_edit[sourceUrl]' => 'javascript:alert(1)',
            'fact_edit[origin]' => 'ai',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Please enter the fact text.');
        self::assertSelectorTextContains('body', 'valid http(s) URL');
        self::assertSame(ContentStatus::Submitted, $this->facts()->findOneById($fact->getId()->toRfc4122())?->getStatus());
    }

    public function testEditingPublishedFactRequiresNewReviewAndClearsSourceUrl(): void
    {
        $client = self::createClient();
        $staff = $this->actingAsStaff($client);
        $fact = $this->createFact('published-edit', ContentStatus::Published);
        $fact->setSourceUrl('https://example.com/old');
        $fact->setReviewedBy($staff);
        $fact->setReviewedAt(new \DateTimeImmutable('2026-01-01'));
        $fact->setReviewNote('Old note');
        $this->entityManager()->flush();
        $editUrl = '/admin/facts/'.$fact->getId()->toRfc4122().'/edit';

        $crawler = $client->request('GET', $editUrl);
        $client->submit($crawler->filter('form[name="fact_edit"]')->form(), [
            'fact_edit[text]' => 'Neuer Text',
            'fact_edit[source]' => 'Neue Quelle',
            'fact_edit[sourceUrl]' => '',
            'fact_edit[origin]' => 'human',
            'fact_edit[active]' => true,
        ]);

        self::assertResponseRedirects($editUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Fact updated.');
        self::assertSelectorTextContains('body', 'must be reviewed again');

        $this->entityManager()->clear();
        $reloaded = $this->facts()->findOneById($fact->getId()->toRfc4122());
        self::assertInstanceOf(DailyFact::class, $reloaded);
        self::assertSame(ContentStatus::Submitted, $reloaded->getStatus());
        self::assertSame('Neuer Text', $reloaded->getText());
        self::assertSame('Neue Quelle', $reloaded->getSource());
        self::assertNull($reloaded->getSourceUrl());
        self::assertSame(ContentSource::Human, $reloaded->getOrigin());
        self::assertNull($reloaded->getReviewedBy());
        self::assertNull($reloaded->getReviewedAt());
        self::assertNull($reloaded->getReviewNote());
    }

    public function testTogglingActiveOnPublishedFactKeepsItPublished(): void
    {
        $client = self::createClient();
        $staff = $this->actingAsStaff($client);
        $fact = $this->createFact('published-toggle', ContentStatus::Published);
        $fact->setReviewedBy($staff);
        $fact->setReviewedAt(new \DateTimeImmutable('2026-01-01'));
        $this->entityManager()->flush();
        $editUrl = '/admin/facts/'.$fact->getId()->toRfc4122().'/edit';

        $crawler = $client->request('GET', $editUrl);
        $client->submit($crawler->filter('form[name="fact_edit"]')->form(), [
            'fact_edit[text]' => 'Text published-toggle',
            'fact_edit[source]' => 'Source',
            'fact_edit[sourceUrl]' => '',
            'fact_edit[origin]' => 'ai',
            'fact_edit[active]' => false,
        ]);

        self::assertResponseRedirects($editUrl);

        $this->entityManager()->clear();
        $reloaded = $this->facts()->findOneById($fact->getId()->toRfc4122());
        self::assertInstanceOf(DailyFact::class, $reloaded);
        self::assertSame(ContentStatus::Published, $reloaded->getStatus());
        self::assertFalse($reloaded->isActive());
        self::assertNotNull($reloaded->getReviewedBy());
    }

    public function testWorkflowActionsRequireCsrfPostAndValidTransition(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);
        $fact = $this->createFact('csrf-fact', ContentStatus::Submitted);
        $id = $fact->getId()->toRfc4122();
        $baseUrl = '/admin/facts/'.$id;
        $editUrl = $baseUrl.'/edit';

        $client->request('POST', '/admin/facts/'.$id.'/publish', ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);

        $client->request('POST', '/admin/facts/'.$id.'/submit', ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);

        $client->request('GET', '/admin/facts/'.$id.'/publish');
        self::assertResponseStatusCodeSame(405);

        $client->request('POST', $editUrl, [
            'reject_content' => ['reason' => 'Invalid CSRF', '_token' => 'invalid'],
        ]);
        self::assertResponseStatusCodeSame(422);
        $this->entityManager()->clear();
        $stillSubmitted = $this->facts()->findOneById($id);
        self::assertInstanceOf(DailyFact::class, $stillSubmitted);
        self::assertSame(ContentStatus::Submitted, $stillSubmitted->getStatus());

        $crawler = $client->request('GET', $editUrl);
        $token = $crawler->filter('form[action="'.$baseUrl.'/publish"] input[name="_token"]')->attr('value');
        self::assertIsString($token);

        $client->request('POST', '/admin/facts/'.$id.'/publish', ['_token' => $token]);
        self::assertResponseRedirects($editUrl);

        $client->request('POST', '/admin/facts/'.$id.'/publish', ['_token' => $token]);
        self::assertResponseRedirects($editUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'not allowed for the current status');
    }

    public function testUnknownFactReturnsNotFound(): void
    {
        $client = self::createClient();
        $this->actingAsStaff($client);

        $client->request('GET', '/admin/facts/not-a-uuid/edit');
        self::assertResponseStatusCodeSame(404);

        $client->request('GET', '/admin/facts/00000000-0000-4000-8000-000000000000/edit');
        self::assertResponseStatusCodeSame(404);

        $client->request('POST', '/admin/facts/not-a-uuid/publish', ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(404);
    }

    private function facts(): DailyFactRepository
    {
        $repository = self::getContainer()->get(DailyFactRepository::class);
        self::assertInstanceOf(DailyFactRepository::class, $repository);

        return $repository;
    }
}
