<?php

declare(strict_types=1);

use App\Infrastructure\Search\Meilisearch\Fragment\FragmentQuery;
use App\Infrastructure\Search\Meilisearch\Fragment\FragmentQueryBuilder;
use App\Infrastructure\Search\Meilisearch\Fragment\WordSuffixGenerator;

it('turns every eligible word into a fragment in its own query', function (string $query, array $expected): void {
    $actual = array_map(
        static fn (FragmentQuery $item): array => [$item->text, $item->fragment],
        (new FragmentQueryBuilder())->build($query),
    );
    $texts = [];
    /** @var array{string, string} $pair */
    foreach ($expected as $pair) {
        [$rest, $fragment] = $pair;
        $texts[] = [ltrim($rest . ' ' . WordSuffixGenerator::token($fragment)), $fragment];
    }
    expect($actual)->toBe($texts);
})->with([
    'any order' => ['дель лайт', [['дель', 'лаит'], ['лайт', 'дель']]],
    'short words stay ordinary' => ['с тофу', [['с', 'тофу']]],
    'punctuation' => ['Дель!', [['', 'дель']]],
    'hyphen does not exclude the next word' => ['мисо-суп', [['мисо-', 'суп'], ['суп', 'мисо']]],
    'phrase' => ['"сыр рис" дель', [['"сыр рис"', 'дель']]],
    'unclosed phrase' => ['"сыр дель', []],
    'excluded word' => ['дель -лайт', [['-лайт', 'дель']]],
    'unclosed excluded phrase' => ['дель -"лайт', [['-"лайт"', 'дель']]],
    'just opened phrase' => ['дель "', [['""', 'дель']]],
    'excluded phrase' => ['-"сыр рис" дель', [['-"сыр рис"', 'дель']]],
    'diacritics' => ["П\u{0435}\u{0308}лка", [['', 'пелка']]],
    'empty' => ['', []],
]);

it('limits the number of queries', function (): void {
    expect((new FragmentQueryBuilder())->build(str_repeat('дель ', 16)))->toHaveCount(10);
});
