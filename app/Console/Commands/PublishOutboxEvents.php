<?php

namespace App\Console\Commands;

use App\Outbox\OutboxPublisher;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('outbox:publish {--limit= : Eventos por lote (padrão: outbox.batch_size)}')]
#[Description('Publica eventos pendentes do outbox (varredor de segurança)')]
class PublishOutboxEvents extends Command
{
    public function handle(OutboxPublisher $publisher): int
    {
        $limit = is_numeric($this->option('limit')) ? (int) $this->option('limit') : config()->integer('outbox.batch_size');
        $total = 0;

        // Esvazia a fila de pendentes em lotes.
        do {
            $published = $publisher->publishPending($limit);
            $total += $published;
        } while ($published >= $limit);

        $this->info("Published {$total} outbox event(s).");

        return self::SUCCESS;
    }
}
