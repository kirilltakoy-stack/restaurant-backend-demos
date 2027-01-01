<?php

declare(strict_types=1);

namespace App\UI\Console;

use App\Infrastructure\Payment\Outbox\OutboxSender;
use App\Infrastructure\Persistence\DatabaseProbe;
use App\Payment\Exception\EventNotPublished;
use Doctrine\DBAL\Exception as DatabaseError;
use Override;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: self::NAME, description: 'Публикует события, сохранённые вместе с оплатами')]
final class SendOutboxCommand extends Command
{
    public const string NAME = 'outbox:send';

    private const int IDLE_MICROSECONDS = 200_000;
    private const int PAUSE_SECONDS = 1;

    private bool $stopping = false;

    public function __construct(
        private readonly OutboxSender $sender,
        private readonly DatabaseProbe $database,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    /**
     * Работает до SIGTERM или SIGINT. Начатую отправку доводит до конца.
     */
    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        pcntl_async_signals(true);
        foreach ([SIGTERM, SIGINT] as $signal) {
            pcntl_signal($signal, function (): void {
                $this->stopping = true;
            });
        }

        while (!$this->stopping) {
            try {
                if (!$this->sender->sendNext()) {
                    usleep(self::IDLE_MICROSECONDS);
                }
            } catch (EventNotPublished $exception) {
                $this->logger->warning('Event stays in the outbox: ' . $exception->getMessage());
                sleep(self::PAUSE_SECONDS);
            } catch (DatabaseError $exception) {
                $this->logger->warning('Outbox is unavailable: ' . $exception::class);
                sleep(self::PAUSE_SECONDS);
                // Проверка закрывает оборванное соединение, следующая попытка откроет новое.
                $this->database->isAvailable();
            }
        }

        return self::SUCCESS;
    }
}
