<?php

declare(strict_types=1);

namespace App\UI\Http\Action;

use App\UI\Http\OpenApi\OpenApiGenerator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;

final readonly class SwaggerAction
{
    public function __construct(private OpenApiGenerator $openApi)
    {
    }

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        if (isset($request->getQueryParams()['json'])) {
            $response->getBody()->write($this->openApi->generate());

            return $response->withHeader('Content-Type', 'application/json');
        }

        $html = file_get_contents(dirname(__DIR__, 4) . '/templates/swagger.html');
        if ($html === false) {
            throw new RuntimeException('Swagger UI unavailable');
        }
        $response->getBody()->write($html);

        return $response->withHeader('Content-Type', 'text/html; charset=utf-8');
    }
}
