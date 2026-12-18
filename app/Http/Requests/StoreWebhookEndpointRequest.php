<?php

namespace App\Http\Requests;

use App\Enums\ChargeStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWebhookEndpointRequest extends FormRequest
{
    /**
     * Tipos de evento publicados pelo outbox, mais o curinga `*`.
     *
     * @return list<string>
     */
    public static function eventTypes(): array
    {
        return [
            '*',
            'charge.created',
            ...array_map(
                fn (ChargeStatus $status): string => 'charge.'.$status->value,
                array_filter(ChargeStatus::cases(), fn (ChargeStatus $s): bool => $s !== ChargeStatus::Pending),
            ),
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'url' => [
                'required', 'string', 'max:2048', 'url:http,https',
                config()->boolean('webhooks.require_https') ? 'starts_with:https://' : 'starts_with:http://,https://',
            ],
            'events' => ['nullable', 'array', 'min:1', 'max:20'],
            'events.*' => ['required', 'string', 'distinct', Rule::in(self::eventTypes())],
        ];
    }
}
