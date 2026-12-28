<?php

namespace App\Console\Commands;

use App\Enums\ApiPlan;
use App\Models\Tenant;
use Illuminate\Console\Command;

class CreateApiKey extends Command
{
    protected $signature = 'api-key:create
        {client : Nome do cliente (tenant); repetir o nome cria outra chave para o mesmo cliente}
        {--plan= : free, pro ou enterprise; define o plano do cliente (novo cliente: free)}';

    protected $description = 'Cria uma API key (token do Sanctum) e a exibe uma única vez';

    public function handle(): int
    {
        $client = $this->argument('client');
        $option = $this->option('plan');
        $plan = is_string($option) ? ApiPlan::tryFrom($option) : null;

        if (trim($client) === '' || mb_strlen($client) > 255) {
            $this->error('O nome do cliente deve ter de 1 a 255 caracteres.');

            return self::FAILURE;
        }

        if ($option !== null && $plan === null) {
            $this->error('Plano inválido. Use: '.implode(', ', array_column(ApiPlan::cases(), 'value')).'.');

            return self::FAILURE;
        }

        $tenant = Tenant::query()->firstOrCreate(['name' => trim($client)]);

        if ($plan !== null) {
            $tenant->update(['plan' => $plan]);
        }

        $token = $tenant->createToken('api-key');

        $this->info("API key criada (id {$token->accessToken->id}, plano {$tenant->plan->value}).");
        $this->line($token->plainTextToken);
        $this->warn('Guarde a chave agora: ela não pode ser exibida novamente.');

        return self::SUCCESS;
    }
}
