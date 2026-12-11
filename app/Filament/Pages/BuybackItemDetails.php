<?php

namespace App\Filament\Pages;

use App\Models\BuybackItem;
use App\Models\InspectionDetail;
use Filament\Pages\Page;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

class BuybackItemDetails extends Page
{
    protected static ?string $title = 'Detail Barang Buyback';

    protected static ?string $slug = 'buyback-items/{record}/detail';

    protected static bool $shouldRegisterNavigation = false;

    protected static string $view = 'filament.pages.buyback-item-details';

    protected ?string $maxContentWidth = 'full';

    #[Locked]
    public int $itemId;

    public function mount(int $record): void
    {
        abort_unless(
            auth()->user()?->can('dashboard.view') || auth()->user()?->can('items.view'),
            403,
        );

        abort_unless($record > 0, 404);

        $this->itemId = $record;

        $this->item;
    }

    #[Computed]
    public function item(): BuybackItem
    {
        return BuybackItem::query()
            ->with([
                'transaction.channel',
                'goldType',
                'goldProduct',
                'inspection.inspector.department',
                'inspection.details.checklist',
            ])
            ->findOrFail($this->itemId);
    }

    public function itemStatusLabel(?string $status): string
    {
        return match ($status) {
            'pending' => 'Menunggu pemeriksaan',
            'approved' => 'Lolos',
            'rejected' => 'Ditolak',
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
