<?php

declare(strict_types=1);

use App\Infrastructure\Payment\Notification\XmlOrderPaidReader;
use App\Payment\Event\OrderPaid;
use App\Shared\Exception\InvalidValue;

it('reads a notification', function (): void {
    $event = (new XmlOrderPaidReader())->read(notificationXml());

    expect($event->eventId->toRfc4122())->toBe('019b52ab-1442-7000-8000-000000000001');
    expect($event->orderNumber->value)->toBe(731);
    expect($event->amount->amount)->toBe(159_900);
    expect($event->occurredAt->format(DATE_ATOM))->toBe('2026-12-29T18:30:00+03:00');
    expect($event->guestId)->toBeNull();
});

it('reads the guest when the cash register knows them', function (): void {
    $guestId = '019b52ab-1442-7000-8000-000000000003';

    expect((new XmlOrderPaidReader())->read(notificationXml(['GuestId' => $guestId]))->guestId?->toRfc4122())->toBe($guestId);
});

it('rejects everything outside the format', function (string $xml): void {
    expect(static fn (): OrderPaid => (new XmlOrderPaidReader())->read($xml))->toThrow(InvalidValue::class);
})->with([
    'empty' => [''],
    'broken' => ['<OrderPaid>'],
    'external entity' => ['<!DOCTYPE OrderPaid [<!ENTITY x SYSTEM "file:///etc/hostname">]>' . notificationXml(['OrderNumber' => '&x;'])],
    'DTD without entities' => ['<!DOCTYPE OrderPaid>' . notificationXml()],
    'DTD hidden in UTF-16' => [mb_convert_encoding('<?xml version="1.0" encoding="UTF-16"?><!DOCTYPE OrderPaid>' . notificationXml(), 'UTF-16')],
    'undefined entity' => [notificationXml(['OrderNumber' => '&x;'])],
    'wrong root' => ['<Payment/>'],
    'namespace' => [str_replace('<OrderPaid>', '<OrderPaid xmlns="urn:x">', notificationXml())],
    'attribute' => [str_replace('<Amount>', '<Amount unit="rub">', notificationXml())],
    'missing order number' => [str_replace('<OrderNumber>731</OrderNumber>', '', notificationXml())],
    'repeated field' => [str_replace('</OrderPaid>', '<Amount>1</Amount></OrderPaid>', notificationXml())],
    'unknown field' => [notificationXml(['Comment' => 'x'])],
    'nested element' => [notificationXml(['Amount' => '<b>1</b>'])],
    'text between fields' => [str_replace('<Amount>', 'x<Amount>', notificationXml())],
    'invalid UUID' => [notificationXml(['EventId' => '1'])],
    'invalid guest' => [notificationXml(['GuestId' => '1'])],
    'empty guest' => [notificationXml(['GuestId' => ''])],
    'guest before other fields' => [str_replace('<OrderPaid>', '<OrderPaid><GuestId>019b52ab-1442-7000-8000-000000000003</GuestId>', notificationXml())],
    'zero order number' => [notificationXml(['OrderNumber' => '0'])],
    'large order number' => [notificationXml(['OrderNumber' => '1000000000'])],
    'fractional amount' => [notificationXml(['Amount' => '1.5'])],
    'negative amount' => [notificationXml(['Amount' => '-1'])],
    'unknown currency' => [notificationXml(['Currency' => 'USD'])],
    'time without zone' => [notificationXml(['OccurredAt' => '2026-12-29T18:30:00'])],
    'time with zone name' => [notificationXml(['OccurredAt' => '2026-12-29T18:30:00Europe/Paris'])],
    'impossible date' => [notificationXml(['OccurredAt' => '2026-02-31T18:30:00Z'])],
    'year zero' => [notificationXml(['OccurredAt' => '0000-01-01T00:00:00Z'])],
]);
