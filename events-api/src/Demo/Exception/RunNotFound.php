<?php

declare(strict_types=1);

namespace App\Demo\Exception;

use App\Shared\Exception\NotFound;
use Override;

final class RunNotFound extends NotFound
{
    public function __construct()
    {
        parent::__construct('Запуск не найден.');
    }

    #[Override]
    public function errorCode(): string
    {
        return 'run_not_found';
    }
}
