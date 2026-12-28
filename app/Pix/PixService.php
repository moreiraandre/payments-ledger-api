<?php

namespace App\Pix;

use App\Charges\ChargeStateMachine;
use App\Enums\ChargeStatus;
use App\Enums\PixPaymentStatus;
use App\Models\Charge;
use App\Models\PixPayment;
use App\Pix\Exceptions\PixException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Pix SIMULADO: gera o BR Code da cobrança e confirma o pagamento (o "callback" do PSP).
 * Confirmar = autorizar + capturar a cobrança, então o ledger e os webhooks funcionam como em qualquer pagamento.
 */
final class PixService
{
    public function __construct(private readonly ChargeStateMachine $machine) {}

    /** Gera o Pix da cobrança. Repetir devolve o mesmo (ou o renova, se já expirou sem pagamento). */
    public function create(Charge $charge): PixPayment
    {
        return DB::transaction(function () use ($charge): PixPayment {
            // Serializa criações concorrentes para a mesma cobrança.
            $locked = Charge::query()->whereKey($charge->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->currency !== 'BRL') {
                throw new PixException('pix_currency_not_supported', 'Pix only supports BRL charges.', 422, ['currency' => $locked->currency]);
            }

            if ($locked->status !== ChargeStatus::Pending) {
                throw new PixException('charge_not_payable', 'Only pending charges can be paid with Pix.', 409, ['status' => $locked->status->value]);
            }

            $existing = PixPayment::query()->where('charge_id', $locked->id)->first();

            if ($existing !== null && ! $existing->isExpired()) {
                return $existing;
            }

            $txid = strtoupper(Str::random(25));
            $attributes = [
                'txid' => $txid,
                'amount' => $locked->amount,
                'brcode' => BrCode::generate(
                    $locked->amount,
                    $txid,
                    config()->string('pix.merchant_name'),
                    config()->string('pix.merchant_city'),
                    config()->string('pix.location_host').'/cob/'.$txid,
                ),
                'expires_at' => now()->addSeconds(config()->integer('pix.expires_in')),
            ];

            if ($existing !== null) { // renovação do QR expirado
                $existing->update($attributes);

                return $existing;
            }

            return PixPayment::query()->create([
                'id' => (string) Str::uuid7(),
                'charge_id' => $locked->id,
                'status' => PixPaymentStatus::Pending,
                ...$attributes,
            ]);
        });
    }

    /**
     * Callback de confirmação. Idempotente: o mesmo `end_to_end_id` repetido devolve o pagamento já confirmado.
     */
    public function confirm(string $txid, int $amount, string $endToEndId): PixPayment
    {
        return DB::transaction(function () use ($txid, $amount, $endToEndId): PixPayment {
            $pix = PixPayment::query()->where('txid', $txid)->lockForUpdate()->first()
                ?? throw new PixException('pix_not_found', 'No Pix payment found for this txid.', 404);

            if ($pix->status === PixPaymentStatus::Paid) {
                if ($pix->end_to_end_id === $endToEndId) {
                    return $pix; // reentrega do mesmo callback
                }

                throw new PixException('pix_already_paid', 'This Pix payment was already confirmed.', 409);
            }

            if ($pix->amount !== $amount) {
                throw new PixException('pix_amount_mismatch', 'Paid amount does not match the charge.', 422, ['expected' => $pix->amount, 'received' => $amount]);
            }

            if ($pix->isExpired()) {
                throw new PixException('pix_expired', 'The Pix QR code has expired.', 409);
            }

            if (PixPayment::query()->where('end_to_end_id', $endToEndId)->exists()) {
                throw new PixException('pix_duplicate_end_to_end_id', 'This end_to_end_id was already used by another payment.', 409);
            }

            $charge = Charge::query()->findOrFail($pix->charge_id);
            $this->machine->transition($charge, ChargeStatus::Authorized, 'pix');
            $this->machine->transition($charge, ChargeStatus::Captured, 'pix');

            $pix->update([
                'status' => PixPaymentStatus::Paid,
                'paid_at' => now(),
                'end_to_end_id' => $endToEndId,
            ]);

            return $pix;
        });
    }

    /** Simula o cliente pagando o QR no app do banco: dispara o mesmo caminho do callback. */
    public function simulatePayment(Charge $charge): PixPayment
    {
        if (! config()->boolean('pix.simulation_enabled')) {
            throw new PixException('simulation_disabled', 'Pix payment simulation is disabled.', 404);
        }

        $pix = PixPayment::query()->where('charge_id', $charge->id)->first()
            ?? throw new PixException('pix_not_found', 'This charge has no Pix payment yet.', 404);

        return $this->confirm($pix->txid, $pix->amount, self::endToEndId());
    }

    /** Formato do E2E do Pix: "E" + ISPB (8) + data/hora (12) + sequencial (11) = 32 caracteres. */
    public static function endToEndId(): string
    {
        return 'E00000000'.now('UTC')->format('YmdHi').strtoupper(Str::random(11));
    }
}
