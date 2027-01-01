<?php

declare(strict_types=1);

use App\Infrastructure\Payment\Notification\XmlOrderPaidReader;
use App\Infrastructure\RabbitMq\InvalidMessage;
use App\Infrastructure\RabbitMq\OrderPaidJson;
use App\Payment\Exception\InvalidNotification;

/** @return array{xml: bool, json: bool} какие форматы принимают значение */
function acceptedBy(string $field, string $uuid): array
{
    $ids = ['eventId' => '019b52ab-1442-7000-8000-000000000001', $field => $uuid];
    $accepted = ['xml' => true, 'json' => true];
    try {
        (new XmlOrderPaidReader())->read(notificationXml([ucfirst($field) => $uuid]));
    } catch (InvalidNotification) {
        $accepted['xml'] = false;
    }
    try {
        (new OrderPaidJson())->decode(json_encode(
            [...$ids, 'orderNumber' => 731, 'amount' => 159_900, 'currency' => 'RUB', 'occurredAt' => '2026-12-29T18:30:00Z'],
            JSON_THROW_ON_ERROR,
        ));
    } catch (InvalidMessage) {
        $accepted['json'] = false;
    }

    return $accepted;
}

it('applies the same UUID rules to XML and JSON', function (string $field, string $uuid, bool $accepted): void {
    expect(acceptedBy($field, $uuid))->toBe(['xml' => $accepted, 'json' => $accepted]);
})->with(['eventId', 'guestId'])->with([
    'version 7' => ['019b52ab-1442-7000-8000-000000000002', true],
    'version 4' => ['7f0c7a52-6c1e-4b0a-9c39-2f6f0f1f7f11', true],
    'upper case' => ['019B52AB-1442-7000-8000-000000000002', true],
    'nil' => ['00000000-0000-0000-0000-000000000000', false],
    'version 9' => ['019b52ab-1442-9000-8000-000000000002', false],
    'wrong variant' => ['019b52ab-1442-7000-0000-000000000002', false],
    'line break' => ["019b52ab-1442-7000-8000-000000000002\n", false],
    'empty' => ['', false],
]);
