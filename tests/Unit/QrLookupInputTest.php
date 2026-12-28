<?php

namespace Tests\Unit;

use App\Services\Buyback\QrLookupInput;
use App\Services\Buyback\QrLookupType;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class QrLookupInputTest extends TestCase
{
    public function test_it_normalizes_qr_links_and_preserves_slug_case(): void
    {
        $input = QrLookupInput::from(' (HTTPS://Q.HRTA-DEV.COM/SlUg_01) ');

        $this->assertSame(QrLookupType::Link, $input->type);
        $this->assertSame('q.hrta-dev.com/SlUg_01', $input->value);
    }

    public function test_it_classifies_standalone_slugs_production_codes_and_barcodes(): void
    {
        $slug = QrLookupInput::from('[2qrvUEOX]');
        $productionCode = QrLookupInput::from('BDRCeMuKl');
        $barcode = QrLookupInput::from('8997215001842');

        $this->assertSame(QrLookupType::Slug, $slug->type);
        $this->assertSame('2qrvUEOX', $slug->value);
        $this->assertSame(QrLookupType::ProductionCode, $productionCode->type);
        $this->assertSame('BDRCeMuKl', $productionCode->value);
        $this->assertSame(QrLookupType::Barcode, $barcode->type);
    }

    public function test_it_rejects_empty_or_malformed_input(): void
    {
        foreach (['', '  ', 'https://other.example/slug', 'q.hrta-dev.com/a/b', 'has spaces'] as $value) {
            try {
                QrLookupInput::from($value);
                $this->fail("Expected {$value} to be rejected.");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
