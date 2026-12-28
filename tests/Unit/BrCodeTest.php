<?php

use App\Pix\BrCode;
use App\Pix\Crc16;
use App\Pix\Exceptions\InvalidBrCodeException;

/** Implementação de referência independente (orientada a tabela) para cruzar com a bit a bit. */
function referenceCrc16(string $data): string
{
    static $table = null;
    if ($table === null) {
        for ($i = 0; $i < 256; $i++) {
            $c = $i << 8;
            for ($k = 0; $k < 8; $k++) {
                $c = ($c & 0x8000) ? (($c << 1) ^ 0x1021) : ($c << 1);
            }
            $table[$i] = $c & 0xFFFF;
        }
    }

    $crc = 0xFFFF;
    foreach (unpack('C*', $data) ?: [] as $byte) {
        $crc = (($crc << 8) & 0xFFFF) ^ $table[(($crc >> 8) ^ $byte) & 0xFF];
    }

    return sprintf('%04X', $crc);
}

function sampleBrCode(int $amount = 4250, string $txid = 'ABC123DEF456GHI789JKL0MNO'): string
{
    return BrCode::generate($amount, $txid, 'Loja Exemplo', 'São Paulo', 'pix.simulado.example/cob/'.$txid);
}

it('computes CRC16/CCITT-FALSE against the standard check values', function (string $input, string $expected) {
    expect(Crc16::ccittFalse($input))->toBe($expected);
})->with([
    'standard check value' => ['123456789', '29B1'],
    'empty input' => ['', 'FFFF'],
    'single char' => ['A', 'B915'],
]);

it('matches an independent table-driven CRC16 on arbitrary payloads', function () {
    foreach ([sampleBrCode(1), sampleBrCode(999_999_999), str_repeat('00020101021226', 40), random_bytes(300)] as $data) {
        expect(Crc16::ccittFalse($data))->toBe(referenceCrc16($data));
    }
});

it('generates a payload whose CRC16 validates', function () {
    $code = sampleBrCode();

    expect($code)->toStartWith('000201')
        ->and(substr($code, -8, 4))->toBe('6304')
        ->and(substr($code, -4))->toMatch('/^[0-9A-F]{4}$/')
        ->and(BrCode::hasValidCrc($code))->toBeTrue()
        ->and(Crc16::ccittFalse(substr($code, 0, -4)))->toBe(substr($code, -4));
});

it('encodes the EMV fields of a one-time dynamic Pix', function () {
    $fields = BrCode::parse(sampleBrCode(4250));

    expect($fields['00'])->toBe('01')
        ->and($fields['01'])->toBe('12')
        ->and($fields['52'])->toBe('0000')
        ->and($fields['53'])->toBe('986')
        ->and($fields['54'])->toBe('42.50')
        ->and($fields['58'])->toBe('BR')
        ->and($fields['59'])->toBe('LOJA EXEMPLO')
        ->and($fields['60'])->toBe('SAO PAULO')
        ->and(BrCode::parseTlv($fields['26']))->toBe(['00' => 'br.gov.bcb.pix', '25' => 'pix.simulado.example/cob/ABC123DEF456GHI789JKL0MNO'])
        ->and(BrCode::parseTlv($fields['62']))->toBe(['05' => 'ABC123DEF456GHI789JKL0MNO']);
});

it('formats the amount from integer cents without floats', function (int $cents, string $expected) {
    expect(BrCode::parse(sampleBrCode($cents))['54'])->toBe($expected);
})->with([[1, '0.01'], [99, '0.99'], [100, '1.00'], [123_456, '1234.56'], [100_000_000_000, '1000000000.00']]);

it('strips accents and symbols and truncates merchant name and city', function () {
    $code = BrCode::generate(100, 'TX1', 'José & Filhos — Comércio de Pão Ltda', 'São José dos Campos', 'x/y');
    $fields = BrCode::parse($code);

    expect($fields['59'])->toBe('JOSE FILHOS COMERCIO DE P')->and(strlen($fields['59']))->toBeLessThanOrEqual(25)
        ->and($fields['60'])->toBe('SAO JOSE DOS CA')->and(strlen($fields['60']))->toBeLessThanOrEqual(15);
});

it('detects any single-character tampering through the CRC', function () {
    $code = sampleBrCode();

    foreach ([20, 40, 60, 80] as $position) {
        $tampered = $code;
        $tampered[$position] = $tampered[$position] === '7' ? '8' : '7';

        expect(BrCode::hasValidCrc($tampered))->toBeFalse();
    }

    expect(fn () => BrCode::parse(substr($code, 0, -4).'0000'))->toThrow(InvalidBrCodeException::class, 'Invalid CRC16.');
});

it('accepts a lowercase CRC but rejects truncated payloads', function () {
    $code = sampleBrCode();

    expect(BrCode::hasValidCrc(substr($code, 0, -4).strtolower(substr($code, -4))))->toBeTrue()
        ->and(BrCode::hasValidCrc(''))->toBeFalse()
        ->and(BrCode::hasValidCrc('6304'))->toBeFalse()
        ->and(BrCode::hasValidCrc(substr($code, 0, -1)))->toBeFalse();
});

it('rejects malformed TLV structure', function (string $data) {
    expect(fn () => BrCode::parseTlv($data))->toThrow(InvalidBrCodeException::class);
})->with(['short header' => ['000'], 'non numeric id' => ['AB0201'], 'length beyond payload' => ['000501']]);

it('rejects invalid generation input', function (int $amount, string $txid) {
    expect(fn () => BrCode::generate($amount, $txid, 'Loja', 'SP', 'x/y'))->toThrow(InvalidBrCodeException::class);
})->with([
    'zero amount' => [0, 'TX1'],
    'negative amount' => [-5, 'TX1'],
    'empty txid' => [100, ''],
    'txid too long' => [100, str_repeat('A', 26)],
    'txid with symbols' => [100, 'TX-1'],
]);
