<?php

namespace App\Filament\Widgets;

use App\Models\BuybackItem;
use App\Models\BuybackTransaction;
use App\Models\Inspection;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class BuybackStats extends BaseWidget
{
    protected static bool $isLazy = false;

    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $itemCount = BuybackItem::query()->count();
        $pendingItemCount = BuybackItem::query()
            ->where('item_status', 'pending')
            ->count();
        $verifiedItemCount = BuybackItem::query()
            ->whereNot('item_status', 'pending')
            ->count();
        $rejectedItemCount = Inspection::query()
            ->where('result_status', 'rejected')
            ->count();
        $completedCount = BuybackTransaction::query()
            ->whereIn(
                'transaction_status',
                BuybackTransaction::TRANSACTION_STATUS_GROUPS['completed']['statuses'],
            )
            ->count();
        $inProgressCount = BuybackTransaction::query()
            ->whereIn(
                'transaction_status',
                BuybackTransaction::TRANSACTION_STATUS_GROUPS['in_progress']['statuses'],
            )
            ->count();

        return [
            Stat::make('Total Transaksi', BuybackTransaction::query()->count())
                ->description('Seluruh transaksi buyback terdaftar')
                ->icon('heroicon-o-clipboard-document-list')
                ->color('primary'),
            Stat::make(BuybackTransaction::transactionStatusLabel('received'), BuybackTransaction::query()
                ->whereIn(
                    'transaction_status',
                    BuybackTransaction::TRANSACTION_STATUS_GROUPS['received']['statuses'],
                )
                ->count())
                ->description('Transaksi yang baru diterima')
                ->icon('heroicon-o-clock')
                ->color('warning'),
            Stat::make('Transaksi Tertunda', BuybackTransaction::stale()->count())
                ->description('Tidak ada aktivitas lebih dari 24 jam')
                ->icon('heroicon-o-exclamation-triangle')
                ->color('danger'),
            Stat::make(BuybackTransaction::transactionStatusLabel('in_progress'), $inProgressCount)
                ->description('Verifikasi atau pemeriksaan sedang berlangsung')
                ->icon('heroicon-o-arrow-path')
                ->color('primary'),
            Stat::make('Total Barang Terverifikasi', $verifiedItemCount)
                ->description('Barang yang sudah lolos atau ditolak pada QC')
                ->icon('heroicon-o-check-badge')
                ->color('success'),
            Stat::make('Belum Diperiksa', $pendingItemCount)
                ->description("Dari {$itemCount} barang yang tercatat")
                ->icon('heroicon-o-magnifying-glass')
                ->color('warning'),
            Stat::make('Barang Ditolak', $rejectedItemCount)
                ->description('Barang yang gagal pemeriksaan QC')
                ->icon('heroicon-o-x-circle')
                ->color('danger'),
            Stat::make(BuybackTransaction::transactionStatusLabel('completed'), $completedCount)
                ->description('Transaksi buyback telah diselesaikan')
                ->icon('heroicon-o-check-circle')
                ->color('success'),
        ];
    }
}
