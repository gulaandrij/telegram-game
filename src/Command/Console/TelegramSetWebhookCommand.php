<?php

namespace App\Command\Console;

use App\Command\Telegram\SetTelegramWebhookCommand;
use App\CQRS\Bus\CommandBusInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:telegram:set-webhook',
    description: 'Sets the Telegram webhook URL',
)]
class TelegramSetWebhookCommand extends Command
{
    public function __construct(
        private readonly CommandBusInterface $commandBus,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('url', InputArgument::REQUIRED, 'The full webhook URL (including token if needed)')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $url = $input->getArgument('url');

        try {
            $this->commandBus->dispatch(new SetTelegramWebhookCommand($url));
            $io->success(sprintf('Telegram webhook set to: %s', $url));
            return Command::SUCCESS;
        } catch (\Exception $e) {
            $io->error(sprintf('Error setting Telegram webhook: %s', $e->getMessage()));
            return Command::FAILURE;
        }
    }
}
