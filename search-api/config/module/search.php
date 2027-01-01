<?php

declare(strict_types=1);

use App\Infrastructure\Search\Fetcher\MeilisearchMenuFetcher;
use App\Infrastructure\Search\Meilisearch\ClientFactory;
use App\Infrastructure\Search\Meilisearch\MenuIndexName;
use App\Search\Fetcher\MenuFetcher;
use Meilisearch\Client;

return [
    Client::class => static fn (): Client => ClientFactory::fromKeyFile((string) getenv('SEARCH_KEY_FILE')),
    MenuIndexName::class => static fn (): MenuIndexName => new MenuIndexName((string) getenv('MENU_INDEX')),
    MenuFetcher::class => DI\get(MeilisearchMenuFetcher::class),
];
