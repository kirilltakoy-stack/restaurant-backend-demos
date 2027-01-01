<?php

declare(strict_types=1);

namespace App\Infrastructure\Search\Meilisearch;

use App\Infrastructure\Search\Meilisearch\Fragment\FragmentHighlighter;
use App\Infrastructure\Search\Meilisearch\Fragment\LetterNormalizer;
use App\Search\Fetcher\MenuHit;
use UnexpectedValueException;

/** Читает блюда из ответа Meilisearch и отмечает в названии найденный фрагмент. */
final readonly class MenuHitReader
{
    public function __construct(private FragmentHighlighter $highlighter = new FragmentHighlighter())
    {
    }

    /**
     * @param string|null $fragment Фрагмент после LetterNormalizer
     * @return list<MenuHit>
     */
    public function read(mixed $answer, ?string $fragment = null): array
    {
        if (!is_array($answer) || !is_array($answer['hits'] ?? null) || !array_is_list($answer['hits'])) {
            throw new UnexpectedValueException('Invalid search response.');
        }

        $hits = [];
        foreach ($answer['hits'] as $row) {
            $hit = $this->hit($row, $fragment);
            // В длинном запросе движок мог отбросить метку фрагмента, поэтому проверяем само название.
            if ($fragment === null || str_contains(LetterNormalizer::normalize($hit->name), $fragment)) {
                $hits[] = $hit;
            }
        }

        return $hits;
    }

    private function hit(mixed $row, ?string $fragment): MenuHit
    {
        if (!is_array($row) || !is_int($row['id'] ?? null) || !is_int($row['price'] ?? null)
            || !is_string($row['group'] ?? null) || !is_string($row['name'] ?? null)
            || !is_string($row['items'] ?? null) || !is_array($row['_formatted'] ?? null)
            || !is_string($row['_formatted']['name'] ?? null) || !is_string($row['_formatted']['items'] ?? null)) {
            throw new UnexpectedValueException('Invalid dish in search response.');
        }

        $markedName = $row['_formatted']['name'];

        return new MenuHit(
            id: $row['id'],
            name: $row['name'],
            group: $row['group'],
            price: $row['price'],
            items: $row['items'],
            markedName: $fragment === null ? $markedName : $this->highlighter->highlight($markedName, $fragment),
            markedItems: $row['_formatted']['items'],
        );
    }
}
