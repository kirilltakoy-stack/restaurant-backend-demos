<?php

declare(strict_types=1);

use App\Infrastructure\RabbitMq\InvalidMessage;
use App\Infrastructure\RabbitMq\OrderPaidJson;
use App\Payment\Event\OrderPaid;
use Symfony\Component\Uid\Uuid;

const MESSAGE_WITHOUT_GUEST = '{"eventId":"019b52ab-1442-7000-8000-000000000001","orderNumber":731,"amount":159900,"currency":"RUB","occurredAt":"2026-12-29T18:30:00+00:00"}';

it('keeps the format of messages without a guest', function (): void {
    $json = new OrderPaidJson();
    $event = $json->decode(MESSAGE_WITHOUT_GUEST);

    expect($event->guestId)->toBeNull();
    expect($json->encode($event))->toBe(MESSAGE_WITHOUT_GUEST);
});

it('treats an explicit null as an unknown guest', function (): void {
    expect((new OrderPaidJson())->decode(str_replace('}', ',"guestId":null}', MESSAGE_WITHOUT_GUEST))->guestId)->toBeNull();
});

it('passes the guest through the message', function (): void {
    $json = new OrderPaidJson();
    $event = testEvent(guestId: Uuid::v7());

    expect($json->decode($json->encode($event)))->toEqual($event);
});

it('rejects invalid values', function (string $field, mixed $value): void {
    $data = json_decode(MESSAGE_WITHOUT_GUEST, true, flags: JSON_THROW_ON_ERROR);
    $message = json_encode([...$data, $field => $value], JSON_THROW_ON_ERROR);

    expect(static fn (): OrderPaid => (new OrderPaidJson())->decode($message))->toThrow(InvalidMessage::class);
})->with(['eventId', 'guestId'])->with(['text' => ['1'], 'empty' => [''], 'number' => [1]]);
