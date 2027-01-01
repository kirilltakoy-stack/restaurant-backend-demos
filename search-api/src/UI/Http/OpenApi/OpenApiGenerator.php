<?php

declare(strict_types=1);

namespace App\UI\Http\OpenApi;

use OpenApi\Attributes as OA;
use OpenApi\Generator;
use RuntimeException;

#[OA\Info(
    version: '1.0',
    description: 'Поиск в демонстрационном меню без авторизации. GET поддерживает HEAD. '
        . 'Приложение возвращает X-Request-Id. Неизвестный путь даёт 404, неподдерживаемый метод — 405 с Allow.',
    title: 'Search API',
)]
#[OA\Tag(name: 'Меню', description: 'Название блюда, ингредиенты и фильтры.')]
final readonly class OpenApiGenerator
{
    public function generate(): string
    {
        $http = dirname(__DIR__);
        $spec = (new Generator())->generate([
            __DIR__,
            $http . '/Action',
            $http . '/Request',
            $http . '/Response',
        ]) ?? throw new RuntimeException('OpenAPI unavailable');

        return $spec->toJson();
    }
}
