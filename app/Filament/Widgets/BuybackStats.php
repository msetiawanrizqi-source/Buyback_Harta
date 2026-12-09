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
                ->description('Transaksi yang menunggu verifikasi')
                ->icon('heroicon-o-clock')
                ->color('warning'),
            Stat::make('Transaksi Tertunda', (clone $transactions)->stale()->count())
                ->description('Belum diperbarui selama lebih dari 24 jam')
                ->icon('heroicon-o-exclamation-triangle')
                ->color('danger'),
            Stat::make(BuybackTransaction::transactionStatusLabel('in_progress'), $inProgressCount)
                ->description('Transaksi sedang dalam pemeriksaan atau penyelesaian')
                ->icon('heroicon-o-arrow-path')
                ->color('primary'),
            Stat::make('Barang Ditolak', $rejectedItemCount)
                ->description('Barang yang ditolak saat pemeriksaan QC')
                ->icon('heroicon-o-x-circle')
                ->color('danger'),
            Stat::make(BuybackTransaction::transactionStatusLabel('completed'), $completedCount)
                ->description('Transaksi buyback telah diselesaikan')
                ->icon('heroicon-o-check-circle')
                ->color('success'),
        ];
    }
}
