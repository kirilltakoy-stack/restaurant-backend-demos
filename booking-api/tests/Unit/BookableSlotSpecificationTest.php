<?php

declare(strict_types=1);

use App\Booking\Specification\BookableSlotSpecification;
use Psr\Clock\ClockInterface;

it('accepts only a slot that starts now or later and lasts from 30 minutes to 12 hours', function (
    string $start,
    string $end,
    bool $satisfied,
): void {
    $specification = new BookableSlotSpecification(new class () implements ClockInterface {
        #[Override]
        public function now(): DateTimeImmutable
        {
            return new DateTimeImmutable('2035-01-01T12:00:00Z');
        }
    });

    expect($specification->isSatisfiedBy(testSlot($start, $end)))->toBe($satisfied);
})->with([
    'starts now' => ['2035-01-01T15:00:00+03:00', '2035-01-01T13:00:00Z', true],
    'started a second ago' => ['2035-01-01T11:59:59Z', '2035-01-01T13:00:00Z', false],
    'shortest' => ['2035-01-01T18:00:00Z', '2035-01-01T18:30:00Z', true],
    'too short' => ['2035-01-01T18:00:00Z', '2035-01-01T18:29:59Z', false],
    'longest' => ['2035-01-01T18:00:00Z', '2035-01-02T06:00:00Z', true],
    'too long' => ['2035-01-01T18:00:00Z', '2035-01-02T06:00:01Z', false],
]);
