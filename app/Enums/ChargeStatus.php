<?php

namespace App\Enums;

/**
 * pending -> authorized -> captured -> refunded
 * pending | authorized -> failed
 */
enum ChargeStatus: string
{
    case Pending = 'pending';
    case Authorized = 'authorized';
    case Captured = 'captured';
    case Refunded = 'refunded';
    case Failed = 'failed';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending => [self::Authorized, self::Failed],
            self::Authorized => [self::Captured, self::Failed],
            self::Captured => [self::Refunded],
            self::Refunded, self::Failed => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }

    public function isTerminal(): bool
    {
        return $this->allowedTransitions() === [];
    }
}
