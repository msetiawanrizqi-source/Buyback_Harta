<?php

namespace App\Filament\AvatarProviders;

use App\Models\User;
use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

class HartadinataAvatarProvider implements AvatarProvider
{
    public function get(Model|Authenticatable $record): string
    {
        if ($record instanceof User && ($avatarUrl = $record->profileAvatarUrl()) !== null) {
            return $avatarUrl;
        }

        $initials = str(Filament::getNameForDefaultAvatar($record))
            ->trim()
            ->explode(' ')
            ->map(fn (string $segment): string => filled($segment) ? mb_substr($segment, 0, 1) : '')
            ->join(' ');

        return 'https://ui-avatars.com/api/?name='.urlencode($initials).'&color=211F1A&background=D4AF37&bold=true';
    }
}
