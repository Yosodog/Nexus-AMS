<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'nation_id',
        'verification_code',
        'verified_at',
        'discord_verification_token',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'verification_code',
        'discord_verification_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'name_canonical',
    ];

    protected $casts = [
        'last_active_at' => 'datetime',
        'disabled' => 'boolean',
    ];

    protected $with = ['roles'];

    /**
     * A disabled account must not keep working API tokens.
     */
    protected static function booted(): void
    {
        static::updated(function (User $user): void {
            if ($user->wasChanged('disabled') && $user->disabled) {
                $user->tokens()->delete();
            }
        });
    }

    /**
     * @return mixed
     */
    public static function getByNationId(int $nation_id)
    {
        return self::where('nation_id', $nation_id)
            ->firstOrFail();
    }

    /**
     * @return HasOne
     */
    public function nation()
    {
        return $this->hasOne(Nation::class, 'id', 'nation_id');
    }

    public function accounts()
    {
        return $this->hasMany(Account::class, 'nation_id', 'nation_id');
    }

    public function lotteryTickets(): HasMany
    {
        return $this->hasMany(LotteryTicket::class);
    }

    public function isVerified(): bool
    {
        return ! is_null($this->verified_at);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'verified_at' => 'datetime',
        ];
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }

    public function discordAccounts(): HasMany
    {
        return $this->hasMany(DiscordAccount::class);
    }

    public function trustedDevices(): HasMany
    {
        return $this->hasMany(TrustedDevice::class);
    }

    public function discordNotificationPreferences(): HasMany
    {
        return $this->hasMany(DiscordNotificationPreference::class);
    }

    public function activeDiscordAccount(): ?DiscordAccount
    {
        return $this->discordAccounts()
            ->whereNull('unlinked_at')
            ->latest('linked_at')
            ->first();
    }

    public function hasPermission(string $permission): bool
    {
        $permissions = $this->roles
            ->loadMissing('permissions')
            ->flatMap(fn ($role) => $role->permissions->pluck('permission'))
            ->unique()
            ->values()
            ->all();

        return in_array($permission, $permissions, true);
    }
}
