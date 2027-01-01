<?php

declare(strict_types=1);

namespace App\Infrastructure\Search\Meilisearch\Fragment;

use Normalizer;
use UnexpectedValueException;

/** Убирает различия регистра и диакритики: «Ё» и «е», «è» и «e» становятся одной буквой. */
final readonly class LetterNormalizer
{
    public static function normalize(string $text): string
    {
        $decomposed = Normalizer::normalize(mb_strtolower($text), Normalizer::FORM_D);
        if (!is_string($decomposed)) {
            throw new UnexpectedValueException('Text is not valid UTF-8.');
        }

        return (string) preg_replace('/\p{Mn}+/u', '', $decomposed);
    }
}
