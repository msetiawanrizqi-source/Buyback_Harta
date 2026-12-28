<?php

namespace App\Services\Buyback;

use InvalidArgumentException;

final readonly class QrLookupInput
{
    private function __construct(
        public QrLookupType $type,
        public string $value,
    ) {}

    public static function from(string $raw): self
    {
        $value = self::unwrap(trim($raw));

        if ($value === '' || mb_strlen($value) > 255) {
            throw new InvalidArgumentException('Masukkan link QR, slug, barcode, atau kode produksi yang valid.');
        }

        if (preg_match('~^(?:https?://)?q\.hrta-dev\.com/([A-Za-z0-9_-]{1,64})$~iD', $value, $matches) === 1) {
            return new self(QrLookupType::Link, 'q.hrta-dev.com/'.$matches[1]);
        }

        if (preg_match('/^\d{8}$|^\d{12,14}$/D', $value) === 1) {
            return new self(QrLookupType::Barcode, $value);
        }

        if (
            preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $value) === 1
            && (mb_strlen($value) <= 8 || strpbrk($value, '-_') !== false)
        ) {
            return new self(QrLookupType::Slug, $value);
        }

        if (preg_match('/^[A-Za-z0-9]{9,100}$/D', $value) === 1) {
            return new self(QrLookupType::ProductionCode, $value);
        }

        throw new InvalidArgumentException('Format kode tidak dikenali. Periksa kembali lalu coba lagi.');
    }

    private static function unwrap(string $value): string
    {
        $wrappers = [
            ['(', ')'],
            ['[', ']'],
            ['{', '}'],
            ['<', '>'],
            ['"', '"'],
            ["'", "'"],
        ];

        do {
            $previous = $value;

            foreach ($wrappers as [$opening, $closing]) {
                if (str_starts_with($value, $opening) && str_ends_with($value, $closing)) {
                    $value = trim(substr($value, 1, -1));
                    break;
                }
            }
        } while ($value !== $previous);

        return $value;
    }
}
