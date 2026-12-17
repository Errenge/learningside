<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\ImportFactsCommand;
use App\Entity\DailyFact;
use App\Entity\Profession;
use App\Enum\ContentSource;
use App\Enum\ContentStatus;
use App\Repository\DailyFactRepository;
use App\Tests\Support\DatabaseKernelTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class ImportFactsCommandTest extends DatabaseKernelTestCase
{
    private string $fixtureDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fixtureDir = \dirname(__DIR__, 2).'/var/test-facts';
        if (!is_dir($this->fixtureDir)) {
            mkdir($this->fixtureDir, 0777, true);
        }

        $entityManager = $this->service(EntityManagerInterface::class);
        $profession = new Profession('fachinformatiker-ae', 'FIAE');
        $entityManager->persist($profession);
        $entityManager->flush();
    }

    protected function tearDown(): void
    {
        foreach (glob($this->fixtureDir.'/*.yaml') ?: [] as $file) {
            unlink($file);
        }

        if (is_dir($this->fixtureDir)) {
            rmdir($this->fixtureDir);
        }

        parent::tearDown();
    }

    public function testImportsFactsAsSubmittedContent(): void
    {
        $file = $this->writeFixture('valid.yaml', $this->validYaml());

        $tester = new CommandTester($this->service(ImportFactsCommand::class));
        self::assertSame(Command::SUCCESS, $tester->execute(['path' => $file]));

        $fact = $this->facts()->findOneByKey('php-1995');
        self::assertNotNull($fact);
        self::assertSame(ContentStatus::Submitted, $fact->getStatus());
        self::assertSame(ContentSource::Ai, $fact->getOrigin());
        self::assertSame('PHP.net', $fact->getSource());
        self::assertSame('https://www.php.net/manual/en/history.php', $fact->getSourceUrl());
        self::assertSame('fachinformatiker-ae', $fact->getProfession()?->getSlug());
        self::assertTrue($fact->isActive());
    }

    public function testImportIsIdempotentAndKeepsPublishedState(): void
    {
        $file = $this->writeFixture('valid.yaml', $this->validYaml());

        $this->runImport($file);

        $fact = $this->facts()->findOneByKey('php-1995');
        self::assertInstanceOf(DailyFact::class, $fact);
        $fact->setStatus(ContentStatus::Published);
        $this->service(EntityManagerInterface::class)->flush();

        $secondRun = new CommandTester($this->service(ImportFactsCommand::class));
        self::assertSame(Command::SUCCESS, $secondRun->execute(['path' => $file]));

        $this->service(EntityManagerInterface::class)->clear();
        $reloaded = $this->facts()->findOneByKey('php-1995');
        self::assertInstanceOf(DailyFact::class, $reloaded);
        self::assertSame(ContentStatus::Published, $reloaded->getStatus());
        self::assertSame(1, $this->facts()->count([]));
        self::assertMatchesRegularExpression('/0\s+0\s+0/', $secondRun->getDisplay());
    }

    public function testChangedOriginOfPublishedFactRequiresNewReview(): void
    {
        $file = $this->writeFixture('valid.yaml', $this->validYaml());
        $this->runImport($file);

        $fact = $this->facts()->findOneByKey('php-1995');
        self::assertInstanceOf(DailyFact::class, $fact);
        $fact->setStatus(ContentStatus::Published);
        $this->service(EntityManagerInterface::class)->flush();

        $this->writeFixture('valid.yaml', str_replace('origin: ai', 'origin: human', $this->validYaml()));
        $this->runImport($file);

        $this->service(EntityManagerInterface::class)->clear();
        $reloaded = $this->facts()->findOneByKey('php-1995');
        self::assertInstanceOf(DailyFact::class, $reloaded);
        self::assertSame(ContentStatus::Submitted, $reloaded->getStatus());
        self::assertSame(ContentSource::Human, $reloaded->getOrigin());
        self::assertNull($reloaded->getReviewedBy());
    }

    public function testChangedProfessionOfPublishedFactRequiresNewReview(): void
    {
        $entityManager = $this->service(EntityManagerInterface::class);
        $entityManager->persist(new Profession('other-profession', 'Other'));
        $entityManager->flush();

        $file = $this->writeFixture('valid.yaml', $this->validYaml());
        $this->runImport($file);

        $fact = $this->facts()->findOneByKey('php-1995');
        self::assertInstanceOf(DailyFact::class, $fact);
        $fact->setStatus(ContentStatus::Published);
        $entityManager->flush();

        $this->writeFixture('valid.yaml', str_replace('profession: fachinformatiker-ae', 'profession: other-profession', $this->validYaml()));
        $this->runImport($file);

        $entityManager->clear();
        $reloaded = $this->facts()->findOneByKey('php-1995');
        self::assertInstanceOf(DailyFact::class, $reloaded);
        self::assertSame(ContentStatus::Submitted, $reloaded->getStatus());
        self::assertNull($reloaded->getReviewedBy());
        self::assertSame('other-profession', $reloaded->getProfession()?->getSlug());
    }

    public function testRejectsDuplicateKeysWithinImport(): void
    {
        $duplicate = $this->validYaml()."\n  - key: php-1995\n    text: \"Doppelt.\"\n    source: \"PHP.net\"\n";
        $file = $this->writeFixture('duplicate.yaml', $duplicate);

        $tester = new CommandTester($this->service(ImportFactsCommand::class));
        $exitCode = $tester->execute(['path' => $file]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('duplicate fact key', $tester->getDisplay());
        self::assertNull($this->facts()->findOneByKey('php-1995'));
    }

    public function testChangedPublishedFactRequiresNewReview(): void
    {
        $file = $this->writeFixture('valid.yaml', $this->validYaml());
        $this->runImport($file);

        $fact = $this->facts()->findOneByKey('php-1995');
        self::assertInstanceOf(DailyFact::class, $fact);
        $fact->setStatus(ContentStatus::Published);
        $this->service(EntityManagerInterface::class)->flush();

        $this->writeFixture('valid.yaml', str_replace('Rasmus Lerdorf', 'Rasmus Lerdorf (korrigiert)', $this->validYaml()));
        $this->runImport($file);

        $this->service(EntityManagerInterface::class)->clear();
        $reloaded = $this->facts()->findOneByKey('php-1995');
        self::assertInstanceOf(DailyFact::class, $reloaded);
        self::assertSame(ContentStatus::Submitted, $reloaded->getStatus());
        self::assertNull($reloaded->getReviewedBy());
    }

    public function testRejectsInvalidKey(): void
    {
        $yaml = str_replace('key: php-1995', 'key: "Ungültig!"', $this->validYaml());
        $file = $this->writeFixture('bad-key.yaml', $yaml);

        $tester = new CommandTester($this->service(ImportFactsCommand::class));
        $exitCode = $tester->execute(['path' => $file]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('fact key', $tester->getDisplay());
    }

    public function testRejectsUnknownProfession(): void
    {
        $yaml = str_replace('profession: fachinformatiker-ae', 'profession: unbekannt', $this->validYaml());
        $file = $this->writeFixture('bad-profession.yaml', $yaml);

        $tester = new CommandTester($this->service(ImportFactsCommand::class));
        $exitCode = $tester->execute(['path' => $file]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('unknown profession', $tester->getDisplay());
    }

    public function testRejectsUnsafeSourceUrl(): void
    {
        $yaml = str_replace('https://www.php.net/manual/en/history.php', 'javascript:alert(1)', $this->validYaml());
        $file = $this->writeFixture('bad-url.yaml', $yaml);

        $tester = new CommandTester($this->service(ImportFactsCommand::class));
        $exitCode = $tester->execute(['path' => $file]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('sourceUrl', $tester->getDisplay());
    }

    public function testRejectsMissingSource(): void
    {
        $yaml = str_replace("    source: \"PHP.net\"\n", '', $this->validYaml());
        $file = $this->writeFixture('no-source.yaml', $yaml);

        $tester = new CommandTester($this->service(ImportFactsCommand::class));
        $exitCode = $tester->execute(['path' => $file]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('source', $tester->getDisplay());
    }

    private function runImport(string $file): void
    {
        $tester = new CommandTester($this->service(ImportFactsCommand::class));
        self::assertSame(Command::SUCCESS, $tester->execute(['path' => $file]));
    }

    private function writeFixture(string $name, string $content): string
    {
        $path = $this->fixtureDir.'/'.$name;
        file_put_contents($path, $content);

        return $path;
    }

    private function facts(): DailyFactRepository
    {
        return $this->service(DailyFactRepository::class);
    }

    private function validYaml(): string
    {
        return <<<'YAML'
facts:
  - key: php-1995
    profession: fachinformatiker-ae
    text: "PHP wurde 1995 von Rasmus Lerdorf veröffentlicht."
    source: "PHP.net"
    sourceUrl: "https://www.php.net/manual/en/history.php"
    origin: ai
YAML;
    }
}
