<?php

namespace App\Filament\Pages;

use App\Models\BuybackItem;
use App\Models\BuybackTransaction;
use App\Models\GoldProduct;
use App\Services\Buyback\QrLookupException;
use App\Services\Buyback\QrLookupFailure;
use App\Services\Buyback\QrLookupInput;
use App\Services\Buyback\QrLookupType;
use App\Services\Buyback\QrVerificationResult;
use App\Services\Buyback\QrVerificationService;
use App\Services\Buyback\QrVerificationSource;
use App\Services\Buyback\UnsupportedLookupException;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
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

    #[Locked]
    public int $verificationRequestToken = 0;

    /**
     * @var array{
     *     link: ?string,
     *     production_code: ?string,
     *     weight: ?string,
     *     product_name: ?string,
     *     collection: ?string,
     *     series: ?string,
     *     sku: ?string,
     *     item_core_code: ?string,
     *     purity: ?string,
     *     authenticity: ?string,
     *     source_type: 'camera'|'usb'|'manual_link'|'manual_code'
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

    public function scanManual(?string $submittedInput = null, ?int $requestToken = null): void
    {
        abort_unless(auth()->user()?->can('buyback.scan'), 403);

        $requestToken = $this->beginVerificationRequest($requestToken);

        if ($requestToken === null) {
            return;
        }

        if ($submittedInput !== null) {
            $this->barcodeInput = $submittedInput;
        }

        $this->resetVerificationState();

        $this->validate([
            'barcodeInput' => ['required', 'string', 'max:191'],
        ]);

        try {
            $input = QrLookupInput::from($this->barcodeInput);
        } catch (InvalidArgumentException $exception) {
            $this->addError('barcodeInput', $exception->getMessage());

            return;
        }

        if ($input->type === QrLookupType::Barcode) {
            $this->scanBarcode(
                $input->value,
                $this->scanMode,
                $requestToken,
                beginRequest: false,
                source: QrVerificationSource::ManualCode,
            );

            return;
        }

        $source = $input->type === QrLookupType::ProductionCode
            ? QrVerificationSource::ManualCode
            : QrVerificationSource::ManualLink;

        $this->verifyQresLink(
            $input->value,
            $this->scanMode,
            $source,
            $requestToken,
            $input,
            beginRequest: false,
        );
    }

    public function toggleManualCodeInput(): void
    {
        $this->manualCodeInputVisible = ! $this->manualCodeInputVisible;
    }

    public function scanBarcode(
        mixed $code,
        string $scanMode = 'camera',
        ?int $requestToken = null,
        bool $beginRequest = true,
        ?QrVerificationSource $source = null,
    ): void {
        abort_unless(auth()->user()?->can('buyback.scan'), 403);

        $requestToken = $beginRequest
            ? $this->beginVerificationRequest($requestToken)
            : ($requestToken ?? $this->verificationRequestToken);

        if ($requestToken === null) {
            return;
        }

        $this->scanMode = $scanMode === 'hardware' ? 'hardware' : 'camera';
        $source ??= $this->scanMode === 'hardware'
            ? QrVerificationSource::Usb
            : QrVerificationSource::Camera;
        if ($beginRequest) {
            $this->resetVerificationState();
        }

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

        try {
            $lookupInput = QrLookupInput::from($barcode);
        } catch (InvalidArgumentException) {
            $lookupInput = null;
        }

        if ($lookupInput?->type === QrLookupType::Link) {
            $this->verifyQresLink(
                $barcode,
                $this->scanMode,
                $source,
                $requestToken,
                $lookupInput,
                beginRequest: false,
            );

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
        $this->verifiedGoldInfo = (new QrVerificationResult(
            link: null,
            productionCode: $product->production_code,
            weight: is_numeric($product->weight) ? (string) $product->weight : null,
            purity: is_numeric($product->purity) ? (string) $product->purity : null,
            authenticity: $product->authenticity_status,
            productName: $product->goldType?->type_name,
            collection: null,
            series: null,
            sku: null,
            itemCoreCode: $barcode,
            source: $source,
        ))->toState();
        $this->barcodeInput = '';
        unset($this->scannedItems);

        $this->redirectToInspectionWhenScannableTargetReached($item);
    }

    public function verifyQresLink(
        ?string $scannedLink = null,
        string $scanMode = 'camera',
        QrVerificationSource $source = QrVerificationSource::Camera,
        ?int $requestToken = null,
        ?QrLookupInput $lookupInput = null,
        bool $beginRequest = true,
    ): void {
        abort_unless(auth()->user()?->can('buyback.scan'), 403);

        $requestToken = $beginRequest
            ? $this->beginVerificationRequest($requestToken)
            : ($requestToken ?? $this->verificationRequestToken);

        if ($requestToken === null) {
            return;
        }

        $this->scanMode = $scanMode === 'hardware' ? 'hardware' : 'camera';
        if ($beginRequest) {
            $this->resetVerificationState();
        }

        if ($this->hasReachedItemLimit($this->transaction)) {
            $this->rejectScanAtItemLimit();

            return;
        }

        try {
            $lookupInput ??= QrLookupInput::from($scannedLink ?? $this->barcodeInput);
        } catch (InvalidArgumentException $exception) {
            $this->showLookupFailure(
                new QrLookupException(QrLookupFailure::InvalidResponse, $exception->getMessage()),
                $requestToken,
            );

            return;
        }

        if ($lookupInput->type === QrLookupType::Barcode) {
            $this->showLookupFailure(
                new QrLookupException(QrLookupFailure::InvalidResponse, 'Masukkan link atau slug QR, bukan barcode produk.'),
                $requestToken,
            );

            return;
        }

        $link = match ($lookupInput->type) {
            QrLookupType::Link => $lookupInput->value,
            QrLookupType::Slug => 'q.hrta-dev.com/'.$lookupInput->value,
            QrLookupType::ProductionCode => $lookupInput->value,
            QrLookupType::Barcode => '',
        };

        if (
            $lookupInput->type !== QrLookupType::ProductionCode
            && $this->transaction->items()->where('qr_link_snapshot', $link)->exists()
        ) {
            $this->qresStatus = "QR {$link} sudah ada di transaksi ini.";

            $this->dispatch(
                'sweet-alert',
                icon: 'warning',
                title: 'QR sudah tercatat',
                text: 'QR code yang sama sudah ditambahkan ke transaksi saat ini.',
            );

            return;
        }

        try {
            $lookupResult = app(QrVerificationService::class)->lookup($lookupInput, $source);
        } catch (QrLookupException $exception) {
            $this->showLookupFailure($exception, $requestToken);

            return;
        }

        if (! $this->isCurrentVerificationRequest($requestToken)) {
            return;
        }

        $transaction = BuybackTransaction::query()
            ->whereKey($this->transactionId)
            ->with('goldType')
            ->firstOrFail();

        $item = DB::transaction(function () use (
            $transaction,
            $link,
            $lookupResult,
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
                weight: is_numeric($lookupResult->weight) ? (float) $lookupResult->weight : null,
            );

            if ($goldTypeId === null) {
                return 'type_limit_reached';
            }

            $item = $transaction->items()->create([
                'gold_type_id' => $goldTypeId,
                'identification_method' => 'qr_link',
                'identification_code' => $lookupResult->itemCoreCode,
                'qr_link_snapshot' => $link,
                'production_code_snapshot' => $lookupResult->productionCode,
                'sku_snapshot' => $lookupResult->sku,
                'weight_snapshot' => is_numeric($lookupResult->weight) ? (float) $lookupResult->weight : null,
                'authenticity_snapshot' => $lookupResult->authenticity,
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

        $this->verifiedGoldInfo = $lookupResult->toState();
        $this->qresWasVerified = true;
        $this->barcodeWasRecognized = true;
        $weightLabel = $lookupResult->weight !== null ? "{$lookupResult->weight} g" : 'berat tidak tersedia';
        $this->qresStatus = "QR {$link} diverifikasi — {$lookupResult->productName} ({$weightLabel})";
        $this->scanStatus = $this->qresStatus;
        $this->barcodeInput = '';

        unset($this->scannedItems);

        $this->redirectToInspectionWhenScannableTargetReached($item);
    }

    public function verifyQR(string $link, string $scanMode = 'camera', ?int $requestToken = null): void
    {
        abort_unless(auth()->user()?->can('buyback.scan'), 403);

        $this->verifyQresLink(
            $link,
            $scanMode,
            QrVerificationSource::Camera,
            $requestToken,
        );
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

    private function beginVerificationRequest(?int $requestToken): ?int
    {
        $requestToken ??= $this->verificationRequestToken + 1;

        if ($requestToken <= $this->verificationRequestToken) {
            return null;
        }

        $this->verificationRequestToken = $requestToken;

        return $requestToken;
    }

    private function isCurrentVerificationRequest(int $requestToken): bool
    {
        return $this->verificationRequestToken === $requestToken;
    }

    private function resetVerificationState(): void
    {
        $this->verifiedGoldInfo = null;
        $this->barcodeWasRecognized = false;
        $this->qresWasVerified = false;
        $this->qresStatus = null;
        $this->scanStatus = null;
        $this->resetErrorBag('barcodeInput');
    }

    private function showLookupFailure(QrLookupException $exception, int $requestToken): void
    {
        if (! $this->isCurrentVerificationRequest($requestToken)) {
            return;
        }

        Log::warning('Buyback QR lookup failed.', [
            'transaction_id' => $this->transactionId,
            'failure' => $exception->failure->value,
        ]);

        $this->qresStatus = $exception->getMessage();
        $title = match ($exception->failure) {
            QrLookupFailure::NotFound => 'QR tidak ditemukan',
            QrLookupFailure::UnsupportedLookup => 'Pencarian kode belum didukung',
            QrLookupFailure::AuthError => 'Verifikasi QREM perlu diperiksa',
            QrLookupFailure::UpstreamTimeout => 'QR tidak dapat diverifikasi',
            QrLookupFailure::InvalidResponse => 'Verifikasi QR gagal',
        };

        if ($exception instanceof UnsupportedLookupException) {
            $this->scanStatus = $this->qresStatus;
        }

        $this->dispatch(
            'sweet-alert',
            icon: 'error',
            title: $title,
            text: $this->qresStatus,
        );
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
