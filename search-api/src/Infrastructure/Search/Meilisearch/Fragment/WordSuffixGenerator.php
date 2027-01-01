<?php

declare(strict_types=1);

namespace App\Infrastructure\Search\Meilisearch\Fragment;

use App\Search\Model\Menu\ValueObject\SearchCriteria;

/** Префикс суффикса позволяет движку найти фрагмент внутри слова. */
final readonly class WordSuffixGenerator
{
    public const int MIN_LENGTH = 3;
    public const string FIELD = 'nameSuffixes';

    /**
     * Hex сохраняет префикс и не даёт токенизатору разделить метку и кириллицу.
     * Регистр и диакритику убираем: после hex движок их уже не сравнит.
     *
     * @return non-empty-string
     */
    public static function token(string $fragment): string
    {
        return 'frag' . bin2hex(LetterNormalizer::normalize($fragment));
    }

    /** @return list<string> */
    public function generate(string $name): array
    {
        preg_match_all('/[\p{L}\p{N}]+/u', LetterNormalizer::normalize($name), $matches);
        $suffixes = [];
        foreach ($matches[0] as $word) {
            // Слово целиком тоже нужно: в поле name движок ищет по началу только последнее слово запроса.
            $last = mb_strlen($word) - self::MIN_LENGTH;
            for ($offset = 0; $offset <= $last; ++$offset) {
                $suffixes[] = self::token(mb_substr($word, $offset, SearchCriteria::MAX_LENGTH));
            }
        }

        return array_values(array_unique($suffixes));
    }
}
