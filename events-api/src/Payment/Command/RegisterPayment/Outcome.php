<?php

declare(strict_types=1);

namespace App\Payment\Command\RegisterPayment;

enum Outcome
{
    case Recorded;
    // То же событие пришло повторно, оплата уже записана.
    case Duplicate;
    // Под тем же идентификатором события пришли другие данные.
    case Conflict;
}
