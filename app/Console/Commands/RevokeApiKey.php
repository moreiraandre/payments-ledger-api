<?php

namespace App\Console\Commands;

use App\Models\PersonalAccessToken;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class RevokeApiKey extends Command
{
    protected $signature = 'api-key:revoke {id : Id da API key}';

    protected $description = 'Revoga uma API key';

    public function handle(): int
    {
        $id = $this->argument('id');
        $token = Str::isUuid($id) ? PersonalAccessToken::query()->find($id) : null;

        if ($token === null) {
            $this->error('API key não encontrada.');

            return self::FAILURE;
        }

        $token->delete();

        $this->info('API key revogada.');

        return self::SUCCESS;
    }
}
