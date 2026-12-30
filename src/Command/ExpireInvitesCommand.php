<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\InviteRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:invites:expire',
    description: 'Expire and anonymize pending invitations whose expiry date has passed',
)]
final class ExpireInvitesCommand extends Command
{
    public function __construct(
        private readonly InviteRepository $invites,
        private readonly EntityManagerInterface $entityManager,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $expired = 0;

        foreach ($this->invites->findExpiredPending(new \DateTimeImmutable()) as $invite) {
            $invite->expire();
            ++$expired;
        }

        $this->entityManager->flush();
        $io->success(\sprintf('%d expired invitation(s) anonymized.', $expired));

        return Command::SUCCESS;
    }
}
