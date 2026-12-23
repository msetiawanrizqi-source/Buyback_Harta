<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission as SpatiePermission;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['department_id', 'role_id', 'full_name', 'email', 'password_hash', 'status'])]
#[Hidden(['password_hash', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasName
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    public const PROFILE_AVATAR_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    protected $primaryKey = 'user_id';

    public function delete(): ?bool
    {
        if (! $this->canBeDeleted()) {
            throw ValidationException::withMessages([
                'record' => 'Pengguna yang sudah membuat transaksi atau melakukan pemeriksaan tidak dapat dihapus.',
            ]);
        }

        return DB::transaction(function (): ?bool {
            return parent::delete();
        });
    }

    public function profileAvatarPath(): ?string
    {
        $disk = Storage::disk('public');

        if (filled($this->avatar_path)) {
            $userDirectory = "avatars/{$this->getKey()}/";
            $filename = str_starts_with($this->avatar_path, $userDirectory)
                ? substr($this->avatar_path, strlen($userDirectory))
                : '';
            $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            $isOwnedPath = $filename !== ''
                && ! str_contains($filename, '/')
                && ! str_contains($filename, '\\')
                && in_array($extension, self::PROFILE_AVATAR_EXTENSIONS, true);

            return $isOwnedPath && $disk->exists($this->avatar_path)
                ? $this->avatar_path
                : null;
        }

        foreach (self::PROFILE_AVATAR_EXTENSIONS as $extension) {
            $path = "avatars/{$this->getKey()}.{$extension}";

            if ($disk->exists($path)) {
                return $path;
            }
        }

        return null;
    }

    public function profileAvatarUrl(): ?string
    {
        $path = $this->profileAvatarPath();

        if ($path === null) {
            return null;
        }

        return Storage::disk('public')->url($path).'?v='.($this->updated_at?->getTimestamp() ?? 0);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id', 'department_id');
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id', 'role_id');
    }

    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->status === 'active'
            && $this->department?->status === 'active'
            && $this->roles()->where('status', 'active')->exists();
    }

    public function isAdministrator(): bool
    {
        return $this->roles()
            ->where('name', 'Administrator')
            ->where('status', 'active')
            ->exists();
    }

    public function getPermissionsViaRoles(): Collection
    {
        $activeRoles = $this->loadMissing('roles')
            ->roles
            ->where('status', 'active');

        $activeRoles->loadMissing('permissions');

        return $activeRoles
            ->flatMap(fn (AccessRole $role): Collection => $role->permissions)
            ->sort()
            ->values();
    }

    protected function hasPermissionViaRole(SpatiePermission $permission): bool
    {
        return $this->roles()
            ->where(config('permission.table_names.roles').'.status', 'active')
            ->whereHas('permissions', fn ($query) => $query->whereKey($permission->getKey()))
            ->exists();
    }

    public function getFilamentName(): string
    {
        return $this->full_name;
    }

    public function canManageInspectionChecklists(): bool
    {
        return $this->can('inspection.checklists.manage') || $this->hasRole('Administrator');
    }

    public function canManageInspectionRecommendations(): bool
    {
        return $this->can('inspection.recommendations.manage') || $this->hasRole('Administrator');
    }

    public function buybackTransactions(): HasMany
    {
        return $this->hasMany(BuybackTransaction::class, 'created_by', 'user_id');
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(Inspection::class, 'inspected_by', 'user_id');
    }

    public function canBeDeleted(): bool
    {
        return ! $this->buybackTransactions()->exists()
            && ! $this->inspections()->exists();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password_hash' => 'hashed',
        ];
    }
}
