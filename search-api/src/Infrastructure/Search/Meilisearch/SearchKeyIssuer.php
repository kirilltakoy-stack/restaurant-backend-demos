<?php

declare(strict_types=1);

namespace App\Infrastructure\Search\Meilisearch;

use Meilisearch\Client;
use RuntimeException;

/** Выдаёт FPM ключ, которым можно только искать в опубликованном индексе. */
final readonly class SearchKeyIssuer
{
    public function __construct(private Client $client, private MenuIndexName $index)
    {
    }

    public function issue(string $file): void
    {
        $key = $this->find() ?? $this->create();
        if ($key === '') {
            throw new RuntimeException('Invalid search key.');
        }

        $this->write($file, $key);
    }

    private function find(): ?string
    {
        $keys = $this->client->getRawKeys()['results'] ?? null;
        if (!is_array($keys)) {
            throw new RuntimeException('Invalid key list.');
        }
        foreach ($keys as $key) {
            if (is_array($key) && ($key['actions'] ?? null) === ['search']
                && ($key['indexes'] ?? null) === [$this->index->value] && ($key['expiresAt'] ?? null) === null) {
                return is_string($key['key'] ?? null) ? $key['key'] : '';
            }
        }

        return null;
    }

    private function create(): string
    {
        return (string) $this->client->createKey([
            'name' => 'Menu search',
            'actions' => ['search'],
            'indexes' => [$this->index->value],
            'expiresAt' => null,
        ])->getKey();
    }

    private function write(string $file, string $key): void
    {
        // Переименование атомарно: FPM не прочитает наполовину записанный ключ.
        $temporary = $file . '.tmp';
        if (file_put_contents($temporary, $key) === false || !chmod($temporary, 0644) || !rename($temporary, $file)) {
            throw new RuntimeException('Cannot save search key.');
        }
    }
}
