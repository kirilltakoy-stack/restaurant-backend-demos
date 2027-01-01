<?php

declare(strict_types=1);

use App\Infrastructure\Search\Meilisearch\ClientFactory;
use App\Infrastructure\Search\Meilisearch\MenuIndexer;
use App\Infrastructure\Search\Meilisearch\MenuIndexName;
use App\Infrastructure\Search\Meilisearch\SearchKeyIssuer;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

require dirname(__DIR__) . '/vendor/autoload.php';

$console = new Application('Search API');
$console->register('menu:index')
    ->setDescription('Обновить индекс демонстрационного меню')
    ->setCode(static function (InputInterface $input, OutputInterface $output): int {
        $file = (string) getenv('SEARCH_KEY_FILE');
        // Все одноразовые CLI-контейнеры используют один том и один временный индекс.
        $lock = fopen($file . '.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            $output->writeln('Indexing is already in progress.');

            return Command::FAILURE;
        }
        try {
            $client = ClientFactory::fromKeyFile('/run/secrets/search_master');
            $index = new MenuIndexName((string) getenv('MENU_INDEX'));
            (new SearchKeyIssuer($client, $index))->issue($file);
            $count = (new MenuIndexer($client, $index))->index((string) getenv('MENU_FILE'));
            $output->writeln('Indexed dishes: ' . $count);

            return Command::SUCCESS;
        } finally {
            fclose($lock);
        }
    });
$console->run();
