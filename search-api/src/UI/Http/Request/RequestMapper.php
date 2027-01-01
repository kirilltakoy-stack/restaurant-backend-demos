<?php

declare(strict_types=1);

namespace App\UI\Http\Request;

use App\UI\Http\Exception\InvalidInput;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\Serializer\Exception\PartialDenormalizationException;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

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
