<x-filament-panels::page>
    @php
        $user = filament()->auth()->user();
        $avatarUrl = $user->profileAvatarUrl();
        $dashboardUrl = \App\Filament\Pages\Dashboard::getUrl();
        $profileCancelUrl = url()->previous($dashboardUrl);
        $profileCancelOrigin = parse_url($profileCancelUrl);
        $currentOrigin = parse_url(request()->root());
        $profileCancelPath = $profileCancelOrigin['path'] ?? null;
        $currentPath = request()->getPathInfo();
        $isSameOrigin = strtolower($profileCancelOrigin['scheme'] ?? '') === strtolower($currentOrigin['scheme'] ?? '')
            && strtolower($profileCancelOrigin['host'] ?? '') === strtolower($currentOrigin['host'] ?? '')
            && ($profileCancelOrigin['port'] ?? null) === ($currentOrigin['port'] ?? null);
        if (! $isSameOrigin || trim((string) $profileCancelPath, '/') === trim($currentPath, '/')) {
            $profileCancelUrl = $dashboardUrl;
        }
        $profileErrors = session('profile_errors', []);
        $passwordErrors = session('password_errors', []);
        $initials = str(filament()->getUserName($user))
            ->trim()
            ->explode(' ')
            ->filter()
            ->take(2)
            ->map(fn (string $segment): string => mb_strtoupper(mb_substr($segment, 0, 1)))
            ->join('');
    @endphp

    <div
        class="admin-user-profile"
        x-data="{ avatarPreview: @js($avatarUrl) }"
    >
        @if (session('profile_status'))
            <div class="admin-user-profile-alert" role="status">{{ session('profile_status') }}</div>
        @endif
        @if (session('password_status'))
            <div class="admin-user-profile-alert" role="status">{{ session('password_status') }}</div>
        @endif

        <form method="POST" action="{{ route('admin.profile.update') }}" enctype="multipart/form-data">
            @csrf

            <section class="admin-profile-banner" aria-label="Foto profil">
                <label class="admin-profile-avatar-upload" aria-label="Ganti foto profil">
                    <span class="admin-profile-avatar" aria-hidden="true">
                        <template x-if="avatarPreview">
                            <img x-bind:src="avatarPreview" alt="">
                        </template>
                        <span x-show="!avatarPreview">{{ $initials }}</span>
                    </span>
                    <span class="admin-profile-avatar-camera" aria-hidden="true">
                        <x-filament::icon icon="heroicon-o-camera" class="h-4 w-4" />
                    </span>
                    <input
                        class="sr-only"
                        type="file"
                        name="avatar"
                        accept=".jpg,.jpeg,.png,.webp"
                        x-on:change="avatarPreview = $event.target.files[0] ? URL.createObjectURL($event.target.files[0]) : @js($avatarUrl)"
                    >
                </label>
                <div class="admin-profile-banner-copy">
                    <div class="admin-profile-banner-identity">
                        <h2>{{ filament()->getUserName($user) }}</h2>
                        <p>{{ $user->role?->role_name ?? 'Pengguna' }}</p>
                        @if (! empty($profileErrors['avatar']))
                            <p class="admin-profile-error">{{ $profileErrors['avatar'][0] }}</p>
                        @endif
                    </div>
                </div>
                @if ($avatarUrl)
                    <button
                        class="admin-profile-remove-avatar"
                        type="submit"
                        name="remove_avatar"
                        value="1"
                    >
                        Hapus Foto
                    </button>
                @endif
            </section>

            <div class="admin-profile-cards">
                <section class="admin-profile-card" aria-labelledby="admin-profile-info-title">
                    <div class="admin-profile-card-heading">
                        <span class="admin-profile-card-icon">
                            <x-filament::icon icon="heroicon-o-user" class="h-5 w-5" />
                        </span>
                        <div>
                            <h2 id="admin-profile-info-title">Informasi Profil</h2>
                            <p>Informasi dasar akun Anda.</p>
                        </div>
                    </div>

                    <label class="admin-profile-field">
                        <span>Nama Lengkap</span>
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
                            <span class="admin-profile-error">{{ $profileErrors['full_name'][0] }}</span>
                        @endif
                    </label>

                    <label class="admin-profile-field admin-profile-readonly-field">
                        <span>Email</span>
                        <x-filament::input.wrapper>
                            <x-filament::input
                                name="email"
                                type="email"
                                :value="$user->email"
                                autocomplete="email"
                                maxlength="191"
                                readonly
                            />
                            <x-slot name="suffix">
                                <x-filament::icon
                                    icon="heroicon-o-lock-closed"
                                    class="h-4 w-4 text-gray-400 pointer-events-none"
                                    aria-hidden="true"
                                />
                            </x-slot>
                        </x-filament::input.wrapper>
                        @if (! empty($profileErrors['email']))
                            <span class="admin-profile-error">{{ $profileErrors['email'][0] }}</span>
                        @endif
                    </label>

                    <label class="admin-profile-field admin-profile-readonly-field">
                        <span>Departemen</span>
                        <x-filament::input.wrapper>
                            <x-filament::input
                                type="text"
                                :value="$user->department?->department_name ?? 'Belum ditentukan'"
                                disabled
                            />
                            <x-slot name="suffix">
                                <x-filament::icon
                                    icon="heroicon-o-lock-closed"
                                    class="h-4 w-4 text-gray-400 pointer-events-none"
                                    aria-hidden="true"
                                />
                            </x-slot>
                        </x-filament::input.wrapper>
                        <small>Departemen dikelola oleh administrator.</small>
                    </label>
                </section>

                <section class="admin-profile-card" aria-labelledby="admin-profile-security-title">
                    <div class="admin-profile-card-heading">
                        <span class="admin-profile-card-icon">
                            <x-filament::icon icon="heroicon-o-shield-check" class="h-5 w-5" />
                        </span>
                        <div>
                            <h2 id="admin-profile-security-title">Keamanan Akun</h2>
                            <p>Atur ulang password untuk menjaga keamanan akun Anda.</p>
                        </div>
                    </div>

                    <div class="admin-profile-password-row">
                        <div>
                            <strong>Password</strong>
                            <span class="admin-profile-password-mask" aria-label="Password tersimpan">••••••••••••</span>
                        </div>
                        <button
                            class="admin-profile-password-button"
                            type="button"
                            x-on:click="$refs.passwordModal.showModal()"
                        >
                            <x-filament::icon icon="heroicon-o-pencil-square" class="h-4 w-4" />
                            Ubah Password
                        </button>
                    </div>
                </section>
            </div>

            <div class="admin-profile-actions">
                <a class="admin-profile-cancel-button" href="{{ $profileCancelUrl }}">Batal</a>
                <x-filament::button type="submit" icon="heroicon-o-check">
                    Simpan Perubahan
                </x-filament::button>
            </div>
        </form>

        <dialog
            x-ref="passwordModal"
            class="admin-profile-dialog"
            aria-labelledby="admin-profile-password-title"
            x-on:click.self="$refs.passwordModal.close()"
            x-init="$nextTick(() => { if (@js($passwordErrors !== [])) $refs.passwordModal.showModal() })"
        >
            <header class="admin-profile-dialog-header">
                <div>
                    <h2 id="admin-profile-password-title">Ubah Password</h2>
                    <p>Masukkan password lama sebelum membuat password baru.</p>
                </div>
                <button
                    class="admin-profile-dialog-close"
                    type="button"
                    x-on:click="$refs.passwordModal.close()"
                    aria-label="Tutup"
                >
                    <x-filament::icon icon="heroicon-o-x-mark" class="h-5 w-5" />
                </button>
            </header>

            <form method="POST" action="{{ route('admin.profile.password.update') }}" class="admin-profile-password-form">
                @csrf

                <label class="admin-profile-field">
                    <span>Password Lama</span>
                    <x-filament::input.wrapper>
                        <x-filament::input
                            name="current_password"
                            type="password"
                            autocomplete="current-password"
                            required
                        />
                    </x-filament::input.wrapper>
                    @if (! empty($passwordErrors['current_password']))
                        <span class="admin-profile-error">{{ $passwordErrors['current_password'][0] }}</span>
                    @endif
                </label>

                <label class="admin-profile-field">
                    <span>Password Baru</span>
                    <x-filament::input.wrapper>
                        <x-filament::input
                            name="password"
                            type="password"
                            autocomplete="new-password"
                            minlength="12"
                            required
                        />
                    </x-filament::input.wrapper>
                    <small>Minimal 12 karakter.</small>
                    @if (! empty($passwordErrors['password']))
                        <span class="admin-profile-error">{{ $passwordErrors['password'][0] }}</span>
                    @endif
                </label>

                <div class="admin-profile-dialog-actions">
                    <button
                        class="admin-profile-cancel-button"
                        type="button"
                        x-on:click="$refs.passwordModal.close()"
                    >
                        Batal
                    </button>
                    <x-filament::button type="submit">Simpan Password</x-filament::button>
                </div>
            </form>
        </dialog>
    </div>
</x-filament-panels::page>
