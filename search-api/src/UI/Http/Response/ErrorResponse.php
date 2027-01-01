<?php

declare(strict_types=1);

namespace App\UI\Http\Response;

use JsonSerializable;
use OpenApi\Attributes as OA;
use Override;

#[OA\Schema(schema: 'Error', required: ['error', 'code'], type: 'object')]
final readonly class ErrorResponse implements JsonSerializable
{
    public function __construct(
        #[OA\Property(description: 'Текст для человека, может меняться.', type: 'string')]
        private string $error,
        #[OA\Property(description: 'Стабильный код для обработки в клиенте.', type: 'string')]
        private string $code,
    ) {
    }

    /** @return array{error: string, code: string} */
    #[Override]
    public function jsonSerialize(): array
    {
        return ['error' => $this->error, 'code' => $this->code];
    }
}
