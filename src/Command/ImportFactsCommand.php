<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\DailyFact;
use App\Entity\Profession;
use App\Enum\ContentSource;
use App\Enum\ContentStatus;
use App\Repository\DailyFactRepository;
use App\Repository\ProfessionRepository;
use App\Service\ContentWorkflow;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Yaml\Yaml;

/**
 * Imports daily facts from YAML (schema-validated, idempotent).
 *
 * New facts are created as "submitted" and must be reviewed by a human
 * before publication (rule E28).
 */
#[AsCommand(
    name: 'app:facts:import',
    description: 'Import daily facts from YAML',
)]
final class ImportFactsCommand extends Command
{
    private const string KEY_PATTERN = '/^[a-z0-9][a-z0-9-]{2,79}$/';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly DailyFactRepository $facts,
        private readonly ProfessionRepository $professions,
        private readonly ContentWorkflow $workflow,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('path', InputArgument::OPTIONAL, 'YAML file or directory', 'content/facts.yaml');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $path = $input->getArgument('path');
        if (!\is_string($path) || '' === trim($path)) {
            $io->error('Please provide a file or directory path.');

            return Command::FAILURE;
        }

        $created = 0;
        $updated = 0;
        $reviewRequired = 0;
        /** @var array<string, true> $seenKeys */
        $seenKeys = [];

        try {
            $files = $this->collectFiles(trim($path));

            foreach ($files as $file) {
                $data = Yaml::parseFile($file);

                if (!\is_array($data)) {
                    throw new \InvalidArgumentException(\sprintf('%s: YAML must contain a mapping.', $file));
                }

                $entries = $data['facts'] ?? null;

                if (!\is_array($entries) || [] === $entries) {
                    throw new \InvalidArgumentException(\sprintf('%s: "facts" must be a non-empty list.', $file));
                }

                foreach ($entries as $entry) {
                    if (!\is_array($entry)) {
                        throw new \InvalidArgumentException(\sprintf('%s: every fact must be a mapping.', $file));
                    }

                    $this->upsert($entry, $file, $seenKeys, $created, $updated, $reviewRequired);
                }
            }

            $this->entityManager->flush();
        } catch (\Throwable $exception) {
            $this->entityManager->clear();
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->table(['Created', 'Updated', 'Review required'], [[$created, $updated, $reviewRequired]]);
        $io->success(\sprintf('%d file(s) imported. New/changed facts are "submitted" and wait for review.', \count($files)));

        return Command::SUCCESS;
    }

