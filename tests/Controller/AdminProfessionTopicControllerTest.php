<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Profession;
use App\Entity\Topic;
use App\Enum\TopicArea;
use App\Repository\ProfessionRepository;
use App\Repository\TopicRepository;
use App\Tests\Support\AdminWebTestCase;

final class AdminProfessionTopicControllerTest extends AdminWebTestCase
{
    public function testProfessionCanBeCreatedAndEdited(): void
    {
        $client = self::createClient();
        $this->createStaff();
        $this->login($client, 'staff@example.com', 'SicheresPasswort1!');
        $client->followRedirect();

        $crawler = $client->request('GET', '/admin/professions/new');
        $client->submit($crawler->filter('form[name="profession"]')->form(), [
            'profession[slug]' => 'neuer-beruf',
            'profession[name]' => 'Neuer Beruf',
            'profession[description]' => 'Beschreibung',
        ]);

        self::assertResponseRedirects('/admin/professions');
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Profession created.');

        $this->entityManager()->clear();
        $profession = $this->professions()->findOneBySlug('neuer-beruf');
        self::assertInstanceOf(Profession::class, $profession);
        self::assertSame('Neuer Beruf', $profession->getName());
        self::assertSame('Beschreibung', $profession->getDescription());
        self::assertTrue($profession->isActive());

        $editUrl = '/admin/professions/'.$profession->getId()->toRfc4122().'/edit';
        $crawler = $client->request('GET', $editUrl);
        self::assertSelectorExists('input[name="profession[slug]"][disabled]');

        $client->submit($crawler->filter('form[name="profession"]')->form(), [
            'profession[name]' => 'Umbenannt',
            'profession[description]' => '',
            'profession[active]' => false,
        ]);

        self::assertResponseRedirects($editUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Profession updated.');

        $this->entityManager()->clear();
        $reloaded = $this->professions()->findOneBySlug('neuer-beruf');
        self::assertInstanceOf(Profession::class, $reloaded);
        self::assertSame('Umbenannt', $reloaded->getName());
        self::assertNull($reloaded->getDescription());
        self::assertFalse($reloaded->isActive());
    }

    public function testDuplicateProfessionSlugIsRejected(): void
    {
        $client = self::createClient();
        $this->createStaff();
        $this->login($client, 'staff@example.com', 'SicheresPasswort1!');
        $this->createProfession('fachinformatiker-ae', 'FIAE');

        $crawler = $client->request('GET', '/admin/professions/new');
        $client->submit($crawler->filter('form[name="profession"]')->form(), [
            'profession[slug]' => 'fachinformatiker-ae',
            'profession[name]' => 'Duplicate',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'already exists');
        self::assertSame(1, $this->professions()->count([]));
    }

    public function testTopicCanBeCreatedAndEdited(): void
    {
        $client = self::createClient();
        $this->createStaff();
        $this->login($client, 'staff@example.com', 'SicheresPasswort1!');
        $client->followRedirect();

        $profession = $this->createProfession();

        $crawler = $client->request('GET', '/admin/topics/new');
        $form = $crawler->filter('form[name="topic"]')->form();
        $client->submit($form, [
            'topic[profession]' => $profession->getId()->toRfc4122(),
            'topic[area]' => 'school',
            'topic[slug]' => 'lf-06',
            'topic[title]' => 'LF6',
            'topic[description]' => 'Beschreibung',
            'topic[lfNumber]' => '6',
            'topic[sortOrder]' => '20',
        ]);

        $this->entityManager()->clear();
        $topic = $this->topics()->findOneByProfessionAndSlug($profession, 'lf-06');
        self::assertInstanceOf(Topic::class, $topic);
        self::assertResponseRedirects('/admin/topics/'.$topic->getId()->toRfc4122().'/edit');

        $editUrl = '/admin/topics/'.$topic->getId()->toRfc4122().'/edit';
        $crawler = $client->request('GET', $editUrl);
        self::assertSelectorExists('select[name="topic[profession]"][disabled]');
        self::assertSelectorExists('input[name="topic[slug]"][disabled]');

        $client->submit($crawler->filter('form[name="topic"]')->form(), [
            'topic[area]' => 'company',
            'topic[title]' => 'LF6 neu',
            'topic[description]' => '',
            'topic[lfNumber]' => '',
            'topic[sortOrder]' => '99',
        ]);

        self::assertResponseRedirects($editUrl);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Topic updated.');

        $this->entityManager()->clear();
        $reloaded = $this->topics()->findOneByProfessionAndSlug($profession, 'lf-06');
        self::assertInstanceOf(Topic::class, $reloaded);
        self::assertSame('LF6 neu', $reloaded->getTitle());
        self::assertSame(TopicArea::Company, $reloaded->getArea());
        self::assertNull($reloaded->getDescription());
        self::assertNull($reloaded->getLfNumber());
        self::assertSame(99, $reloaded->getSortOrder());
        self::assertSame('lf-06', $reloaded->getSlug());
        self::assertSame($profession->getId()->toRfc4122(), $reloaded->getProfession()->getId()->toRfc4122());
    }

    public function testTopicRequiresValidAndUniqueSlugPerProfession(): void
    {
        $client = self::createClient();
        $this->createStaff();
        $this->login($client, 'staff@example.com', 'SicheresPasswort1!');
        $profession = $this->createProfession();
        $this->createTopic($profession, 'lf-05', 'LF5');

        $crawler = $client->request('GET', '/admin/topics/new');
        $client->submit($crawler->filter('form[name="topic"]')->form(), [
            'topic[profession]' => $profession->getId()->toRfc4122(),
            'topic[area]' => 'school',
            'topic[slug]' => 'lf-05',
            'topic[title]' => 'Duplicate',
            'topic[sortOrder]' => '0',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'already has a topic');
        self::assertSame(1, $this->topics()->count([]));

        $crawler = $client->request('GET', '/admin/topics/new');
        $client->submit($crawler->filter('form[name="topic"]')->form(), [
            'topic[profession]' => $profession->getId()->toRfc4122(),
            'topic[area]' => 'school',
            'topic[slug]' => 'Invalid Slug',
            'topic[title]' => 'Invalid',
            'topic[sortOrder]' => '0',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'lowercase letters');
        self::assertSame(1, $this->topics()->count([]));
    }

    public function testUnknownIdsReturnNotFound(): void
    {
        $client = self::createClient();
        $this->createStaff();
        $this->login($client, 'staff@example.com', 'SicheresPasswort1!');

        $client->request('GET', '/admin/professions/not-a-uuid/edit');
        self::assertResponseStatusCodeSame(404);

        $client->request('GET', '/admin/topics/not-a-uuid/edit');
        self::assertResponseStatusCodeSame(404);
    }

    private function professions(): ProfessionRepository
    {
        $repository = self::getContainer()->get(ProfessionRepository::class);
        self::assertInstanceOf(ProfessionRepository::class, $repository);

        return $repository;
    }

    private function topics(): TopicRepository
    {
        $repository = self::getContainer()->get(TopicRepository::class);
        self::assertInstanceOf(TopicRepository::class, $repository);

        return $repository;
    }
}
