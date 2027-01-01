<?php

declare(strict_types=1);

namespace App\UI\Http\Exception;

use RuntimeException;

final class UnsupportedMediaType extends RuntimeException
{
    public function __construct(string $expected)
    {
        parent::__construct(sprintf('Требуется %s.', $expected));
    }
}
