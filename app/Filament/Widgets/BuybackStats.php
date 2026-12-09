<?php

namespace App\Filament\Widgets;

use App\Models\BuybackItem;
use App\Models\BuybackTransaction;
use App\Models\Inspection;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class BuybackStats extends BaseWidget
{
    use ScopesDashboardDataByDepartment;

    protected static bool $isLazy = false;

    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $transactions = $this->scopeDashboardQueryToDepartment(
            BuybackTransaction::query(),
            'creator',
        );
        $items = $this->scopeDashboardQueryToDepartment(
            BuybackItem::query(),
            'transaction.creator',
        );
        $inspections = $this->scopeDashboardQueryToDepartment(
            Inspection::query(),
            'item.transaction.creator',
        );
        $itemCount = (clone $items)->count();
        $pendingItemCount = (clone $items)
            ->where('item_status', 'pending')
            ->count();
        $verifiedItemCount = (clone $items)
            ->whereNot('item_status', 'pending')
            ->count();
        $rejectedItemCount = (clone $inspections)
            ->where('result_status', 'rejected')
            ->count();
        $completedCount = (clone $transactions)
            ->whereIn(
                'transaction_status',
                BuybackTransaction::TRANSACTION_STATUS_GROUPS['completed']['statuses'],
            )
            ->count();
        $inProgressCount = (clone $transactions)
            ->whereIn(
                'transaction_status',
                BuybackTransaction::TRANSACTION_STATUS_GROUPS['in_progress']['statuses'],
            )
            ->count();

        return [
            Stat::make('Total Transaksi', (clone $transactions)->count())
                ->description('Seluruh transaksi buyback terdaftar')
                ->icon('heroicon-o-clipboard-document-list')
                ->color('primary'),
            Stat::make(BuybackTransaction::transactionStatusLabel('received'), (clone $transactions)
                ->whereIn(
                    'transaction_status',
                    BuybackTransaction::TRANSACTION_STATUS_GROUPS['received']['statuses'],
                )
                ->count())
                ->description('Transaksi yang baru diterima')
                ->icon('heroicon-o-clock')
                ->color('warning'),
            Stat::make('Transaksi Tertunda', (clone $transactions)->stale()->count())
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
