<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Command;

use Catlyn\SsoBundle\Provider\ProviderRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'catlyn:sso:providers', description: 'List SSO providers, or turn one off when the UI is not reachable')]
final class StatusCommand extends Command
{
    public function __construct(private readonly ProviderRepository $providers)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('slug', InputArgument::OPTIONAL, 'Provider to change')
            ->addOption('disable', null, InputOption::VALUE_NONE, 'Turn the provider off')
            ->addOption('enable', null, InputOption::VALUE_NONE, 'Turn the provider on');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $slug = $input->getArgument('slug');

        if ($slug) {
            $provider = $this->providers->findBySlug((string) $slug);
            if (!$provider) {
                $io->error(sprintf('No provider "%s".', $slug));

                return Command::FAILURE;
            }
            if ($input->getOption('disable') || $input->getOption('enable')) {
                $provider->setEnabled((bool) $input->getOption('enable'));
                $this->providers->save($provider);
                $io->success(sprintf('"%s" is now %s.', $provider->getName(), $provider->isEnabled() ? 'on' : 'off'));

                return Command::SUCCESS;
            }
        }

        $rows = array_map(static fn ($p) => [
            $p->getSlug(),
            $p->getName(),
            $p->getPresetLabel(),
            $p->isEnabled() ? 'live' : 'off',
            $p->getLastTestedAt()?->format('Y-m-d H:i') ?? 'never',
        ], $this->providers->findAll());
        $io->table(['Slug', 'Name', 'Type', 'Status', 'Last test'], $rows);

        return Command::SUCCESS;
    }
}
