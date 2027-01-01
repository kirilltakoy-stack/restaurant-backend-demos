<?php

declare(strict_types=1);

namespace App\Infrastructure\Search\Meilisearch;

use RuntimeException;

/** Имя индекса с опубликованным меню. */
final readonly class MenuIndexName
{
    /** @var non-empty-string */
    public string $value;

    public function __construct(string $value)
    {
        if ($value === '' || !preg_match('/^[a-zA-Z0-9_-]+$/D', $value)) {
            throw new RuntimeException('Invalid menu index name.');
        }
        $this->value = $value;
    }
}
