<?php

declare(strict_types=1);

namespace App\Infrastructure\Search\Meilisearch;

use Override;
use Symfony\Component\HttpClient\DecoratorTrait;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Отдаёт ответ только после чтения всего тела, а отказ 5xx сразу превращает в исключение.
 *
 * Psr18Client читает тело лениво: обрыв на середине SDK принял бы за некорректный JSON, а 502 с HTML — за неверный ответ.
 */
final class CompleteResponseHttpClient implements HttpClientInterface
{
    use DecoratorTrait;

    /** @param array<string, mixed> $options */
    #[Override]
    public function request(string $method, string $url, array $options = []): ResponseInterface
    {
        $response = $this->client->request($method, $url, $options);
        // Остальные коды SDK разбирает сам.
        $response->getContent($response->getStatusCode() >= 500);

        return $response;
    }
}
