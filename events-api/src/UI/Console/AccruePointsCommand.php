<?php

declare(strict_types=1);

namespace App\UI\Console;

use App\UI\Amqp\QueueSubscription;
use Override;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: self::NAME, description: 'Начисляет баллы за зарегистрированные оплаты')]
final class AccruePointsCommand extends Command
{
    public const string NAME = 'loyalty:consume';

    public function __construct(private readonly QueueSubscription $subscription)
    {
        parent::__construct();
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->subscription->run();

        return self::SUCCESS;
    }
}
