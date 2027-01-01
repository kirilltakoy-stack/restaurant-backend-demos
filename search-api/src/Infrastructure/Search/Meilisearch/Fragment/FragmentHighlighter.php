<?php

declare(strict_types=1);

namespace App\Infrastructure\Search\Meilisearch\Fragment;

/** Отмечает фрагмент в названии. Исходный текст и слова, уже отмеченные движком, не меняет. */
final readonly class FragmentHighlighter
{
    /** @param string $fragment Фрагмент после LetterNormalizer */
    public function highlight(string $markedName, string $fragment): string
    {
        $parts = preg_split('~(<mark>.*?</mark>)~su', $markedName, flags: PREG_SPLIT_DELIM_CAPTURE) ?: [];
        foreach ($parts as $index => $part) {
            // На нечётных местах стоят слова, которые отметил движок.
            if ($index % 2 === 0) {
                $parts[$index] = $this->mark($part, $fragment);
            }
        }

        return implode('', $parts);
    }

    private function mark(string $text, string $fragment): string
    {
        // Ищем в нормализованном тексте, а маркеры ставим в исходный. Для этого помним, из какой буквы взят каждый байт.
        preg_match_all('/\X/u', $text, $matches);
        $letters = $matches[0];
        $normalized = '';
        $sources = [];
        foreach ($letters as $index => $letter) {
            $plain = LetterNormalizer::normalize($letter);
            $normalized .= $plain;
            $sources = [...$sources, ...array_fill(0, strlen($plain), $index)];
        }

        $offset = 0;
        while (($position = strpos($normalized, $fragment, $offset)) !== false) {
            $offset = $position + strlen($fragment);
            $first = $sources[$position] ?? 0;
            $last = $sources[$offset - 1] ?? 0;
            $letters[$first] = '<mark>' . ($letters[$first] ?? '');
            $letters[$last] = ($letters[$last] ?? '') . '</mark>';
        }

        return implode('', $letters);
    }
}
