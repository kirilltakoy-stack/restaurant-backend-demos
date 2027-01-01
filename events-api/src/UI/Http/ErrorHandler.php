<?php

declare(strict_types=1);

namespace App\UI\Http;

use App\Shared\Exception\Conflict;
use App\Shared\Exception\InvalidValue;
use App\Shared\Exception\NotFound;
use App\Shared\Exception\RuleViolation;
use App\Shared\Exception\Unavailable;
use App\UI\Http\Exception\PayloadTooLarge;
use App\UI\Http\Exception\UnsupportedMediaType;
use App\UI\Http\Middleware\RequestIdMiddleware;
use App\UI\Http\Response\ErrorResponse;
use Doctrine\DBAL\Exception\ConnectionException;
use Doctrine\DBAL\Exception\ConnectionLost;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\DBAL\Exception\DriverException;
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
            $exception instanceof NotFound => [404, $exception->errorCode(), $exception->getMessage()],
            $exception instanceof Conflict => [409, $exception->errorCode(), $exception->getMessage()],
            $exception instanceof InvalidValue,
            $exception instanceof RuleViolation => [422, $exception->errorCode(), $exception->getMessage()],
            $exception instanceof UnsupportedMediaType => [415, 'unsupported_media_type', $exception->getMessage()],
            $exception instanceof PayloadTooLarge => [413, 'payload_too_large', $exception->getMessage()],
            $exception instanceof Unavailable => [503, 'service_unavailable', self::UNAVAILABLE],
            $exception instanceof HttpException => $this->resolveHttpError($exception),
            $exception instanceof DriverException && $this->isTemporaryDatabaseError($exception) => [503, 'service_unavailable', self::UNAVAILABLE],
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
        $state = $exception instanceof DriverException ? $exception->getSQLState() : null;
        $context = $state === null ? '' : ' SQLSTATE=' . $state;
        // Текст исключения может содержать данные запроса или подключения, поэтому в журнал он не попадает.
        $this->logger->error(
            $exception::class . $context . ' in ' . $exception->getFile() . ':' . $exception->getLine(),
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

    private function isTemporaryDatabaseError(DriverException $exception): bool
    {
        // 55P03 — блокировка недоступна, 57014 — запрос отменён, в том числе по таймауту.
        if (
            $exception instanceof ConnectionLost
            || $exception instanceof DeadlockException
            || in_array($exception->getSQLState(), ['55P03', '57014'], true)
        ) {
            return true;
        }

        // PDO возвращает 08006 и при неверном пароле. Распознаём только известные сбои libpq.
        // Имя остановленного контейнера DNS Docker не находит, поэтому это тоже временный сбой.
        return $exception instanceof ConnectionException
            && $exception->getSQLState() === '08006'
            && preg_match('/failed: (?:Connection refused|timeout expired)\s*$|could not translate host name/m', $exception->getMessage()) === 1;
    }
}
