<?php

namespace App\Providers\Filament;

use App\Filament\AvatarProviders\HartadinataAvatarProvider;
use App\Filament\Pages\BuybackItemDetails;
use App\Filament\Pages\BuybackTransactionDetails;
use App\Filament\Pages\CompleteBuyback;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\InspectBuyback;
use App\Filament\Pages\InspectionRecommendationsPage;
use App\Filament\Pages\ManualInspectionChecklistPage;
use App\Filament\Pages\ReceiveBuybackTransaction;
use App\Filament\Pages\VerifyBuyback;
use App\Filament\Widgets\BuybackStats;
use App\Filament\Widgets\RecentBuybackTransactions;
use App\Filament\Widgets\WeightDiscrepancies;
use Filament\Enums\ThemeMode;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->brandName('Buyback Harta')
            ->brandLogo(asset('images/hartadinata-abadi.png'))
            ->darkModeBrandLogo(asset('images/hartadinata-abadi-dark.png'))
            ->brandLogoHeight('6rem')
            ->defaultAvatarProvider(HartadinataAvatarProvider::class)
            ->favicon(asset('images/hartadinata-favicon.png'))
            ->font('Instrument Sans')
            ->colors([
                'primary' => Color::hex('#C99700'),
                'gray' => Color::Zinc,
            ])
            ->darkMode()
            ->defaultThemeMode(ThemeMode::Light)
            ->login()
            ->renderHook(
                PanelsRenderHook::STYLES_AFTER,
                fn (): string => '<link rel="stylesheet" href="'.asset('css/filament/admin/theme.css').'">',
            )
            ->renderHook(
                PanelsRenderHook::SIDEBAR_FOOTER,
                fn (): string => auth()->check()
                    ? view('filament.partials.sidebar-profile')->render()
                    : '',
            )
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): string => <<<'HTML'
                    <script data-navigate-once>
                        (() => {
                            const titleSuffix = ' - Buyback Harta';
                            const shortenPageTitle = () => {
                                const title = document.title.trim();

                                if (title.endsWith(titleSuffix)) {
                                    document.title = title.slice(0, -titleSuffix.length).trim();
                                }
                            };

                            new MutationObserver(shortenPageTitle).observe(document.head, {
                                childList: true,
                                characterData: true,
                                subtree: true,
                            });

                            shortenPageTitle();
                            document.addEventListener('livewire:navigated', shortenPageTitle);
                        })();
                    </script>
                    HTML,
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): string => view('filament.partials.sweet-alert-assets')->render(),
            )
            ->sidebarWidth('14rem')
            ->sidebarCollapsibleOnDesktop()
            ->databaseTransactions()
            ->navigationGroups([
                NavigationGroup::make()->label('Operasional'),
                NavigationGroup::make()->label('Data Master'),
                NavigationGroup::make()->label('Manajemen Akses'),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->pages([
                Dashboard::class,
                BuybackItemDetails::class,
                BuybackTransactionDetails::class,
                ReceiveBuybackTransaction::class,
                VerifyBuyback::class,
                InspectBuyback::class,
                CompleteBuyback::class,
                ManualInspectionChecklistPage::class,
                InspectionRecommendationsPage::class,
            ])
            ->widgets([
                BuybackStats::class,
                RecentBuybackTransactions::class,
                WeightDiscrepancies::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
