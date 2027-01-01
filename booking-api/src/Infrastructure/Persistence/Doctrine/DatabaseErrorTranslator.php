<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine;

use App\Shared\Exception\DomainError;
use Doctrine\DBAL\Exception\DriverException;

/**
 * Переводит нарушение ограничения базы в исключение модуля, которому принадлежит это ограничение.
 */
interface DatabaseErrorTranslator
{
    /**
     * Возвращает null, если ошибка не относится к модулю.
     */
    public function translate(DriverException $error): ?DomainError;
}
