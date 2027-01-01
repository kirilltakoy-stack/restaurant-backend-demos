<?php

declare(strict_types=1);

namespace App\UI\Http\OpenApi;

use OpenApi\Attributes as OA;
use OpenApi\Generator;
use RuntimeException;

#[OA\Info(
    version: '1.0',
    description: 'Без авторизации. Один X-Demo-Run на сценарий. UUID версий 1–8 с дефисами, регистр не важен. '
        . 'Интервалы [start, end), конец позже начала. Время с секундами без дробной части и с часовым поясом (Z или смещение до ±14:00). '
        . 'Неизвестный маршрут API возвращает 404, неподдерживаемый метод — 405 со списком доступных методов в заголовке Allow. '
        . 'Маршруты GET поддерживают HEAD. Ответы на HEAD не содержат тела. '
        . 'Приложение добавляет ко всем своим ответам заголовок X-Request-Id с UUID запроса, по нему ошибку 5xx можно найти в журнале сервера. '
        . 'На публичном стенде Nginx добавляет такой же заголовок к своим ответам, при локальной разработке в его ответах 502 и 504 заголовка нет.',
    title: 'Booking API',
)]
#[OA\Tag(name: 'Бронирования', description: 'Создание, просмотр и отмена брони в пределах одного запуска.')]
#[OA\Tag(name: 'Столы', description: 'Доступность столов на заданный интервал.')]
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
