<?php

declare(strict_types=1);

namespace App\UI\Http\Request;

/**
 * DTO запроса, который собирает RequestMapper.
 */
interface RequestData
{
    /**
     * Текст ошибки для отсутствующего поля или поля неверного типа.
     */
    public static function typeError(string $field): string;
}
