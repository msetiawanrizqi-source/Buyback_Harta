<?php

namespace App\Services\Buyback;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class QrVerificationService
{
    public function lookup(QrLookupInput $input, QrVerificationSource $source): QrVerificationResult
    {
        if ($input->type === QrLookupType::ProductionCode) {
            throw new UnsupportedLookupException;
        }

        if (! in_array($input->type, [QrLookupType::Link, QrLookupType::Slug], true)) {
            throw new QrLookupException(
                QrLookupFailure::InvalidResponse,
                'Tipe kode ini bukan link QR yang dapat diverifikasi.',
            );
        }

        $apiUrl = config('services.qrem.url');
        $username = config('services.qrem.username');
        $apiKey = config('services.qrem.api_key');

        if (! is_string($apiUrl) || trim($apiUrl) === '') {
            throw new QrLookupException(
                QrLookupFailure::InvalidResponse,
                'URL layanan verifikasi QREM belum dikonfigurasi.',
            );
        }
        $apiUrl = trim($apiUrl);

        if (! is_string($apiKey) || trim($apiKey) === '') {
            throw new QrLookupException(
                QrLookupFailure::AuthError,
                'API key QREM belum diatur. Isi QREM_API_KEY di .env lalu jalankan php artisan config:clear.',
            );
        }
        $apiKey = trim($apiKey);

        if (! is_string($username) || trim($username) === '') {
            throw new QrLookupException(
                QrLookupFailure::AuthError,
                'Username layanan verifikasi QREM belum dikonfigurasi.',
            );
        }
        $username = trim($username);

        try {
            $response = Http::asForm()
                ->connectTimeout(5)
                ->timeout(15)
                ->withOptions(['verify' => config('services.qrem.ca_bundle')])
                ->post($apiUrl, [
                    'username' => $username,
                    'api_key' => $apiKey,
                    'link' => $input->type === QrLookupType::Slug
                        ? 'q.hrta-dev.com/'.$input->value
                        : $input->value,
                ]);
        } catch (ConnectionException $exception) {
            Log::warning('QREM verification request could not connect.', [
                'exception' => $exception::class,
                'failure' => QrLookupFailure::UpstreamTimeout->value,
            ]);

            throw new QrLookupException(
                QrLookupFailure::UpstreamTimeout,
                'Periksa kembali QR yang dimasukkan. Jika QR sudah benar, periksa koneksi server lalu coba lagi.',
                previous: $exception,
            );
        }

        $body = $response->json();
        $apiStatus = is_array($body) ? (string) ($body['status'] ?? '') : '';

        Log::info('QREM verification response received.', [
            'http_status' => $response->status(),
            'api_status' => in_array($apiStatus, ['200', '401', '403', '404', '408', '504'], true) ? $apiStatus : 'other',
        ]);

        if (in_array($response->status(), [408, 504], true) || in_array($apiStatus, ['408', '504'], true)) {
            throw new QrLookupException(
                QrLookupFailure::UpstreamTimeout,
                'Layanan verifikasi QR terlalu lama merespons. Coba lagi.',
            );
        }

        if ($response->status() === 401 || $response->status() === 403 || in_array($apiStatus, ['401', '403'], true)) {
            throw new QrLookupException(
                QrLookupFailure::AuthError,
                'Kredensial layanan verifikasi QR ditolak. Hubungi administrator.',
            );
        }

        if ($response->status() === 404 || $apiStatus === '404') {
            throw new QrLookupException(
                QrLookupFailure::NotFound,
                'QR code tidak ditemukan. Pastikan QR yang dimasukkan benar.',
            );
        }

        if (! $response->successful() || ! is_array($body) || $apiStatus !== '200') {
            throw new QrLookupException(
                QrLookupFailure::InvalidResponse,
                'Layanan verifikasi QR memberikan respons yang tidak valid.',
            );
        }

        $itemData = is_array($body['data'] ?? null)
            ? ($body['data']['item_qr'] ?? null)
            : null;

        if (! is_array($itemData) || $itemData === []) {
            throw new QrLookupException(
                QrLookupFailure::InvalidResponse,
                'Data item tidak ditemukan di respons API.',
            );
        }

        $link = $input->type === QrLookupType::Slug
            ? 'q.hrta-dev.com/'.$input->value
            : $input->value;

        return new QrVerificationResult(
            link: $this->text($itemData['link'] ?? null) ?? $link,
            productionCode: $this->text($itemData['kode_produksi'] ?? null),
            weight: $this->text($itemData['gramasi'] ?? null),
            purity: $this->text($itemData['purity'] ?? $itemData['kadar'] ?? $itemData['kadar_karat'] ?? null),
            authenticity: $this->text($itemData['authenticity'] ?? $itemData['keaslian'] ?? $itemData['status_keaslian'] ?? null),
            productName: $this->text($itemData['produk_nama'] ?? null) ?? 'EmasKU',
            collection: $this->text($itemData['collection'] ?? null),
            series: $this->text($itemData['series'] ?? null),
            sku: $this->text($itemData['sku'] ?? null),
            itemCoreCode: $this->text($itemData['kode_item_core'] ?? null) ?? $link,
            source: $source,
        );
    }

    private function text(mixed $value): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}
