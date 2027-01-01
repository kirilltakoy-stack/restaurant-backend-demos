<?php

declare(strict_types=1);

namespace App\Infrastructure\Search\Meilisearch\Fragment;

/** По очереди превращает каждое подходящее слово запроса в фрагмент названия. */
final readonly class FragmentQueryBuilder
{
    // Больше десяти слов Meilisearch в запросе не учитывает.
    private const int MAX_FRAGMENTS = 10;

    // Исключённые через минус слова и фразы в кавычках пропускаем: они остаются обычным запросом.
    private const string WORD = <<<'REGEX'
        ~
        (?:
            (?<!\S) - (?: "[^"]*"? | \S+ )  # исключённое слово или фраза
            | "[^"]*"?                      # фраза, в том числе незакрытая
        ) (*SKIP)(*F)
        | [\p{L}\p{N}] [\p{L}\p{N}\p{M}]*   # обычное слово
        ~ux
        REGEX;

    /** @return list<FragmentQuery> Последнее слово идёт первым: его пользователь ещё вводит. */
    public function build(string $query): array
    {
        preg_match_all(self::WORD, $query, $matches, PREG_OFFSET_CAPTURE);
        $queries = [];
        foreach (array_reverse($matches[0] ?? []) as [$word, $offset]) {
            $fragment = LetterNormalizer::normalize($word);
            if (mb_strlen($fragment) >= WordSuffixGenerator::MIN_LENGTH) {
                $rest = $this->withoutWord($query, $word, $offset);
                // Движок ищет по началу только последнее слово, поэтому метка всегда в конце.
                $queries[] = new FragmentQuery(ltrim($rest . ' ' . WordSuffixGenerator::token($fragment)), $fragment);
            }
        }

        return array_slice($queries, 0, self::MAX_FRAGMENTS);
    }

    private function withoutWord(string $query, string $word, int $offset): string
    {
        $before = substr($query, 0, $offset);
        // Вместе со словом убираем знаки после него: дефис из «мисо-суп» иначе исключил бы «суп».
        $after = preg_replace('/^[^\s\p{L}\p{N}"]+/u', '', substr($query, $offset + strlen($word)));
        $rest = trim($before . ' ' . $after);

        // Незакрытая кавычка захватила бы метку в свою фразу.
        return substr_count($rest, '"') % 2 === 1 ? $rest . '"' : $rest;
    }
}
