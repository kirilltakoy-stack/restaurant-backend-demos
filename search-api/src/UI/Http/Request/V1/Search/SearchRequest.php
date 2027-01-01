<?php

declare(strict_types=1);

namespace App\UI\Http\Request\V1\Search;

use App\Search\Model\Menu\ValueObject\SearchCriteria;
use App\UI\Http\Exception\InvalidInput;
use App\UI\Http\Request\RequestData;
use Override;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class SearchRequest implements RequestData
{
    public function __construct(
        public string $query = '',
        public string $category = '',
        #[Assert\Regex(pattern: '/^(0|[1-9][0-9]*)$/D', message: 'Ожидается целая цена в рублях.')]
        public ?string $price = null,
    ) {
    }

    public function criteria(): SearchCriteria
    {
        $price = $this->price === null ? null : filter_var($this->price, FILTER_VALIDATE_INT);
        if ($price === false) {
            throw new InvalidInput('Ожидается целая цена в рублях.');
        }

        return new SearchCriteria(trim($this->query), trim($this->category), $price);
    }

    #[Override]
    public static function typeError(string $field): string
    {
        return 'Передайте одно значение параметра ' . $field . '.';
    }
}
