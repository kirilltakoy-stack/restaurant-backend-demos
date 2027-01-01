<?php

declare(strict_types=1);

namespace App\UI\Http\OpenApi;

use OpenApi\Attributes as OA;
use OpenApi\Generator;
use RuntimeException;

#[OA\Info(
    version: '1.0',
    description: 'Без авторизации. Сервис принимает уведомления кассы об оплате и передаёт их обработчику через RabbitMQ. '
        . 'Событие может быть доставлено несколько раз, но оплата с одним EventId записывается один раз. '
        . 'Та же оплата с другим EventId считается новой. '
        . 'Приложение добавляет ко всем своим ответам заголовок X-Request-Id с UUID запроса, по нему ошибку 5xx можно найти в журнале сервера. '
        . 'В ответах самого Nginx (413, 502 и 504) этого заголовка нет.',
    title: 'Events API',
)]
#[OA\Tag(name: 'События', description: 'Приём уведомлений кассы.')]
#[OA\Tag(name: 'Демонстрация', description: 'Запуск сценариев доставки и просмотр истории обработки.')]
#[OA\Tag(name: 'Состояние', description: 'Доступность базы и брокера.')]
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
