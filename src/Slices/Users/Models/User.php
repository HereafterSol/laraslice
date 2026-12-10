<?php

namespace LaraSlice\Slices\Users\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Crypt;
use LaraSlice\Core\Security\Traits\HasSlicePermissions;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasSlicePermissions, Notifiable;

    protected $table = 'users';

    protected $fillable = [
        'name',
        'email',
        'password',
        'status',
        'avatar_url',
        'gender',
        'phone',
        'customised_permissions',
        'mfa_channel',
        'mfa_confirmed_at',
        'last_login_at',
        'last_login_ip',
        'failed_attempts',
        'locked_until',
        // Lifecycle (B12, slices/users spec §2/§3): written by UserLifecycleService
        'revision',
        'status_actor',
        'status_changed_at',
        'invited_at',
        'activated_at',
        'anonymised_at',
        'purged_at',
        'erasure_entry_id',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'mfa_secret',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'revision' => 'integer',
            'status_changed_at' => 'datetime',
            'invited_at' => 'datetime',
            'activated_at' => 'datetime',
            'anonymised_at' => 'datetime',
            'purged_at' => 'datetime',
            'erasure_entry_id' => 'integer',
            'mfa_confirmed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'locked_until' => 'datetime',
            'customised_permissions' => 'boolean',
            'password' => 'hashed',
        ];
    }

    /**
     * Extended Profile & Employment details (1-to-1 Aggregate)
     *
     * @return HasOne<UserDetail, $this>
     */
    public function detail(): HasOne
    {
        return $this->hasOne(UserDetail::class, 'user_id');
    }

    /** @return HasMany<UserDevice, $this> */
    public function devices(): HasMany
    {
        return $this->hasMany(UserDevice::class, 'user_id');
    }

    /** @return HasMany<UserRecoveryCode, $this> */
    public function recoveryCodes(): HasMany
    {
        return $this->hasMany(UserRecoveryCode::class, 'user_id');
    }

    /** @return HasMany<UserPasskey, $this> */
    public function passkeys(): HasMany
    {
        return $this->hasMany(UserPasskey::class, 'user_id');
    }

    /** @return HasMany<UserSecurityLog, $this> */
    public function securityLogs(): HasMany
    {
        return $this->hasMany(UserSecurityLog::class, 'user_id');
    }

    public function isLocked(): bool
    {
        return $this->locked_until && $this->locked_until->isFuture();
    }

    public function hasMfa(): bool
    {
        return $this->hasTotp()
            || $this->hasPasskey()
            || (! empty($this->mfa_channel) && $this->mfa_channel !== 'none' && ! empty($this->mfa_confirmed_at))
            || ! empty($this->two_factor_confirmed_at);
    }

    public function hasTotp(): bool
    {
        return in_array($this->mfa_channel, ['totp', 'both'])
            && ! empty($this->mfa_secret)
            && ! empty($this->mfa_confirmed_at);
    }

    public function hasPasskey(): bool
    {
        if ($this->relationLoaded('passkeys')) {
            return $this->passkeys->whereNull('revoked_at')->isNotEmpty();
        }

        return $this->passkeys()->whereNull('revoked_at')->exists();
    }

    public function genderLabel(): string
    {
        return match (strtolower((string) $this->gender)) {
            'male' => 'Male',
            'female' => 'Female',
            'other' => 'Other',
            default => 'Not Specified',
        };
    }

    // Transparent Accessors for UserDetail fields
    public function getCnicAttribute(): ?string
    {
        return $this->detail?->cnic;
    }

    public function getEmployeeIdAttribute(): ?string
    {
        return $this->detail?->employee_id;
    }

    public function getDepartmentAttribute(): ?string
    {
        return $this->detail?->department;
    }

    public function getDesignationAttribute(): ?string
    {
        return $this->detail?->designation;
    }

    public function getDobAttribute()
    {
        return $this->detail?->dob;
    }

    public function getAddressAttribute(): ?string
    {
        return $this->detail?->address;
    }

    public function getTwoFactorSecretAttribute(): ?string
    {
        return $this->mfa_secret;
    }

    public function setTwoFactorSecretAttribute(?string $value): void
    {
        $this->mfa_secret = $value;
    }

    /**
     * The TOTP secret is encrypted at rest. Secrets stored in plain text before
     * v1.4.0 are still readable and are encrypted the next time they are saved.
     */
    protected function mfaSecret(): Attribute
    {
        return Attribute::make(
            get: function (?string $value): ?string {
                if ($value === null || $value === '') {
                    return null;
                }

                try {
                    return Crypt::decryptString($value);
                } catch (DecryptException) {
                    return $value;
                }
            },
            set: fn (?string $value): ?string => ($value === null || $value === '') ? null : Crypt::encryptString($value),
        );
    }

    public function getTwoFactorConfirmedAtAttribute(): mixed
    {
        return $this->mfa_confirmed_at;
    }

    public function setTwoFactorConfirmedAtAttribute(mixed $value): void
    {
        $this->attributes['mfa_confirmed_at'] = $value;
    }

    public function getTwoFactorRecoveryCodesAttribute(): mixed
    {
        if ($this->relationLoaded('recoveryCodes')) {
            return $this->recoveryCodes->whereNull('used_at')->pluck('code_hash')->values()->all();
        }

        return $this->recoveryCodes()->whereNull('used_at')->pluck('code_hash')->toArray();
    }

    public function setTwoFactorRecoveryCodesAttribute(mixed $value): void
    {
        // Recovery codes are persisted in user_recovery_codes table; prevent writing to non-existent column
    }
}
