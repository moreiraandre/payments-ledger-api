<?php

namespace App\Enums;

/** Plano do cliente; define o limite de requisições (config `api.rate_limits`). */
enum ApiPlan: string
{
    case Free = 'free';
    case Pro = 'pro';
    case Enterprise = 'enterprise';

    public function requestsPerMinute(): int
    {
        return config()->integer('api.rate_limits.'.$this->value);
    }
}
