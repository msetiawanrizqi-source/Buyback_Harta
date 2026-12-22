@php
    $user = filament()->auth()->user();
    $avatarUrl = $user->profileAvatarUrl();
    $initials = str(filament()->getUserName($user))
        ->trim()
        ->explode(' ')
        ->filter()
        ->take(2)
        ->map(fn (string $segment): string => mb_strtoupper(mb_substr($segment, 0, 1)))
        ->join('');
@endphp

<div class="admin-sidebar-profile">
    <a
        class="admin-sidebar-profile-identity"
        href="{{ \App\Filament\Pages\UserProfile::getUrl() }}"
        aria-label="Buka profil pengguna"
    >
        <div class="admin-sidebar-profile-avatar" aria-hidden="true">
            @if ($avatarUrl)
                <img src="{{ $avatarUrl }}" alt="">
            @else
                {{ $initials }}
            @endif
        </div>
        <div class="admin-sidebar-profile-copy">
            <span>{{ filament()->getUserName($user) }}</span>
            <small>{{ $user->role?->role_name ?? 'Pengguna' }}</small>
        </div>
        <x-filament::icon icon="heroicon-o-pencil-square" class="admin-sidebar-profile-edit-icon h-4 w-4" />
    </a>

    @if (filament()->hasDarkMode() && ! filament()->hasDarkModeForced())
        <button
            class="admin-sidebar-profile-action"
            type="button"
            x-on:click="window.dispatchEvent(new CustomEvent('theme-changed', { detail: $store.theme === 'dark' ? 'light' : 'dark' }))"
            x-bind:aria-label="$store.theme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme'"
        >
            <x-filament::icon icon="heroicon-o-sun" class="h-4 w-4" x-show="$store.theme !== 'dark'" />
            <x-filament::icon icon="heroicon-o-moon" class="h-4 w-4" x-show="$store.theme === 'dark'" x-cloak />
            <span x-text="$store.theme === 'dark' ? 'Light theme' : 'Dark theme'">{{ filament()->getDefaultThemeMode()->value === 'dark' ? 'Light theme' : 'Dark theme' }}</span>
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
