<?php

namespace App\Filament\Pages;

use App\Filament\Resources\BuybackItemResource;
use App\Filament\Resources\BuybackTransactionResource;
use App\Models\BuybackTransaction;
use App\Models\Inspection;
use App\Models\InspectionDetail;
use App\Models\InspectionRecommendation;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

class BuybackTransactionDetails extends Page
{
    protected static ?string $title = 'Detail Transaksi Buyback';

    protected static ?string $slug = 'transaksi-buyback/{record}/detail';

    protected static bool $shouldRegisterNavigation = false;

    protected static string $view = 'filament.pages.buyback-transaction-details';

    protected ?string $maxContentWidth = 'full';

    #[Locked]
    public int $transactionId;

    #[Locked]
    public string $returnTo = 'transactions';

    public function mount(int $record): void
    {
        abort_unless(
            auth()->user()?->can('dashboard.view') || auth()->user()?->can('transactions.view'),
            403,
        );

        abort_unless($record > 0, 404);

        $this->transactionId = $record;
        $this->returnTo = match (request()->query('from')) {
            'completed' => 'completed',
            'dashboard' => 'dashboard',
            default => 'transactions',
        };

        $this->transaction;
    }

    public function backUrl(): string
    {
        return match ($this->returnTo) {
            'completed' => BuybackItemResource::getUrl('index'),
            'dashboard' => Dashboard::getUrl(),
            default => BuybackTransactionResource::getUrl('index'),
        };
    }

    public function backLabel(): string
    {
        return match ($this->returnTo) {
            'completed' => 'Kembali ke Daftar Transaksi Selesai',
            'dashboard' => 'Kembali ke Dashboard',
            default => 'Kembali ke Daftar Transaksi',
        };
    }

    #[Computed]
    public function transaction(): BuybackTransaction
    {
        return BuybackTransaction::query()
            ->with([
                'channel',
                'creator.department',
                'items.goldType',
                'items.inspection.inspector.department',
                'items.inspection.details.checklist',
            ])
            ->withCount('items')
            ->findOrFail($this->transactionId);
    }

    /**
     * @return Collection<int, InspectionRecommendation>
     */
    #[Computed]
    public function activeRecommendations(): Collection
    {
        $snapshots = $this->transaction->inspectionRecommendationsForHistory();

        if ($snapshots !== null) {
            return $snapshots;
        }

        return InspectionRecommendation::query()
            ->where('is_active', true)
            ->orderBy('recommendation_id')
            ->get();
    }

    public function recommendationTextForScore(float|string|null $score): ?string
    {
        if (! is_numeric($score)) {
            return null;
        }

        $score = (float) $score;

        return $this->activeRecommendations
            ->first(fn (InspectionRecommendation $recommendation): bool => (float) $recommendation->minimum_score <= $score
                && (float) $recommendation->maximum_score >= $score)
            ?->recommendation_text;
    }

    public function recommendationTextForInspection(?Inspection $inspection): ?string
    {
        if ($inspection === null) {
            return null;
        }

        if ($inspection->recommendation_text_snapshot !== null) {
            return $inspection->recommendation_text_snapshot !== ''
                ? $inspection->recommendation_text_snapshot
                : null;
        }

        return $this->recommendationTextForScore($inspection->recommendation_score);
    }

    public function transactionStatusLabel(?string $status): string
    {
        return BuybackTransaction::transactionStatusLabel($status);
    }

    public function transactionStatusColor(?string $status): string
    {
        return BuybackTransaction::transactionStatusColor($status);
    }

    public function itemStatusLabel(?string $status): string
    {
        return match ($status) {
            'approved' => 'Lolos',
            'rejected' => 'Ditolak',
            'pending' => 'Menunggu pemeriksaan',
            default => filled($status) ? str($status)->headline()->toString() : '—',
        };
    }

    public function inspectionStatusLabel(?string $status): string
    {
        return match ($status) {
            'approved' => 'Lolos pemeriksaan',
            'rejected' => 'Ditolak',
            default => 'Belum diperiksa',
        };
    }

    public function identificationMethodLabel(?string $method): string
    {
        return match ($method) {
            'qr_link' => 'QR',
            'barcode' => 'Barcode',
            'production_code' => 'Kode produksi',
            'ema_code' => 'Kode EMA',
            'manual' => 'Manual',
            default => filled($method) ? str($method)->headline()->toString() : '—',
        };
    }

    public function inspectionDetailValue(InspectionDetail $detail): string
    {
        if (filled($detail->response_value)) {
            return $detail->response_value;
        }

        return match ($detail->result) {
            'pass' => 'Sesuai',
            'fail' => 'Tidak sesuai',
            'measured' => (string) ($detail->manual_value ?? 'Terukur'),
            'skipped' => 'Dilewati',
            default => filled($detail->result) ? str($detail->result)->headline()->toString() : '—',
        };
    }
}
