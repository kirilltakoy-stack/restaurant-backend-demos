<?php

declare(strict_types=1);

namespace App\Loyalty\Command\AccruePoints;

enum Outcome
{
    case Accrued;
    // Баллы за эту оплату уже начислены.
    case Duplicate;
    // За ту же оплату уже начислены баллы по другим данным.
    case Conflict;
    // Начислять баллы некому.
    case UnknownGuest;
}
