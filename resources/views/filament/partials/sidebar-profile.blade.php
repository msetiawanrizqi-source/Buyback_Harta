@php
    $user = filament()->auth()->user();
@endphp

<div
    class="admin-sidebar-profile"
    x-data="{
        theme: localStorage.getItem('theme') || @js(filament()->getDefaultThemeMode()->value),
        toggleTheme() {
            this.theme = this.theme === 'dark' ? 'light' : 'dark'
            window.dispatchEvent(new CustomEvent('theme-changed', { detail: this.theme }))
        },
    }"
>
    <div class="admin-sidebar-profile-identity">
        <x-filament-panels::avatar.user :user="$user" />
        <div class="admin-sidebar-profile-copy">
            <span>{{ filament()->getUserName($user) }}</span>
            <small>{{ $user->role?->role_name ?? 'Pengguna' }}</small>
        </div>
        @if (filament()->hasProfile())
            <a
                class="admin-sidebar-profile-account"
                href="{{ filament()->getProfileUrl() }}"
                aria-label="Buka profil"
            >
                <x-filament::icon icon="heroicon-o-user" class="h-4 w-4" />
            </a>
        @endif
    </div>

    @if (filament()->hasDarkMode() && ! filament()->hasDarkModeForced())
        <button
            class="admin-sidebar-profile-action"
            type="button"
            x-on:click="toggleTheme()"
            x-bind:aria-label="theme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme'"
        >
            <x-filament::icon icon="heroicon-o-sun" class="h-4 w-4" x-show="theme !== 'dark'" />
            <x-filament::icon icon="heroicon-o-moon" class="h-4 w-4" x-show="theme === 'dark'" x-cloak />
            <span x-text="theme === 'dark' ? 'Light theme' : 'Dark theme'"></span>
        </button>
    @endif

    <form method="POST" action="{{ filament()->getLogoutUrl() }}">
        @csrf
        <button class="admin-sidebar-profile-logout" type="submit">
            <x-filament::icon icon="heroicon-o-arrow-left-on-rectangle" class="h-4 w-4" />
            <span>Logout</span>
        </button>
    </form>
</div>
