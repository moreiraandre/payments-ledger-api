<?php

use App\Enums\ChargeStatus;

const VALID_TRANSITIONS = [
    'pending' => ['authorized', 'failed'],
    'authorized' => ['captured', 'failed'],
    'captured' => ['refunded'],
    'refunded' => [],
    'failed' => [],
];

it('allows exactly the documented transitions', function (ChargeStatus $from, ChargeStatus $to) {
    $expected = in_array($to->value, VALID_TRANSITIONS[$from->value], true);

    expect($from->canTransitionTo($to))->toBe($expected);
})->with(function () {
    foreach (ChargeStatus::cases() as $from) {
        foreach (ChargeStatus::cases() as $to) {
            yield "{$from->value} -> {$to->value}" => [$from, $to];
        }
    }
});

it('marks only refunded and failed as terminal', function () {
    expect(collect(ChargeStatus::cases())->filter->isTerminal()->map->value->values()->all())
        ->toBe(['refunded', 'failed']);
});
