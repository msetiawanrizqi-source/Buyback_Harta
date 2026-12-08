<?php

namespace App\Http\Controllers;

use App\Models\BuybackItem;
use App\Models\BuybackTransaction;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class QremVerifyController extends Controller
{
    public function verify(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'link' => ['required', 'string', 'max:255'],
            'transaction_id' => ['required', 'integer', 'exists:buyback_transactions,transaction_id'],
        ]);

        $link = trim($validated['link']);
        $transaction = BuybackTransaction::findOrFail((int) $validated['transaction_id']);

        $apiUrl = config('services.qrem.url');
        $username = config('services.qrem.username');
        $apiKey = config('services.qrem.api_key');

        if (
            ! is_string($apiUrl) || $apiUrl === ''
            || ! is_string($username) || $username === ''
            || ! is_string($apiKey) || $apiKey === ''
        ) {
            Log::error('QREM verification is missing API credentials.', [
                'transaction_id' => $transaction->transaction_id,
            ]);

            return back()->with('error', 'Layanan verifikasi QR belum dikonfigurasi.');
        }

        try {
            $response = Http::asForm()
                ->connectTimeout(5)
                ->timeout(15)
                ->withOptions(['verify' => config('services.qrem.ca_bundle')])
                ->post($apiUrl, [
                    'username' => $username,
                    'api_key' => $apiKey,
                    'link' => $link,
                ]);
        } catch (ConnectionException $exception) {
            Log::warning('QREM verification request failed to connect.', [
                'transaction_id' => $transaction->transaction_id,
                'exception' => $exception::class,
            ]);

            return back()->with('error', 'Gagal terhubung ke server verifikasi QR. Coba lagi nanti.');
        }

        $body = $response->json();

        Log::info('QREM verification response received.', [
            'transaction_id' => $transaction->transaction_id,
            'http_status' => $response->status(),
            'api_status' => is_array($body) ? ($body['status'] ?? null) : null,
        ]);

        if (! $response->successful() || ! is_array($body) || (string) ($body['status'] ?? '') !== '200') {
            $message = is_array($body) && is_string($body['message'] ?? null)
                ? $body['message']
                : 'Gagal memverifikasi QR code.';

            return back()->with('error', $message);
        }

        $itemData = is_array($body['data'] ?? null)
            ? ($body['data']['item_qr'] ?? null)
            : null;

        if (! is_array($itemData)) {
            return back()->with('error', 'Data item tidak ditemukan di respons API.');
        }

        $kodeItemCore = $itemData['kode_item_core'] ?? null;
        $produkNama = $itemData['produk_nama'] ?? '-';
        $gramasi = $itemData['gramasi'] ?? null;
        $sku = $itemData['sku'] ?? null;
        $sku = (is_string($sku) || is_numeric($sku)) ? trim((string) $sku) : null;
        $sku = $sku === '' ? null : $sku;

        $item = DB::transaction(function () use ($transaction, $itemData, $kodeItemCore, $link, $gramasi, $sku): BuybackItem|string {
            $transaction = BuybackTransaction::query()
                ->whereKey($transaction->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($transaction->expected_item_count > 0 && $transaction->items()->count() >= $transaction->expected_item_count) {
                return 'limit_reached';
            }

            $goldTypeId = $transaction->resolveGoldTypeIdForNextScannedItem(
                weight: is_numeric($gramasi) ? (float) $gramasi : null,
            );

            if ($goldTypeId === null) {
                return 'type_limit_reached';
            }

            $item = $transaction->items()->create([
                'gold_type_id' => $goldTypeId,
                'identification_method' => 'qr_link',
                'identification_code' => $kodeItemCore ?? $link,
                'production_code_snapshot' => $itemData['kode_produksi'] ?? null,
                'sku_snapshot' => $sku,
                'weight_snapshot' => is_numeric($gramasi) ? (float) $gramasi : null,
                'item_status' => 'pending',
            ]);

            if ($transaction->transaction_status === 'received') {
                $transaction->update(['transaction_status' => 'in_progress']);
            }

            return $item;
        });

        if (is_string($item)) {
            return back()->with('error', $item === 'limit_reached'
                ? 'Jumlah barang yang dipindai sudah mencapai target transaksi.'
                : 'QR ini bukan target scan Micro Goldbar, Small Goldbar, atau Goldbar; atau jumlah targetnya sudah terpenuhi.');
        }

        return back()
            ->with('success', "Verifikasi berhasil — {$produkNama} ({$gramasi} g)")
            ->with('verified_item', $item);
    }
}
