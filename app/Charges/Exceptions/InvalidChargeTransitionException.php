<?php

namespace App\Charges\Exceptions;

use App\Enums\ChargeStatus;
use RuntimeException;

class InvalidChargeTransitionException extends RuntimeException
{
    public function __construct(public readonly ChargeStatus $from, public readonly ChargeStatus $to)
    {
        parent::__construct("A charge cannot go from {$from->value} to {$to->value}.");
    }
}
