<?php

namespace App\Models;

use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use SensitiveParameter;

class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, HasName
{
    use HasFactory, Notifiable;
    use InteractsWithAppAuthentication, InteractsWithAppAuthenticationRecovery;

    public function getFilamentName(): string
    {
        return trim(($this->first_name ?? '').' '.($this->surname ?? '')) ?: 'User';
    }

    protected $fillable = [
        'force_number',
        'first_name',
        'surname',
        'email',
        'phone_number',
        'role',
        'password',
        'is_active',
    ];

    protected $hidden = ['password', 'remember_token'];

    public function getNameAttribute(): string
    {
        return trim((string) ($this->first_name ?? '').' '.(string) ($this->surname ?? ''));
    }

    public function setEmailAttribute(#[SensitiveParameter] ?string $email): void
    {
        $this->attributes['email'] = filled($email) ? mb_strtolower(trim($email)) : $email;
    }

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active === true;
    }

    public function isAdmin(): bool
    {
        return $this->role === 'ADMIN';
    }

    public function isPhotographer(): bool
    {
        return $this->role === 'PHOTOGRAPHER';
    }

    /** Single source of truth for "may this user see this case and its evidence?". */
    public function canAccessCase(CaseModel $case): bool
    {
        if ($this->is_active !== true) {
            return false;
        }

        return $this->isAdmin()
            || ($this->isPhotographer() && (int) $case->photographer_id === (int) $this->getKey());
    }

    public function assignedCases(): HasMany
    {
        return $this->hasMany(CaseModel::class, 'photographer_id');
    }
}
