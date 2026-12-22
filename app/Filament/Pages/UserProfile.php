<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;

class UserProfile extends Page
{
    protected static ?string $slug = 'profile';

    protected static ?string $title = 'Profil Pengguna';

    protected static bool $shouldRegisterNavigation = false;

    protected static string $view = 'filament.pages.user-profile';
}
