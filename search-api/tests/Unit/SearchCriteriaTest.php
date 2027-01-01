<?php

declare(strict_types=1);

use App\Search\Exception\InvalidFilter;
use App\Search\Model\Menu\ValueObject\SearchCriteria;

it('accepts a Cyrillic phrase at the length limit and a zero price', function (): void {
    $query = str_repeat('я', SearchCriteria::MAX_LENGTH);
    $criteria = new SearchCriteria($query, '', 0);
    expect($criteria->query)->toBe($query)->and($criteria->price)->toBe(0);
});

it('rejects invalid filters', function (string $query, string $category, ?int $price): void {
    new SearchCriteria($query, $category, $price);
})->with([
    ['сыр', '', -1],
    [str_repeat('я', SearchCriteria::MAX_LENGTH + 1), '', null],
    ['', str_repeat('a', SearchCriteria::MAX_LENGTH + 1), null],
    ["a\0b", '', null],
    ["\xFF", '', null],
])->throws(InvalidFilter::class);
