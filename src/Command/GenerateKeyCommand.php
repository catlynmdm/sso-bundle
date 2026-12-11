<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Command;

use Catlyn\SsoBundle\Security\SecretBox;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'catlyn:sso:generate-key', description: 'Print a new key for CATLYN_SSO_ENCRYPTION_KEY')]
final class GenerateKeyCommand extends Command
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln('CATLYN_SSO_ENCRYPTION_KEY=' . SecretBox::generateKey());
        $output->writeln('<comment>Set this before saving any client secret. Changing it later means re-entering the secrets.</comment>');

        return Command::SUCCESS;
    }
}
