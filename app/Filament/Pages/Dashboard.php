<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\BuybackStats;
use App\Filament\Widgets\RecentBuybackTransactions;
use App\Filament\Widgets\WeightDiscrepancies;
use Filament\Actions\Action;
use Filament\Pages\Dashboard as BaseDashboard;

class Dashboard extends BaseDashboard
{
    protected static ?string $title = 'Dashboard Buyback';

    protected static string $view = 'filament.pages.dashboard';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('dashboard.view'), 403);
    }

    public function getWidgets(): array
    {
        return [
            BuybackStats::class,
            RecentBuybackTransactions::class,
            WeightDiscrepancies::class,
        ];
    }

    public function getColumns(): int|string|array
    {
        return 1;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('newTransaction')
                ->label('Informasi Penerimaan')
                ->icon('heroicon-o-plus')
                ->color('primary')
                ->url(ReceiveBuybackTransaction::getUrl()),
        ];
    }
}
