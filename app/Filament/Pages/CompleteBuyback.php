<?php

namespace App\Filament\Pages;

use App\Models\BuybackItem;
use App\Models\BuybackTransaction;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

class CompleteBuyback extends Page
{
    protected static ?string $title = 'Penyelesaian BuyBack';

    protected static ?string $slug = 'penyelesaian-buyback';

    protected static bool $shouldRegisterNavigation = false;

    protected static string $view = 'filament.pages.complete-buyback';

    #[Locked]
    public int $transactionId;

    public string $itemSearch = '';

    public string $statusFilter = 'all';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('buyback.complete'), 403);

        $this->transactionId = request()->integer('transaction');

        abort_unless($this->transactionId > 0, 404);
        abort_unless(
            $this->transaction->transaction_status === 'completed'
                || $this->transaction->canProceedToCompletion(),
            404,
        );

        if ($this->transaction->transaction_status === 'received') {
            $this->advanceGoldbarOnlyTransactionToInProgress();
        }
    }

    #[Computed]
    public function transaction(): BuybackTransaction
    {
        return BuybackTransaction::query()
            ->with('channel')
            ->findOrFail($this->transactionId);
    }

    /**
     * @return Collection<int, BuybackItem>
     */
    #[Computed]
    public function items(): Collection
    {
        return $this->transaction
            ->items()
            ->with(['goldType', 'inspection.details.checklist'])
            ->orderBy('item_id')
            ->get();
    }

    /**
     * @return Collection<int, BuybackItem>
     */
    #[Computed]
    public function filteredItems(): Collection
    {
        return $this->items
            ->filter(function (BuybackItem $item): bool {
                $isKilobar = mb_strtolower(trim($item->goldTypeNameForHistory() ?? '')) === 'kilobar';
                $itemCode = $isKilobar
                    ? $item->ema_code_snapshot
                    : ($item->production_code_snapshot ?: $item->identification_code);
                $inspectionStatus = $item->inspection?->result_status;
                $statusLabel = match ($inspectionStatus) {
                    'approved' => 'Lolos',
                    'rejected' => 'Ditolak',
                    default => 'Belum diperiksa',
                };

                return $this->matchesSearch($this->itemSearch, [
                    $itemCode,
                    $item->goldTypeNameForHistory(),
                    $statusLabel,
                    $item->weight_snapshot,
                    $item->inspection?->details
                        ->first(fn ($detail) => mb_strtolower(trim((string) $detail->checklistNameForHistory())) === 'berat emas')
                        ?->manual_value,
                ]) && $this->matchesStatusFilter($this->statusFilter, $inspectionStatus);
            });
    }

    /**
     * @param  array<int, string|null>  $values
     */
    public function matchesSearch(string $search, array $values): bool
    {
        $search = trim($search);

        if ($search === '') {
            return true;
        }

        foreach ($values as $value) {
            if ($value !== null && mb_stripos($value, $search) !== false) {
                return true;
            }
        }

        return false;
    }

    public function matchesStatusFilter(string $filter, ?string $status): bool
    {
        return match ($filter) {
            'all' => true,
            'approved' => $status === 'approved',
            'rejected' => $status === 'rejected',
            'pending' => $status === null,
            default => false,
        };
    }

    public function hasReachedItemTarget(): bool
    {
        return $this->transaction->hasReachedItemTarget();
    }

    private function advanceGoldbarOnlyTransactionToInProgress(): void
    {
        DB::transaction(function (): void {
            $transaction = BuybackTransaction::query()
                ->whereKey($this->transactionId)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $transaction->transaction_status !== 'received'
                || ! $transaction->canProceedToCompletion()
            ) {
                return;
            }

            $items = $transaction->items()->get();

            if (
                $items->isNotEmpty()
                && $items->every(fn (BuybackItem $item): bool => mb_strtolower(
                    trim($item->goldTypeNameForHistory() ?? ''),
                ) === 'kilobar')
            ) {
                $transaction->update(['transaction_status' => 'in_progress']);
            }
        });

        unset($this->transaction);
    }

    public function completeTransaction(): void
    {
        abort_unless(auth()->user()?->can('buyback.complete'), 403);

        $completed = DB::transaction(function (): bool {
            $transaction = BuybackTransaction::query()
                ->whereKey($this->transactionId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($transaction->transaction_status === 'completed') {
                return true;
            }

            if (! $transaction->canProceedToCompletion()) {
                return false;
            }

            $transaction->update(['transaction_status' => 'completed']);

            return true;
        });

        if (! $completed) {
            $this->dispatch(
                'sweet-alert',
                icon: 'error',
                title: 'Pemeriksaan barang belum lengkap',
                text: 'Selesaikan pemeriksaan seluruh barang sebelum transaksi ditutup.',
            );

            return;
        }

        unset($this->transaction);

        $this->dispatch(
            'sweet-alert',
            icon: 'success',
            title: 'BuyBack selesai',
            text: 'Transaksi berhasil diselesaikan.',
        );
    }
}
