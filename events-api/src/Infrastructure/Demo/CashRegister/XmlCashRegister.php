<?php

declare(strict_types=1);

namespace App\Infrastructure\Demo\CashRegister;

use App\Demo\CashRegister\CashRegister;
use App\Payment\Command\PublishOrderPaid;
use App\Payment\Notification\OrderPaidReader;
use DateTimeImmutable;
use Override;
use Symfony\Component\Uid\Uuid;

/**
 * Составляет XML об оплате вымышленного заказа. Дальше он идёт через те же разбор и команду,
 * что и запрос в /v1/events, но публикуется с ключом демонстрации.
 */
final readonly class XmlCashRegister implements CashRegister
{
    private const string NOTIFICATION = <<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <OrderPaid>
            <EventId>%s</EventId>
            <OrderNumber>731</OrderNumber>
            <Amount>159900</Amount>
            <Currency>RUB</Currency>
            <OccurredAt>%s</OccurredAt>%s
        </OrderPaid>
        XML;

    public function __construct(
        private OrderPaidReader $reader,
        private PublishOrderPaid\Handler $publish,
    ) {
    }

    #[Override]
    public function reportPayment(Uuid $eventId, DateTimeImmutable $paidAt, Uuid $publicationId, ?Uuid $guestId = null): void
    {
        $guest = $guestId instanceof Uuid ? '<GuestId>' . $guestId->toRfc4122() . '</GuestId>' : '';
        $xml = sprintf(self::NOTIFICATION, $eventId->toRfc4122(), $paidAt->format(DATE_ATOM), $guest);

        $this->publish->handle(new PublishOrderPaid\Command($this->reader->read($xml), $publicationId));
    }
}