    /**
     * @param array<array-key, mixed> $entry
     * @param array<string, true>     $seenKeys
     */
    private function upsert(array $entry, string $file, array &$seenKeys, int &$created, int &$updated, int &$reviewRequired): void
    {
        $key = $this->requireString($entry, 'key', $file);
        if (1 !== preg_match(self::KEY_PATTERN, $key)) {
            throw new \InvalidArgumentException(\sprintf('%s: fact key "%s" must match [a-z0-9-] (3-80 chars).', $file, $key));
        }

        if (isset($seenKeys[$key])) {
            throw new \InvalidArgumentException(\sprintf('%s: duplicate fact key "%s".', $file, $key));
        }
        $seenKeys[$key] = true;

        $text = $this->requireString($entry, 'text', $file);
        if (mb_strlen($text) > 300) {
            throw new \InvalidArgumentException(\sprintf('%s: fact "%s" text must not exceed 300 characters.', $file, $key));
        }

        $source = $this->requireString($entry, 'source', $file);
        if (mb_strlen($source) > 255) {
            throw new \InvalidArgumentException(\sprintf('%s: fact "%s" source must not exceed 255 characters.', $file, $key));
        }

        $sourceUrl = $this->optionalString($entry, 'sourceUrl', $file);
        if (null !== $sourceUrl) {
            if (mb_strlen($sourceUrl) > 255) {
                throw new \InvalidArgumentException(\sprintf('%s: fact "%s" sourceUrl must not exceed 255 characters.', $file, $key));
            }

            $scheme = parse_url($sourceUrl, \PHP_URL_SCHEME);
            if (false === filter_var($sourceUrl, \FILTER_VALIDATE_URL) || !\is_string($scheme) || !\in_array(strtolower($scheme), ['http', 'https'], true)) {
                throw new \InvalidArgumentException(\sprintf('%s: fact "%s" sourceUrl must be a valid http(s) URL.', $file, $key));
            }
        }

        $originValue = $this->optionalString($entry, 'origin', $file) ?? ContentSource::Ai->value;
        $origin = ContentSource::tryFrom($originValue);
        if (null === $origin) {
            throw new \InvalidArgumentException(\sprintf('%s: fact "%s" has unknown origin "%s" (allowed: ai, human).', $file, $key, $originValue));
        }

        $profession = $this->resolveProfession($this->optionalString($entry, 'profession', $file), $file, $key);

        $fact = $this->facts->findOneByKey($key);

        if (null === $fact) {
            $fact = new DailyFact($key, $text, $source, $origin, ContentStatus::Submitted);
            $fact->setSourceUrl($sourceUrl);
            $fact->setProfession($profession);
            $this->entityManager->persist($fact);
            ++$created;

            return;
        }

        $changed = $fact->getText() !== $text
            || $fact->getSource() !== $source
            || $fact->getSourceUrl() !== $sourceUrl
            || $fact->getOrigin() !== $origin
            || $fact->getProfession()?->getId()->toRfc4122() !== $profession?->getId()->toRfc4122();
        $wasPublished = ContentStatus::Published === $fact->getStatus();

        $fact->setText($text);
        $fact->setSource($source);
        $fact->setSourceUrl($sourceUrl);
        $fact->setOrigin($origin);
        $fact->setProfession($profession);

        if (!$changed) {
            return;
        }

        ++$updated;

        if ($wasPublished) {
            $this->workflow->requireFactReviewAfterChange($fact);
            ++$reviewRequired;
        }
    }

    private function resolveProfession(?string $slug, string $file, string $key): ?Profession
    {
        if (null === $slug) {
            return null;
        }

        $profession = $this->professions->findOneBySlug($slug);
        if (null === $profession) {
            throw new \InvalidArgumentException(\sprintf('%s: fact "%s" references unknown profession "%s".', $file, $key, $slug));
        }

        return $profession;
    }

    /**
     * @return list<string>
     */
    private function collectFiles(string $path): array
    {
        if (is_file($path)) {
            $realPath = realpath($path);
            if (false === $realPath) {
                throw new \InvalidArgumentException(\sprintf('Path "%s" does not exist.', $path));
            }

            return [$realPath];
        }

        if (!is_dir($path)) {
            throw new \InvalidArgumentException(\sprintf('Path "%s" does not exist.', $path));
        }

        $finder = Finder::create()->files()->in($path)->name('*.yaml')->name('*.yml')->sortByName();
        $files = [];
        foreach ($finder as $file) {
            $realPath = $file->getRealPath();
            if (false !== $realPath) {
                $files[] = $realPath;
            }
        }

        if ([] === $files) {
            throw new \InvalidArgumentException(\sprintf('No YAML files found in "%s".', $path));
        }

        return $files;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function requireString(array $data, string $key, string $file): string
    {
        $value = $data[$key] ?? null;

        if (!\is_string($value) || '' === trim($value)) {
            throw new \InvalidArgumentException(\sprintf('%s: "%s" must be a non-empty string.', $file, $key));
        }

        return trim($value);
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function optionalString(array $data, string $key, string $file): ?string
    {
        $value = $data[$key] ?? null;

        if (null === $value) {
            return null;
        }

        if (!\is_string($value)) {
            throw new \InvalidArgumentException(\sprintf('%s: "%s" must be a string.', $file, $key));
        }

        return trim($value);
    }
}
