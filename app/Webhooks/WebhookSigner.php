<?php

namespace App\Webhooks;

/**
 * Assinatura HMAC-SHA256 sobre "{timestamp}.{corpo bruto}", no estilo Stripe.
 * Header: `Webhook-Signature: t=<unix>,v1=<hex>`. O timestamp entra na assinatura
 * para o cliente rejeitar replays antigos.
 */
final class WebhookSigner
{
    public function sign(string $secret, int $timestamp, string $body): string
    {
        return hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }

    public function header(string $secret, int $timestamp, string $body): string
    {
        return 't='.$timestamp.',v1='.$this->sign($secret, $timestamp, $body);
    }
}
