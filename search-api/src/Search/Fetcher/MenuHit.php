<?php

declare(strict_types=1);

namespace App\Search\Fetcher;

/** Блюдо и два варианта текста с отмеченными движком совпадениями. */
final readonly class MenuHit
{
    public function __construct(
        public int $id,
        public string $name,
        public string $group,
        public int $price,
        public string $items,
        public string $markedName,
        public string $markedItems,
    ) {
    }
}
