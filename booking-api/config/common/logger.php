<?php

declare(strict_types=1);

use Monolog\Formatter\LineFormatter;
use Monolog\Handler\ErrorLogHandler;
use Monolog\Logger;
use Psr\Log\LoggerInterface;

return [
    LoggerInterface::class => static function (): LoggerInterface {
        $handler = new ErrorLogHandler();
        // Время добавляет сам журнал PHP.
        $handler->setFormatter(new LineFormatter('%channel%.%level_name%: %message% %context%', ignoreEmptyContextAndExtra: true));

        return new Logger('booking', [$handler]);
    },
];
