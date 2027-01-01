<?php

declare(strict_types=1);

namespace App\Infrastructure\Search\Meilisearch\Fragment;

/** Запрос, в котором одно слово ищется как фрагмент названия, а остальные — обычным способом. */
final readonly class FragmentQuery
{
    public function __construct(public string $text, public string $fragment)
    {
    }
}
