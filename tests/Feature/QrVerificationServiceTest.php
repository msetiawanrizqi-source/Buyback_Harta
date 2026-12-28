<?php

namespace Tests\Feature;

use App\Services\Buyback\QrLookupException;
use App\Services\Buyback\QrLookupFailure;
use App\Services\Buyback\QrLookupInput;
use App\Services\Buyback\QrLookupType;
use App\Services\Buyback\QrVerificationService;
use App\Services\Buyback\QrVerificationSource;
use App\Services\Buyback\UnsupportedLookupException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class QrVerificationServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.qrem.url' => 'https://qremasku.hrta-dev.com/api/get/item/by_link',
            'services.qrem.username' => 'testAPI',
            'services.qrem.api_key' => 'test-api-key',
        ]);
    }

    public function test_standalone_slug_uses_the_by_link_contract_and_normalizes_the_result(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'qremasku.hrta-dev.com/api/get/item/by_link' => Http::response([
                'status' => '200',
                'data' => [
                    'item_qr' => [
                        'link' => 'q.hrta-dev.com/AbCdEfGh',
                        'kode_produksi' => 'BDRCeMuKl',
                        'gramasi' => '0.25',
                        'kadar' => '99.99',
                        'keaslian' => 'Asli',
                        'kode_item_core' => 'CORE-001',
                    ],
                ],
            ]),
        ]);

        $result = app(QrVerificationService::class)->lookup(
            QrLookupInput::from('AbCdEfGh'),
            QrVerificationSource::ManualLink,
        );

        Http::assertSent(fn (ClientRequest $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://qremasku.hrta-dev.com/api/get/item/by_link'
            && $request->data() === [
                'username' => 'testAPI',
                'api_key' => 'test-api-key',
                'link' => 'q.hrta-dev.com/AbCdEfGh',
            ]);
        $this->assertSame('BDRCeMuKl', $result->productionCode);
        $this->assertSame('0.25', $result->weight);
        $this->assertSame('99.99', $result->purity);
        $this->assertSame('Asli', $result->authenticity);
        $this->assertSame('manual_link', $result->toState()['source_type']);
    }

    public function test_production_code_is_rejected_without_using_the_by_link_endpoint(): void
    {
        Http::preventStrayRequests();

        try {
            app(QrVerificationService::class)->lookup(
                QrLookupInput::from('BDRCeMuKl'),
                QrVerificationSource::ManualCode,
            );
            $this->fail('A production-code lookup must be explicitly unsupported without a QREM adapter.');
        } catch (UnsupportedLookupException $exception) {
            $this->assertSame('unsupported_lookup', $exception->failure->value);
        }

        Http::assertNothingSent();
        $this->assertSame(QrLookupType::ProductionCode, QrLookupInput::from('BDRCeMuKl')->type);
    }

    public function test_malformed_success_response_is_classified_as_invalid_response(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'qremasku.hrta-dev.com/api/get/item/by_link' => Http::response([
                'status' => '200',
                'data' => ['item_qr' => 'unexpected response shape'],
            ]),
        ]);

        try {
            app(QrVerificationService::class)->lookup(
                QrLookupInput::from('q.hrta-dev.com/AbCdEfGh'),
                QrVerificationSource::Camera,
            );
            $this->fail('A malformed API payload must be rejected.');
        } catch (QrLookupException $exception) {
            $this->assertSame(QrLookupFailure::InvalidResponse, $exception->failure);
        }

        Http::assertSentCount(1);
    }
}
