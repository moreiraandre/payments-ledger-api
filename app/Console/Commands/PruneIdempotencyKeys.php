<?php

namespace App\Console\Commands;

use App\Models\IdempotencyKey;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('idempotency:prune')]
#[Description('Remove chaves de idempotência expiradas')]
class PruneIdempotencyKeys extends Command
{
    public function handle(): int
    {
        $deleted = IdempotencyKey::query()->toBase()->where('expires_at', '<', now())->delete();

        $this->info("Removed {$deleted} expired idempotency key(s).");

        return self::SUCCESS;
    }
}
