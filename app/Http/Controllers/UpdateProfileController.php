<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class UpdateProfileController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        try {
            $validated = $request->validate([
                'full_name' => ['required', 'string', 'max:150'],
                'current_password' => ['nullable', 'required_with:password', 'current_password'],
                'password' => ['nullable', 'required_with:current_password', 'string', 'min:12'],
            ], [
                'current_password.required_with' => 'Password lama wajib diisi untuk mengganti password.',
                'current_password.current_password' => 'Password lama tidak sesuai.',
                'password.required_with' => 'Password baru wajib diisi jika password lama diisi.',
                'password.min' => 'Password baru minimal 12 karakter.',
            ], [
                'full_name' => 'username',
                'current_password' => 'password lama',
                'password' => 'password baru',
            ]);
        } catch (ValidationException $exception) {
            return back()
                ->withErrors($exception->errors())
                ->withInput($request->except(['current_password', 'password']))
                ->with('profile_errors', $exception->errors());
        }

        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        $user->full_name = trim($validated['full_name']);

        if (filled($validated['password'] ?? null)) {
            $user->password_hash = $validated['password'];
        }

        $user->save();

        return back();
    }
}
