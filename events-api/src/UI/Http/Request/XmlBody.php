<?php

declare(strict_types=1);

namespace App\UI\Http\Request;

use App\UI\Http\Exception\PayloadTooLarge;
use App\UI\Http\Exception\UnsupportedMediaType;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Получает XML из тела запроса. Содержимое проверяет читатель уведомлений.
 */
final readonly class XmlBody
{
    public const int MAX_BYTES = 16_384;

    public function read(ServerRequestInterface $request): string
    {
        $type = strtolower(trim(explode(';', $request->getHeaderLine('Content-Type'))[0]));
        if (!in_array($type, ['application/xml', 'text/xml'], true)) {
            throw new UnsupportedMediaType('application/xml');
        }

        $body = (string) $request->getBody();
        if (strlen($body) > self::MAX_BYTES) {
            throw new PayloadTooLarge();
        }

        return $body;
    }
}
