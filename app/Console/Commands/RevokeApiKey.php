<?php

namespace App\Console\Commands;

use App\Models\ApiKey;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class RevokeApiKey extends Command
{
    protected $signature = 'api-key:revoke {id : Id da API key}';

    protected $description = 'Revoga uma API key';

    public function handle(): int
    {
        $id = $this->argument('id');
        $apiKey = Str::isUuid($id) ? ApiKey::query()->find($id) : null;

        if ($apiKey === null) {
            $this->error('API key não encontrada.');

            return self::FAILURE;
        }

        if ($apiKey->revoked_at === null) {
            $apiKey->update(['revoked_at' => now()]);
        }

        $this->info('API key revogada.');

        return self::SUCCESS;
    }
}
