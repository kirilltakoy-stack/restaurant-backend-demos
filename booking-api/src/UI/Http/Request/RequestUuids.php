<?php

declare(strict_types=1);

namespace App\UI\Http\Request;

use App\UI\Http\Exception\InvalidInput;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Читает UUID из заголовков и пути.
 */
final readonly class RequestUuids
{
    public function __construct(private ValidatorInterface $validator)
    {
    }

    public function runId(ServerRequestInterface $request): Uuid
    {
        return $this->uuid($request->getHeaderLine('X-Demo-Run'));
    }

    public function idempotencyKey(ServerRequestInterface $request): ?Uuid
    {
        if (!$request->hasHeader('Idempotency-Key')) {
            return null;
        }

        return $this->uuid($request->getHeaderLine('Idempotency-Key'));
    }

    public function uuid(string $value): Uuid
    {
        // Uuid::isValid() принимает и версии, которых нет в контракте API.
        if (count($this->validator->validate($value, [new Assert\NotBlank(), new Assert\Uuid()])) > 0) {
            throw new InvalidInput('Нужен корректный UUID.');
        }

        return Uuid::fromString($value);
    }
}
