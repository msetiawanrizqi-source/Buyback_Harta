<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\BuybackStats;
use App\Filament\Widgets\RecentBuybackTransactions;
use App\Filament\Widgets\ScopesDashboardDataByDepartment;
use Filament\Actions\Action;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;

class Dashboard extends BaseDashboard
{
    use HasFiltersForm {
        mountHasFilters as protected mountDashboardFilters;
    }
    use ScopesDashboardDataByDepartment;

    protected static ?string $title = 'Dashboard Buyback';

    protected static string $view = 'filament.pages.dashboard';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('dashboard.view'), 403);
    }

    public function mountHasFilters(): void
    {
        $this->mountDashboardFilters();
        $this->resetInvalidDashboardDepartmentFilter();
    }

    public function updatedFilters(): void
    {
        $this->resetInvalidDashboardDepartmentFilter();
    }

    private function resetInvalidDashboardDepartmentFilter(): void
    {
        $departmentId = $this->filters['department_id'] ?? null;

        if (
            ! $this->isDashboardAdministrator()
            || blank($departmentId)
            || array_key_exists((int) $departmentId, $this->dashboardDepartmentOptions())
        ) {
            return;
        }

        unset($this->filters['department_id'], $this->filters['channel_id']);
    }

    public function filtersForm(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Filter monitoring')
                    ->schema([
                        Select::make('department_id')
                            ->label('Departemen')
                            ->options(fn (): array => $this->dashboardDepartmentOptions())
                            ->placeholder('Semua departemen')
                            ->searchable()
                            ->preload()
                            ->native(false)
                            ->live()
                            ->afterStateUpdated(fn (Set $set): mixed => $set('channel_id', null))
                            ->visible(fn (): bool => $this->isDashboardAdministrator()),
                        Select::make('channel_id')
                            ->label('Channel')
                            ->options(fn (Get $get): array => $this->dashboardChannelOptions(
                                $get('department_id'),
                            ))
                            ->disabled(fn (Get $get): bool => $this->isDashboardAdministrator()
                                && blank($get('department_id')))
                            ->placeholder('Semua channel')
                            ->searchable()
                            ->preload()
                            ->native(false)
                            ->helperText(fn (Get $get): ?string => $this->isDashboardAdministrator()
                                && blank($get('department_id'))
                                ? 'Pilih departemen terlebih dahulu untuk melihat channel.'
                                : null),
                    ])
                    ->columns(2),
            ])
            ->statePath('filters')
            ->live();
    }

    public function persistsFiltersInSession(): bool
    {
        return false;
    }

    public function getWidgets(): array
    {
        return [
            BuybackStats::class,
            RecentBuybackTransactions::class,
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
                ->visible(fn (): bool => auth()->user()?->can('buyback.receive') ?? false)
                ->url(ReceiveBuybackTransaction::getUrl()),
        ];
    }
}
