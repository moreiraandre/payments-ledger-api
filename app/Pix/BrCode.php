<?php

namespace App\Pix;

use App\Pix\Exceptions\InvalidBrCodeException;
use Illuminate\Support\Str;

/**
 * Gera e valida o payload "copia e cola" do Pix (BR Code, EMV QRCPS-MPM), no formato de cobrança
 * dinâmica de uso único. SIMULAÇÃO: a URL do campo 26/25 é fictícia e não existe PSP por trás.
 *
 * Cada campo é TLV: id (2 dígitos) + tamanho (2 dígitos) + valor.
 */
final class BrCode
{
    public const GUI = 'br.gov.bcb.pix';

    /**
     * @param  int  $amount  centavos (nunca float)
     * @param  string  $txid  1 a 25 caracteres alfanuméricos
     */
    public static function generate(int $amount, string $txid, string $merchantName, string $merchantCity, string $locationUrl): string
    {
        if ($amount < 1) {
            throw new InvalidBrCodeException('Amount must be positive.');
        }

        if (preg_match('/^[A-Za-z0-9]{1,25}$/', $txid) !== 1) {
            throw new InvalidBrCodeException('txid must have 1 to 25 alphanumeric characters.');
        }

        $payload = self::tlv('00', '01')                                  // payload format indicator
            .self::tlv('01', '12')                                        // 12 = uso único
            .self::tlv('26', self::tlv('00', self::GUI).self::tlv('25', $locationUrl))
            .self::tlv('52', '0000')                                      // MCC
            .self::tlv('53', '986')                                       // BRL
            .self::tlv('54', sprintf('%d.%02d', intdiv($amount, 100), $amount % 100))
            .self::tlv('58', 'BR')
            .self::tlv('59', self::text($merchantName, 25))
            .self::tlv('60', self::text($merchantCity, 15))
            .self::tlv('62', self::tlv('05', $txid))
            .'6304';

        return $payload.Crc16::ccittFalse($payload);
    }

    /** O CRC (últimos 4 caracteres) confere com o resto do payload? */
    public static function hasValidCrc(string $brCode): bool
    {
        if (strlen($brCode) < 8 || ! str_contains(substr($brCode, -8), '6304')) {
            return false;
        }

        return hash_equals(Crc16::ccittFalse(substr($brCode, 0, -4)), strtoupper(substr($brCode, -4)));
    }

    /**
     * Lê os campos de primeiro nível. Lança exceção se o TLV estiver malformado ou o CRC não conferir.
     *
     * @return array<string, string> id => valor
     */
    public static function parse(string $brCode): array
    {
        if (! self::hasValidCrc($brCode)) {
            throw new InvalidBrCodeException('Invalid CRC16.');
        }

        return self::parseTlv($brCode);
    }

    /**
     * @return array<string, string>
     */
    public static function parseTlv(string $data): array
    {
        $fields = [];
        $offset = 0;
        $length = strlen($data);

        while ($offset < $length) {
            if ($offset + 4 > $length || preg_match('/^\d{2}$/', substr($data, $offset, 2)) !== 1 || preg_match('/^\d{2}$/', substr($data, $offset + 2, 2)) !== 1) {
                throw new InvalidBrCodeException('Malformed TLV header.');
            }

            $id = substr($data, $offset, 2);
            $size = (int) substr($data, $offset + 2, 2);

            if ($offset + 4 + $size > $length) {
                throw new InvalidBrCodeException("Field {$id} overflows the payload.");
            }

            $fields[$id] = substr($data, $offset + 4, $size);
            $offset += 4 + $size;
        }

        return $fields;
    }

    private static function tlv(string $id, string $value): string
    {
        if (strlen($value) > 99) {
            throw new InvalidBrCodeException("Field {$id} is longer than 99 characters.");
        }

        return $id.str_pad((string) strlen($value), 2, '0', STR_PAD_LEFT).$value;
    }

    /** Nome e cidade: ASCII maiúsculo sem acentos nem símbolos, com o tamanho máximo do campo. */
    private static function text(string $value, int $max): string
    {
        $clean = strtoupper(trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^A-Za-z0-9 ]/', '', Str::ascii($value)))));
        $text = rtrim(substr($clean, 0, $max));

        return $text === '' ? 'NA' : $text;
    }
}
