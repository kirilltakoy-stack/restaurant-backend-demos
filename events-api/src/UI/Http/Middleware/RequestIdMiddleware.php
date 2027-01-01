<?php

declare(strict_types=1);

namespace App\UI\Http\Middleware;

use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Связывает ответ клиенту с записью в журнале. Значение всегда создаёт сервер.
 */
final readonly class RequestIdMiddleware implements MiddlewareInterface
{
    public const string ATTRIBUTE = 'request_id';
    public const string HEADER = 'X-Request-Id';

    #[Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $id = Uuid::v7()->toRfc4122();

        return $handler->handle($request->withAttribute(self::ATTRIBUTE, $id))->withHeader(self::HEADER, $id);
    }
}
