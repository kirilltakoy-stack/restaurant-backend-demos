<?php

declare(strict_types=1);

namespace App\UI\Http;

use App\Shared\Exception\InvalidValue;
use App\Shared\Exception\Unavailable;
use App\UI\Http\Middleware\RequestIdMiddleware;
use App\UI\Http\Response\ErrorResponse;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Slim\Exception\HttpException;
use Slim\Exception\HttpMethodNotAllowedException;
use Slim\Interfaces\ErrorHandlerInterface;
use Throwable;

final readonly class ErrorHandler implements ErrorHandlerInterface
{
    private const string INTERNAL_ERROR = 'Внутренняя ошибка сервера.';
    private const string UNAVAILABLE = 'Сервис временно не может выполнить запрос.';

    public function __construct(private JsonResponder $json, private LoggerInterface $logger)
    {
    }

    #[Override]
    public function __invoke(
        ServerRequestInterface $request,
        Throwable $exception,
        bool $displayErrorDetails,
        bool $logErrors,
        bool $logErrorDetails,
    ): ResponseInterface {
        [$status, $code, $message] = $this->resolveError($exception);
        if ($logErrors && $status >= 500) {
            $this->logException($request, $exception);
        }

        $response = $this->json->respond(new ErrorResponse(error: $message, code: $code), $status);
        if ($exception instanceof HttpMethodNotAllowedException) {
            return $this->withAllowedMethods($response, $exception);
        }

        return $response;
    }

    /** @return array{int, string, string} HTTP-статус, стабильный код для клиента и текст */
    private function resolveError(Throwable $exception): array
    {
        return match (true) {
            $exception instanceof InvalidValue => [422, $exception->errorCode(), $exception->getMessage()],
            $exception instanceof Unavailable => [503, 'service_unavailable', self::UNAVAILABLE],
            $exception instanceof HttpException => $this->resolveHttpError($exception),
            default => [500, 'internal_error', self::INTERNAL_ERROR],
        };
    }

    /** @return array{int, string, string} HTTP-статус, стабильный код для клиента и текст */
    private function resolveHttpError(HttpException $exception): array
    {
        $status = $exception->getCode();
        // Базовый HttpException допускает код 0. Передача его в фабрику вызовет второе исключение.
        if ($status < 400 || $status > 599) {
            return [500, 'internal_error', self::INTERNAL_ERROR];
        }
        if ($status >= 500) {
            return $status === 503
                ? [$status, 'service_unavailable', self::UNAVAILABLE]
                : [$status, 'internal_error', self::INTERNAL_ERROR];
        }

        $title = $exception->getTitle();

        $code = match ($status) {
            400 => 'bad_request',
            404 => 'route_not_found',
            405 => 'method_not_allowed',
            default => 'http_error',
        };

        return [$status, $code, $title === '' ? 'Ошибка запроса.' : $title];
    }

    private function logException(ServerRequestInterface $request, Throwable $exception): void
    {
        // Текст исключения может содержать данные запроса или подключения, поэтому в журнал он не попадает.
        // Причину показывают классы и коды всей цепочки. У ошибок HTTP-клиента код равен статусу ответа.
        $chain = [];
        for ($error = $exception; $error instanceof Throwable; $error = $error->getPrevious()) {
            $chain[] = $error::class . ' (' . $error->getCode() . ') in ' . $error->getFile() . ':' . $error->getLine();
        }
        $this->logger->error(
            implode(' <- ', $chain),
            ['request_id' => $request->getAttribute(RequestIdMiddleware::ATTRIBUTE)],
        );
    }

    private function withAllowedMethods(
        ResponseInterface $response,
        HttpMethodNotAllowedException $exception,
    ): ResponseInterface {
        $methods = $exception->getAllowedMethods();
        // Slim обслуживает HEAD через GET, даже если в маршруте зарегистрирован только GET.
        if (in_array('GET', $methods, true) && !in_array('HEAD', $methods, true)) {
            $methods[] = 'HEAD';
        }

        return $response->withHeader('Allow', implode(', ', $methods));
    }
}
