<?php

declare(strict_types=1);

use App\Infrastructure\Search\Meilisearch\Fragment\WordSuffixGenerator;

it('indexes distinct suffixes inside individual words of at least three characters', function (): void {
    expect((new WordSuffixGenerator())->generate('Мисо-суп, МИСО и маки'))
        ->toBe(array_map(WordSuffixGenerator::token(...), ['мисо', 'исо', 'суп', 'маки', 'аки']));
    expect(WordSuffixGenerator::token('ДЕЛЬФИЯ'))->toStartWith(WordSuffixGenerator::token('дель'));
    expect((new WordSuffixGenerator())->generate('Том ям'))->toBe([WordSuffixGenerator::token('том')]);
    expect(WordSuffixGenerator::token('ПЁЛКА'))->toBe(WordSuffixGenerator::token('пелка'));
});
