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
            ->where('transaction_status', 'completed')
            ->count();
        $inProgressCount = BuybackTransaction::query()
            ->whereIn('transaction_status', ['in_progress', 'in_inspection'])
            ->count();

        return [
            Stat::make('Total Transaksi', BuybackTransaction::query()->count())
                ->description('Seluruh transaksi buyback terdaftar')
                ->icon('heroicon-o-clipboard-document-list')
                ->color('primary'),
            Stat::make('Menunggu Verifikasi', BuybackTransaction::query()
                ->where('transaction_status', 'received')
                ->count())
                ->description('Transaksi yang baru diterima')
                ->icon('heroicon-o-clock')
                ->color('warning'),
            Stat::make('Transaksi Tertunda', BuybackTransaction::stale()->count())
                ->description('Tidak ada aktivitas lebih dari 24 jam')
                ->icon('heroicon-o-exclamation-triangle')
                ->color('danger'),
            Stat::make('Transaksi Berjalan', $inProgressCount)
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
            Stat::make('Transaksi Selesai', $completedCount)
                ->description('Transaksi buyback telah diselesaikan')
                ->icon('heroicon-o-check-circle')
                ->color('success'),
        ];
    }
}
