<?php

declare(strict_types=1);

namespace App\Search\Model\Menu\ValueObject;

use App\Search\Exception\InvalidFilter;

final readonly class SearchCriteria
{
    public const int MAX_LENGTH = 80;

    public function __construct(public string $query, public string $category, public ?int $price)
    {
        foreach ([$query, $category] as $text) {
            if (!mb_check_encoding($text, 'UTF-8') || mb_strlen($text) > self::MAX_LENGTH || preg_match('/\p{Cc}/u', $text)) {
                throw new InvalidFilter('Допустимо до ' . self::MAX_LENGTH . ' символов без управляющих знаков.');
            }
        }
        if ($price !== null && $price < 0) {
            throw new InvalidFilter('Цена должна быть неотрицательной.');
        }
    }
}
