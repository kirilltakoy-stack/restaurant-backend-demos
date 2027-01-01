<?php

declare(strict_types=1);

namespace App\UI\Http\Validation;

use Attribute;
use Override;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Существующие дата и время с секундами и часовым поясом.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class DateTimeString extends Assert\Compound
{
    public const string FORMAT_ERROR = 'Укажите дату и время с секундами и часовым поясом.';
    private const string VALUE_ERROR = 'Некорректная дата или время.';

    /**
     * @param array<string, mixed> $options
     * @return list<Constraint>
     */
    #[Override]
    protected function getConstraints(array $options): array
    {
        return [
            new Assert\Sequentially([
                new Assert\NotBlank(message: self::FORMAT_ERROR),
                new Assert\Regex('/' . DateTimeFormat::PATTERN . '/D', message: self::FORMAT_ERROR),
                new Assert\DateTime(format: DATE_ATOM, message: self::VALUE_ERROR),
                // PHP принимает нулевой год, но в календаре его нет.
                new Assert\Regex('/^0000/', message: self::VALUE_ERROR, match: false),
            ]),
        ];
    }
}
