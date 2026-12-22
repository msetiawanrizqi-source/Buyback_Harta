<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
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

        if ($request->hasFile('avatar')) {
            $avatar = $request->file('avatar');
            $extension = $avatar->guessExtension();

            if (! in_array($extension, User::PROFILE_AVATAR_EXTENSIONS, true)) {
                abort(422, 'Format foto profil tidak didukung.');
            }

            $avatarPath = $avatar->storePubliclyAs(
                'avatars',
                "{$user->getKey()}.{$extension}",
                'public',
            );

            if ($avatarPath === false) {
                throw new RuntimeException('Foto profil gagal disimpan.');
            }
        }

        $user->save();

        if (isset($extension)) {
            Storage::disk('public')->delete(
                collect(User::PROFILE_AVATAR_EXTENSIONS)
                    ->reject(fn (string $oldExtension): bool => $oldExtension === $extension)
                    ->map(fn (string $oldExtension): string => "avatars/{$user->getKey()}.{$oldExtension}")
                    ->all(),
            );
        }

        return back()->with('profile_status', 'Profil berhasil diperbarui.');
    }
}
