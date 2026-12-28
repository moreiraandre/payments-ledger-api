<?php

namespace App\Console\Commands;

use App\Enums\ApiPlan;
use App\Models\ApiKey;
use Illuminate\Console\Command;

class CreateApiKey extends Command
{
    protected $signature = 'api-key:create {client : Nome do cliente} {--plan=free : free, pro ou enterprise}';

    protected $description = 'Cria uma API key e a exibe uma única vez';

    public function handle(): int
    {
        $client = $this->argument('client');
        $option = $this->option('plan');
        $plan = is_string($option) ? ApiPlan::tryFrom($option) : null;

        if (trim($client) === '' || mb_strlen($client) > 255) {
            $this->error('O nome do cliente deve ter de 1 a 255 caracteres.');

            return self::FAILURE;
        }

        if ($plan === null) {
            $this->error('Plano inválido. Use: '.implode(', ', array_column(ApiPlan::cases(), 'value')).'.');

            return self::FAILURE;
        }

        $plainText = ApiKey::generatePlainText();
        $apiKey = ApiKey::query()->create([
            'client_name' => $client,
            'plan' => $plan,
            'key_hash' => ApiKey::hash($plainText),
        ]);

        $this->info("API key criada (id {$apiKey->id}, plano {$plan->value}).");
        $this->line($plainText);
        $this->warn('Guarde a chave agora: ela não pode ser exibida novamente.');

        return self::SUCCESS;
    }
}
