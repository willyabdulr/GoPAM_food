<?php

namespace App\Models;

use App\Notifications\EmailVerificationNotification;
use Database\Factories\UserFactory;
use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;
use Illuminate\Contracts\Auth\MustVerifyEmail as MustVerifyEmailContract;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'phone', 'role', 'password', 'address', 'latitude', 'longitude', 'is_active', 'admin_role'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmailContract
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, MustVerifyEmailTrait, Notifiable, SoftDeletes;

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new EmailVerificationNotification);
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
            'is_active' => 'boolean',
            'admin_two_factor_secret' => 'encrypted',
            'admin_two_factor_confirmed_at' => 'datetime',
        ];
    }

    public function hasAdminPermission(string $permission): bool
    {
        if ($this->role !== 'admin' || ! $this->is_active) {
            return false;
        }

        $permissions = match ($this->admin_role ?: 'platform_admin') {
            'platform_admin' => ['*'],
            'operations_admin' => [
                'dashboard.view', 'accounts.view', 'orders.view', 'orders.manage',
                'reports.view', 'activity.view', 'health.view',
            ],
            'finance_admin' => [
                'dashboard.view', 'transactions.view', 'transactions.reconcile',
                'reports.view', 'activity.view', 'health.view',
            ],
            'support_admin' => [
                'dashboard.view', 'accounts.view', 'orders.view', 'activity.view',
            ],
            default => [],
        };

        return in_array('*', $permissions, true) || in_array($permission, $permissions, true);
    }

    public function adminRoleLabel(): string
    {
        return match ($this->admin_role ?: 'platform_admin') {
            'platform_admin' => 'Admin utama',
            'operations_admin' => 'Admin operasional',
            'finance_admin' => 'Admin keuangan',
            'support_admin' => 'Admin dukungan',
            default => 'Admin',
        };
    }

    public function restaurants(): HasMany
    {
        return $this->hasMany(Restaurant::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(FoodOrder::class);
    }

    public function apiTokens(): HasMany
    {
        return $this->hasMany(ApiToken::class);
    }

    public function adminActivityLogs(): HasMany
    {
        return $this->hasMany(AdminActivityLog::class, 'actor_id');
    }

    public function courierProfile(): HasOne
    {
        return $this->hasOne(Courier::class);
    }
}
