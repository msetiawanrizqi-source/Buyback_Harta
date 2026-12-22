@php
    $user = filament()->auth()->user();
    $profileErrors = session('profile_errors', []);
    $initials = str(filament()->getUserName($user))
        ->trim()
        ->explode(' ')
        ->filter()
        ->take(2)
        ->map(fn (string $segment): string => mb_strtoupper(mb_substr($segment, 0, 1)))
        ->join('');
@endphp

<div
    class="admin-sidebar-profile"
    x-data="{
        profileModalShouldOpen: @js($profileErrors !== []),
        changePassword: @js(! empty($profileErrors['current_password']) || ! empty($profileErrors['password']))
    }"
    x-init="$nextTick(() => { if (profileModalShouldOpen) $refs.profileModal.showModal() })"
>
    <button
        class="admin-sidebar-profile-identity"
        type="button"
        x-on:click="$refs.profileModal.showModal()"
        aria-haspopup="dialog"
        aria-controls="admin-profile-dialog"
        aria-label="Ubah profil"
    >
        <div class="admin-sidebar-profile-avatar" aria-hidden="true">{{ $initials }}</div>
        <div class="admin-sidebar-profile-copy">
            <span>{{ filament()->getUserName($user) }}</span>
            <small>{{ $user->role?->role_name ?? 'Pengguna' }}</small>
        </div>
        <x-filament::icon icon="heroicon-o-pencil-square" class="admin-sidebar-profile-edit-icon h-4 w-4" />
    </button>

    <dialog
        id="admin-profile-dialog"
        x-ref="profileModal"
        class="admin-profile-dialog"
        aria-labelledby="admin-profile-dialog-title"
        x-on:click.self="$refs.profileModal.close()"
    >
        <header class="mb-5 flex items-start justify-between gap-4">
            <div>
                <h2 id="admin-profile-dialog-title" class="text-lg font-semibold">Pengaturan profil</h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Ubah username atau perbarui password akun.</p>
            </div>
            <button type="button" class="admin-profile-dialog-close" x-on:click="$refs.profileModal.close()" aria-label="Tutup">
                <x-filament::icon icon="heroicon-o-x-mark" class="h-5 w-5" />
            </button>
        </header>

        <form method="POST" action="{{ route('admin.profile.update') }}" class="space-y-4">
            @csrf

            <label class="grid gap-y-1.5 text-sm font-medium text-gray-700 dark:text-gray-200">
                <span>Username</span>
                <x-filament::input.wrapper>
                    <x-filament::input
                        name="full_name"
                        type="text"
                        :value="old('full_name', $user->full_name)"
                        autocomplete="name"
                        maxlength="150"
                        required
                    />
                </x-filament::input.wrapper>
                @if (! empty($profileErrors['full_name']))
                    <span class="text-sm text-danger-600 dark:text-danger-400">{{ $profileErrors['full_name'][0] }}</span>
                @endif
            </label>

            <div>
                <x-filament::button
                    type="button"
                    color="gray"
                    outlined
                    icon="heroicon-o-key"
                    x-on:click="changePassword = !changePassword"
                    x-bind:aria-expanded="changePassword"
                    aria-controls="admin-profile-password-fields"
                >
                    <span x-text="changePassword ? 'Batal ubah password' : 'Ganti password'">Ganti password</span>
                </x-filament::button>

                <template x-if="changePassword">
                    <div id="admin-profile-password-fields" class="mt-4 space-y-4">
                        <label class="grid gap-y-1.5 text-sm font-medium text-gray-700 dark:text-gray-200">
                            <span>Password lama</span>
                            <x-filament::input.wrapper>
                                <x-filament::input
                                    name="current_password"
                                    type="password"
                                    autocomplete="current-password"
                                />
                            </x-filament::input.wrapper>
                            @if (! empty($profileErrors['current_password']))
                                <span class="text-sm text-danger-600 dark:text-danger-400">{{ $profileErrors['current_password'][0] }}</span>
                            @endif
                        </label>

                        <label class="grid gap-y-1.5 text-sm font-medium text-gray-700 dark:text-gray-200">
                            <span>Password baru</span>
                            <x-filament::input.wrapper>
                                <x-filament::input
                                    name="password"
                                    type="password"
                                    autocomplete="new-password"
                                    minlength="12"
                                />
                            </x-filament::input.wrapper>
                            <span class="text-xs font-normal text-gray-500 dark:text-gray-400">Minimal 12 karakter.</span>
                            @if (! empty($profileErrors['password']))
                                <span class="text-sm font-normal text-danger-600 dark:text-danger-400">{{ $profileErrors['password'][0] }}</span>
                            @endif
                        </label>
                    </div>
                </template>
            </div>

            <div class="flex justify-end gap-3 pt-2">
                <x-filament::button
                    type="button"
                    color="gray"
                    outlined
                    x-on:click="$refs.profileModal.close()"
                >
                    Batal
                </x-filament::button>
                <x-filament::button type="submit">Simpan perubahan</x-filament::button>
            </div>
        </form>
    </dialog>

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
