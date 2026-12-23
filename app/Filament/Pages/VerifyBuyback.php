<?php

namespace App\Filament\Pages;

use App\Models\BuybackItem;
use App\Models\BuybackTransaction;
use App\Models\GoldProduct;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

class VerifyBuyback extends Page
{
    protected static ?string $title = 'Verifikasi BuyBack';

    protected static ?string $slug = 'verifikasi-buyback';

    protected static bool $shouldRegisterNavigation = false;

    protected static string $view = 'filament.pages.verify-buyback';

    #[Locked]
    public int $transactionId;

    public string $scanMode = 'camera';

    public string $barcodeInput = '';

    public bool $manualCodeInputVisible = false;

    public ?string $scanStatus = null;

    public bool $barcodeWasRecognized = false;

    public ?string $qresStatus = null;

    public bool $qresWasVerified = false;

    /**
     * @var array{
     *     link: ?string,
     *     production_code: ?string,
     *     weight: ?string,
     *     product_name: ?string,
     *     collection: ?string,
     *     series: ?string,
     *     sku: ?string,
     *     item_core_code: ?string
     * }|null
     */
    #[Locked]
    public ?array $verifiedGoldInfo = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('buyback.scan'), 403);

        $this->transactionId = request()->integer('transaction');
        $this->scanMode = request()->query('scan_mode') === 'hardware' ? 'hardware' : 'camera';
        abort_unless($this->transactionId > 0, 404);
        $this->transaction;
    }

    public function canCompleteTransaction(): bool
    {
        return $this->transaction->canProceedToCompletion();
    }

    #[Computed]
    public function transaction(): BuybackTransaction
    {
        return BuybackTransaction::query()
            ->with(['channel', 'goldType', 'itemTypeTargets.goldType'])
            ->findOrFail($this->transactionId);
    }

    /**
     * @return Collection<int, BuybackItem>
     */
    #[Computed]
    public function scannedItems(): Collection
    {
        return $this->transaction
            ->items()
            ->with(['goldType', 'goldProduct', 'inspection'])
            ->latest('item_id')
            ->get();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('verifyQres')
                ->label('Verifikasi QR Code')
                ->icon('heroicon-o-qr-code')
                ->color('primary')
                ->action('openQresModal'),
            Action::make('backToDashboard')
                ->label('Kembali ke dashboard')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->url(Dashboard::getUrl()),
        ];
    }

    public function openQresModal(): void
    {
        $this->dispatch('openQresModal');
    }

    public function scanManual(): void
    {
        $this->validate([
            'barcodeInput' => ['required', 'string', 'max:191'],
        ]);

        $code = trim($this->barcodeInput);

        if (str_contains(mb_strtolower($code), 'q.hrta-dev.com/')) {
            $this->verifyQresLink($code, $this->scanMode);

            return;
        }

        $this->scanBarcode($code);
    }

    public function toggleManualCodeInput(): void
    {
        $this->manualCodeInputVisible = ! $this->manualCodeInputVisible;
    }

    public function scanBarcode(mixed $code, string $scanMode = 'camera'): void
    {
        abort_unless(auth()->user()?->can('buyback.scan'), 403);

        $this->scanMode = $scanMode === 'hardware' ? 'hardware' : 'camera';
        $this->verifiedGoldInfo = null;
        $this->qresStatus = null;
        $this->qresWasVerified = false;

        if ($this->hasReachedItemLimit($this->transaction)) {
            $this->rejectScanAtItemLimit();

            return;
        }

        if (! is_string($code)) {
            $this->barcodeWasRecognized = false;
            $this->scanStatus = 'Kode barcode tidak valid. Periksa kembali lalu coba lagi.';

            return;
        }

        $barcode = trim($code);

        if ($barcode === '' || mb_strlen($barcode) > 191) {
            $this->barcodeWasRecognized = false;
            $this->scanStatus = 'Kode barcode tidak valid. Periksa kembali lalu coba lagi.';

            return;
        }

        if (str_contains(mb_strtolower($barcode), 'q.hrta-dev.com/')) {
            $this->verifyQresLink($barcode, $this->scanMode);

            return;
        }

        $product = GoldProduct::query()
            ->with('goldType')
            ->where('barcode_value', $barcode)
            ->where('status', 'active')
            ->first();

        if (! $product) {
            $this->barcodeWasRecognized = false;
            $this->scanStatus = "Barcode {$barcode} tidak ditemukan di katalog produk Micro Goldbar atau Small Goldbar.";

            $this->dispatch(
                'sweet-alert',
                icon: 'error',
                title: 'Barcode tidak dikenali',
                text: 'Pastikan produk Micro Goldbar atau Small Goldbar sudah terdaftar dan berstatus aktif.',
            );

            return;
        }

        $item = DB::transaction(function () use ($barcode, $product): BuybackItem|false|string {
            $transaction = BuybackTransaction::query()
                ->whereKey($this->transactionId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($transaction->items()->where('identification_code', $barcode)->exists()) {
                return false;
            }

            if ($this->hasReachedItemLimit($transaction)) {
                return false;
            }

            $goldTypeId = $transaction->resolveGoldTypeIdForNextScannedItem(
                (int) $product->gold_type_id,
                is_numeric($product->weight) ? (float) $product->weight : null,
            );

            if ($goldTypeId === null) {
                return 'type_limit_reached';
            }

            $item = $transaction->items()->create([
                'gold_product_id' => $product->getKey(),
                'gold_type_id' => $goldTypeId,
                'identification_method' => 'barcode',
                'identification_code' => $barcode,
                'production_code_snapshot' => $product->production_code,
                'ema_code_snapshot' => $product->ema_code,
                'weight_snapshot' => $product->weight,
                'authenticity_snapshot' => $product->authenticity_status,
                'item_status' => 'pending',
            ]);

            $transaction->update(['transaction_status' => 'in_progress']);

            return $item;
        });

        if (is_string($item)) {
            $this->barcodeWasRecognized = false;
            $target = $this->transaction->itemTypeTargets()
                ->where('gold_type_id', $product->gold_type_id)
                ->first();
            $goldTypeName = $target?->goldTypeNameForHistory() ?? $product->goldType?->type_name;
            $productTypeLabel = BuybackTransaction::goldTypeLabel(
                $goldTypeName,
                null,
            ) ?? $goldTypeName ?? 'Jenis tidak diketahui';
            $this->scanStatus = "QR terdeteksi sebagai {$productTypeLabel}, tetapi jenis ini tidak sesuai dengan target penerimaan atau jumlah targetnya sudah terpenuhi. Periksa kembali QR dan target barang.";

            $this->dispatch(
                'sweet-alert',
                icon: 'warning',
                title: 'QR tidak dapat ditambahkan',
                text: $this->scanStatus,
            );

            return;
        }

        if (! $item) {
            $this->barcodeWasRecognized = false;
            $itemLimitReached = $this->hasReachedItemLimit($this->transaction);
            $this->scanStatus = $itemLimitReached
                ? 'Jumlah barang yang dipindai sudah mencapai target transaksi.'
                : "Barcode {$barcode} sudah ada di transaksi ini.";

            $this->dispatch(
                'sweet-alert',
                icon: 'warning',
                title: $itemLimitReached ? 'Target barang tercapai' : 'Barang sudah ditambahkan',
                text: $this->scanStatus,
            );

            return;
        }

        $item->load('goldType');
        $this->barcodeWasRecognized = true;
        $typeLabel = $item->goldTypeLabelForHistory() ?? 'Jenis belum ditentukan';
        $this->scanStatus = "Barcode {$barcode} dikenali — {$typeLabel}.";
        $this->barcodeInput = '';
        unset($this->scannedItems);

        $this->redirectToInspectionWhenScannableTargetReached($item);
    }

    public function verifyQresLink(?string $scannedLink = null, string $scanMode = 'camera'): void
    {
        abort_unless(auth()->user()?->can('buyback.scan'), 403);

        $this->scanMode = $scanMode === 'hardware' ? 'hardware' : 'camera';

        if ($this->hasReachedItemLimit($this->transaction)) {
            $this->rejectScanAtItemLimit();

            return;
        }

        $link = trim($scannedLink ?? $this->barcodeInput);
        $link = preg_replace('~^https?://~i', '', $link) ?? $link;
        $this->verifiedGoldInfo = null;
        $this->qresWasVerified = false;
        $this->barcodeWasRecognized = false;
        $this->qresStatus = null;
        $this->scanStatus = null;

        if ($link === '' || mb_strlen($link) > 255) {
            $this->qresStatus = 'Link QR tidak valid.';

            $this->dispatch(
                'sweet-alert',
                icon: 'error',
                title: 'Link tidak valid',
                text: 'Masukkan link dari hasil scan QR code.',
            );

            return;
        }

        if ($this->transaction->items()->where('qr_link_snapshot', $link)->exists()) {
            $this->qresStatus = "QR {$link} sudah ada di transaksi ini.";

            $this->dispatch(
                'sweet-alert',
                icon: 'warning',
                title: 'QR sudah tercatat',
                text: 'QR code yang sama sudah ditambahkan ke transaksi saat ini.',
            );

            return;
        }

        $apiKey = config('services.qrem.api_key');

        if (! is_string($apiKey) || trim($apiKey) === '') {
            Log::warning('QREM verification is missing API credentials.', [
                'transaction_id' => $this->transactionId,
            ]);

            $this->qresStatus = 'API key QREM belum diatur. Isi QREM_API_KEY di .env lalu jalankan php artisan config:clear.';

            $this->dispatch(
                'sweet-alert',
                icon: 'error',
                title: 'Konfigurasi QREM belum lengkap',
                text: $this->qresStatus,
            );

            return;
        }

        try {
            $response = Http::asForm()
                ->connectTimeout(5)
                ->timeout(15)
                ->withOptions(['verify' => config('services.qrem.ca_bundle')])
                ->post(config('services.qrem.url'), [
                    'username' => config('services.qrem.username', 'testAPI'),
                    'api_key' => $apiKey,
                    'link' => $link,
                ]);
        } catch (ConnectionException $exception) {
            Log::warning('QREM verification request could not connect.', [
                'transaction_id' => $this->transactionId,
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            $this->qresStatus = 'Periksa kembali QR yang dimasukkan. Jika QR sudah benar, periksa koneksi server lalu coba lagi.';

            $this->dispatch(
                'sweet-alert',
                icon: 'error',
                title: 'QR tidak dapat diverifikasi',
                text: $this->qresStatus,
            );

            return;
        }

        $statusCode = $response->status();
        $body = $response->json();

        Log::info('QREM verification response received.', [
            'transaction_id' => $this->transactionId,
            'http_status' => $statusCode,
            'api_status' => is_array($body) ? ($body['status'] ?? null) : null,
        ]);

        if ($statusCode !== 200 || ! is_array($body) || (string) ($body['status'] ?? '') !== '200') {
            $qrNotFound = $statusCode === 404 || (is_array($body) && (string) ($body['status'] ?? '') === '404');
            $message = $qrNotFound
                ? 'QR code tidak ditemukan. Pastikan QR yang dimasukkan benar.'
                : (is_array($body) && is_string($body['message'] ?? null)
                    ? $body['message']
                    : 'Gagal memverifikasi QR code dari QRES.');

            $this->qresStatus = $message;

            $this->dispatch(
                'sweet-alert',
                icon: 'error',
                title: $qrNotFound ? 'QR tidak ditemukan' : 'Verifikasi QR gagal',
                text: $message,
            );

            return;
        }

        $itemData = is_array($body['data'] ?? null)
            ? ($body['data']['item_qr'] ?? null)
            : null;

        if (! is_array($itemData)) {
            $this->qresStatus = 'Data item tidak ditemukan di respons API.';

            $this->dispatch(
                'sweet-alert',
                icon: 'error',
                title: 'Data tidak ditemukan',
                text: 'Respons API tidak mengandung data item QR.',
            );

            return;
        }

        $kodeItemCore = $this->qremText($itemData['kode_item_core'] ?? null) ?? $link;
        $produkNama = $this->qremText($itemData['produk_nama'] ?? null) ?? 'EmasKU';
        $gramasi = $this->qremText($itemData['gramasi'] ?? null);
        $productionCode = $this->qremText($itemData['kode_produksi'] ?? null);
        $sku = $this->qremText($itemData['sku'] ?? null);

        $transaction = BuybackTransaction::query()
            ->whereKey($this->transactionId)
            ->with('goldType')
            ->firstOrFail();

        $item = DB::transaction(function () use (
            $transaction,
            $link,
            $kodeItemCore,
            $gramasi,
            $productionCode,
            $sku,
        ): BuybackItem|string {
            $transaction = BuybackTransaction::query()
                ->whereKey($transaction->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($transaction->items()->where('qr_link_snapshot', $link)->exists()) {
                return 'duplicate';
            }

            if ($this->hasReachedItemLimit($transaction)) {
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
                'identification_code' => $kodeItemCore,
                'qr_link_snapshot' => $link,
                'production_code_snapshot' => $productionCode,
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
            if ($item === 'limit_reached') {
                $this->rejectScanAtItemLimit();

                return;
            }

            if ($item === 'type_limit_reached') {
                $this->qresStatus = 'Jenis atau berat pada QR ini tidak sesuai dengan target penerimaan, atau jumlah target untuk jenis tersebut sudah terpenuhi. Periksa kembali QR dan target barang.';

                $this->dispatch(
                    'sweet-alert',
                    icon: 'warning',
                    title: 'QR tidak dapat ditambahkan',
                    text: $this->qresStatus,
                );

                return;
            }

            $this->qresStatus = "QR {$link} sudah ada di transaksi ini.";

            $this->dispatch(
                'sweet-alert',
                icon: 'warning',
                title: 'Item sudah tercatat',
                text: 'QR code ini sudah ditambahkan ke transaksi saat ini.',
            );

            return;
        }

        $this->verifiedGoldInfo = [
            'link' => $this->qremText($itemData['link'] ?? null) ?? $link,
            'production_code' => $productionCode,
            'weight' => $gramasi,
            'product_name' => $produkNama,
            'collection' => $this->qremText($itemData['collection'] ?? null),
            'series' => $this->qremText($itemData['series'] ?? null),
            'sku' => $this->qremText($itemData['sku'] ?? null),
            'item_core_code' => $kodeItemCore,
        ];
        $this->qresWasVerified = true;
        $this->barcodeWasRecognized = true;
        $weightLabel = $gramasi !== null ? "{$gramasi} g" : 'berat tidak tersedia';
        $this->qresStatus = "QR {$link} diverifikasi — {$produkNama} ({$weightLabel})";
        $this->scanStatus = $this->qresStatus;
        $this->barcodeInput = '';

        unset($this->scannedItems);

        $this->redirectToInspectionWhenScannableTargetReached($item);
    }

    public function verifyQR(string $link, string $scanMode = 'camera'): void
    {
        abort_unless(auth()->user()?->can('buyback.scan'), 403);

        $this->verifyQresLink($link, $scanMode);
    }

    private function inspectionUrl(BuybackItem $item): string
    {
        return InspectBuyback::getUrl([
            'transaction' => $this->transactionId,
            'item' => $item->getKey(),
            ...($this->scanMode === 'hardware' ? ['scan_mode' => 'hardware'] : []),
        ]);
    }

    private function redirectToInspectionWhenScannableTargetReached(BuybackItem $item): void
    {
        if (! $this->transaction->hasReachedScannableItemTarget()) {
            return;
        }

        session()->flash('sweet-alert', [
            'icon' => 'success',
            'title' => 'Target scan tercapai',
            'text' => 'Semua barang yang perlu dipindai sudah tercatat. Lanjutkan pemeriksaan QC.',
        ]);

        $this->redirect($this->inspectionUrl($item));
    }

    private function qremText(mixed $value): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    private function hasReachedItemLimit(BuybackTransaction $transaction): bool
    {
        $expectedItemCount = (int) $transaction->expected_item_count;

        return $expectedItemCount > 0
            && $transaction->items()->count() >= $expectedItemCount;
    }

    private function rejectScanAtItemLimit(): void
    {
        $this->barcodeWasRecognized = false;
        $this->qresWasVerified = false;
        $this->scanStatus = 'Jumlah barang yang dipindai sudah mencapai target transaksi.';
        $this->qresStatus = $this->scanStatus;

        $this->dispatch(
            'sweet-alert',
            icon: 'warning',
            title: 'Target barang tercapai',
            text: $this->scanStatus,
        );
    }
}
