<?php

declare(strict_types=1);

namespace App\Infrastructure\Payment\Notification;

use App\Infrastructure\Payment\EventTime;
use App\Infrastructure\Payment\EventUuid;
use App\Payment\Event\OrderPaid;
use App\Payment\Exception\InvalidNotification;
use App\Payment\Model\Payment\ValueObject\Currency;
use App\Payment\Model\Payment\ValueObject\Money;
use App\Payment\Model\Payment\ValueObject\OrderNumber;
use App\Payment\Notification\OrderPaidReader;
use DOMDocument;
use DOMDocumentType;
use DOMElement;
use DOMText;
use Override;

/**
 * Разбирает уведомление OrderPaid. Всё, чего нет в формате, считает ошибкой.
 */
final readonly class XmlOrderPaidReader implements OrderPaidReader
{
    private const array FIELDS = ['EventId', 'OrderNumber', 'Amount', 'Currency', 'OccurredAt'];
    private const string OPTIONAL_FIELD = 'GuestId';
    private const string POSITIVE_INTEGER = '/^[1-9]\d{0,17}$/D';

    #[Override]
    public function read(string $xml): OrderPaid
    {
        $fields = $this->fields($this->parse($xml));

        return new OrderPaid(
            eventId: EventUuid::parse($fields['EventId'] ?? '') ?? throw $this->invalidField('EventId'),
            orderNumber: new OrderNumber((int) $this->matching(self::POSITIVE_INTEGER, $fields, 'OrderNumber')),
            amount: new Money(
                (int) $this->matching(self::POSITIVE_INTEGER, $fields, 'Amount'),
                Currency::tryFrom($fields['Currency'] ?? '') ?? throw $this->invalidField('Currency'),
            ),
            occurredAt: EventTime::parse($fields['OccurredAt'] ?? '') ?? throw $this->invalidField('OccurredAt'),
            guestId: isset($fields[self::OPTIONAL_FIELD])
                ? EventUuid::parse($fields[self::OPTIONAL_FIELD]) ?? throw $this->invalidField(self::OPTIONAL_FIELD)
                : null,
        );
    }

    private function parse(string $xml): DOMElement
    {
        // DTD отклоняем до разбора, чтобы сущности не раскрывались. В UTF-16 поиск строки её бы не нашёл.
        if (preg_match('//u', $xml) !== 1 || str_contains($xml, "\0")) {
            throw new InvalidNotification('Уведомление должно быть в кодировке UTF-8.');
        }
        if (stripos($xml, '<!DOCTYPE') !== false) {
            throw new InvalidNotification('DTD в уведомлении запрещён.');
        }

        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $parsed = $xml !== '' && $document->loadXML($xml, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $root = $document->documentElement;
        if (!$parsed || $document->doctype instanceof DOMDocumentType || !$root instanceof DOMElement) {
            throw new InvalidNotification('Не удалось разобрать XML.');
        }

        return $root;
    }

    /** @return array<string, string> */
    private function fields(DOMElement $root): array
    {
        if ($root->nodeName !== 'OrderPaid' || $root->namespaceURI !== null || $root->hasAttributes()) {
            throw new InvalidNotification('Ожидается элемент OrderPaid без атрибутов.');
        }

        $fields = [];
        foreach ($root->childNodes as $node) {
            if ($node instanceof DOMText && trim($node->data) === '') {
                continue;
            }
            if (!$node instanceof DOMElement || $node->hasAttributes() || $node->childElementCount > 0 || isset($fields[$node->nodeName])) {
                throw $this->unexpectedStructure();
            }
            $fields[$node->nodeName] = $node->textContent;
        }
        if (!in_array(array_keys($fields), [self::FIELDS, [...self::FIELDS, self::OPTIONAL_FIELD]], true)) {
            throw $this->unexpectedStructure();
        }

        return $fields;
    }

    /** @param array<string, string> $fields */
    private function matching(string $pattern, array $fields, string $field): string
    {
        $value = $fields[$field] ?? '';

        return preg_match($pattern, $value) === 1 ? $value : throw $this->invalidField($field);
    }

    private function unexpectedStructure(): InvalidNotification
    {
        return new InvalidNotification('Передайте по одному разу и по порядку: ' . implode(', ', self::FIELDS) . '. Последним можно добавить ' . self::OPTIONAL_FIELD . '.');
    }

    private function invalidField(string $field): InvalidNotification
    {
        return new InvalidNotification(sprintf('Некорректное значение %s.', $field));
    }
}
