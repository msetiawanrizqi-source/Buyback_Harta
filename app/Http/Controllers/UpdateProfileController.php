<?php

namespace App\Http\Controllers;

use App\Filament\Pages\Dashboard;
use App\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class UpdateProfileController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        try {
            $validated = $request->validate([
                'full_name' => ['required', 'string', 'max:150'],
                'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            ], [], [
                'full_name' => 'nama lengkap',
                'avatar' => 'foto profil',
            ]);
        } catch (ValidationException $exception) {
            return back()
                ->withErrors($exception->errors())
                ->withInput($request->except('avatar'))
                ->with('profile_errors', $exception->errors());
        }

        $user->full_name = trim($validated['full_name']);
        $previousAvatarPath = $user->profileAvatarPath();

        if ($request->boolean('remove_avatar')) {
            $user->avatar_path = null;
            $user->save();

            $this->deleteProfileAvatarFiles($user, [], $previousAvatarPath);
        } elseif ($request->hasFile('avatar')) {
            $avatar = $request->file('avatar');
            $extension = $avatar->guessExtension();

            if (! in_array($extension, User::PROFILE_AVATAR_EXTENSIONS, true)) {
                abort(422, 'Format foto profil tidak didukung.');
            }

            $disk = Storage::disk('public');
            $avatarPath = $avatar->storePubliclyAs(
                "avatars/{$user->getKey()}",
                Str::uuid().".{$extension}",
                'public',
            );

            if ($avatarPath === false) {
                throw new RuntimeException('Foto profil gagal disimpan.');
            }

            $legacyAvatarPath = "avatars/{$user->getKey()}.{$extension}";

            if (! $disk->copy($avatarPath, $legacyAvatarPath)) {
                if (! $disk->delete($avatarPath)) {
                    throw new RuntimeException('Foto profil gagal disalin dan file sementara gagal dibersihkan.');
                }

                throw new RuntimeException('Foto profil gagal disalin ke lokasi publik.');
            }

            $user->avatar_path = $avatarPath;
            $user->save();

            $this->deleteProfileAvatarFiles($user, [$avatarPath, $legacyAvatarPath], $previousAvatarPath);
        } else {
            $user->save();
        }

        Notification::make()
            ->success()
            ->title($request->boolean('remove_avatar')
                ? 'Foto profil berhasil dihapus.'
                : 'Profil berhasil diperbarui.')
            ->send();

        return redirect()->to(Dashboard::getUrl());
    }

    /**
     * @param  list<string>  $exceptPaths
     */
    private function deleteProfileAvatarFiles(
        User $user,
        array $exceptPaths = [],
        ?string $previousAvatarPath = null,
    ): void {
        $disk = Storage::disk('public');
        $paths = collect(User::PROFILE_AVATAR_EXTENSIONS)
            ->map(fn (string $extension): string => "avatars/{$user->getKey()}.{$extension}")
            ->when($previousAvatarPath !== null, fn ($paths) => $paths->push($previousAvatarPath))
            ->unique()
            ->reject(fn (string $path): bool => in_array($path, $exceptPaths, true))
            ->filter(fn (string $path): bool => $disk->exists($path))
            ->values()
            ->all();

        if ($paths !== [] && ! $disk->delete($paths)) {
            throw new RuntimeException('Foto profil lama gagal dihapus.');
        }
    }
}
