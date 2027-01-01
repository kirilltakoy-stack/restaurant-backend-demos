<?php

declare(strict_types=1);

namespace App\UI\Http\Request;

use App\UI\Http\Exception\InvalidInput;
use App\UI\Http\Exception\UnsupportedMediaType;
use JsonException;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Exception\HttpBadRequestException;
use Symfony\Component\Serializer\Exception\PartialDenormalizationException;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Собирает DTO из запроса и проверяет его значения.
 *
 * Это два шага: между ними экшен проверяет заголовки и идентификаторы, чтобы сохранить порядок ошибок API.
 */
final readonly class RequestMapper
{
    public function __construct(private DenormalizerInterface $denormalizer, private ValidatorInterface $validator)
    {
    }

    /**
     * @template T of RequestData
     * @param class-string<T> $class
     * @return T
     */
    public function fromBody(ServerRequestInterface $request, string $class): RequestData
    {
        return $this->map($this->decodeJson($request), $class);
    }

    /**
     * @template T of RequestData
     * @param class-string<T> $class
     * @return T
     */
    public function fromQuery(ServerRequestInterface $request, string $class): RequestData
    {
        return $this->map($request->getQueryParams(), $class);
    }

    public function validate(RequestData $data): void
    {
        foreach ($this->validator->validate($data) as $violation) {
            throw new InvalidInput((string) $violation->getMessage());
        }
    }

    /** @return array<array-key, mixed> */
    private function decodeJson(ServerRequestInterface $request): array
    {
        $type = strtolower(trim(explode(';', $request->getHeaderLine('Content-Type'))[0]));
        if ($type !== 'application/json') {
            throw new UnsupportedMediaType('application/json');
        }

        try {
            $data = json_decode((string) $request->getBody(), true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new HttpBadRequestException($request);
        }

        // Скалярный JSON синтаксически корректен, но в нём нет требуемых полей.
        return is_array($data) ? $data : [];
    }

    /**
     * @template T of RequestData
     * @param array<array-key, mixed> $data
     * @param class-string<T> $class
     * @return T
     */
    private function map(array $data, string $class): RequestData
    {
        try {
            $result = $this->denormalizer->denormalize($data, $class, context: [
                DenormalizerInterface::COLLECT_DENORMALIZATION_ERRORS => true,
            ]);
        } catch (PartialDenormalizationException $exception) {
            // Ошибки идут в порядке полей DTO. API сообщает только первую.
            $error = $exception->getNotNormalizableValueErrors()[0] ?? null;

            throw new InvalidInput($class::typeError($error?->getPath() ?? ''), previous: $exception);
        }
        assert($result instanceof $class);

        return $result;
    }
}
