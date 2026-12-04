<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\Courier;
use App\Models\User;
use App\Services\AdminActivityLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    private const ROLES = ['admin', 'restaurant_owner', 'courier', 'customer'];

    private const ADMIN_ROLES = ['platform_admin', 'operations_admin', 'finance_admin', 'support_admin'];

    public function index(Request $request): View
    {
        $search = $request->string('q')->trim()->toString();
        $role = $request->string('role')->toString();
        $status = $request->string('status')->toString();

        $accounts = User::query()
            ->with(['restaurants:id,user_id,name,city', 'courierProfile:id,user_id,vehicle'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($accountQuery) use ($search): void {
                    $accountQuery->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%')
                        ->orWhere('phone', 'like', '%'.$search.'%')
                        ->orWhereHas('restaurants', fn ($restaurantQuery) => $restaurantQuery
                            ->where('name', 'like', '%'.$search.'%'));
                });
            })
            ->when(in_array($role, self::ROLES, true), fn ($query) => $query->where('role', $role))
            ->when(in_array($status, ['active', 'inactive'], true), fn ($query) => $query
                ->where('is_active', $status === 'active'))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.accounts.index', [
            'accounts' => $accounts,
            'currentRole' => $role,
            'currentStatus' => $status,
            'roles' => self::ROLES,
            'adminRoles' => self::ADMIN_ROLES,
        ]);
    }

    public function create(): View
    {
        return view('admin.accounts.form', [
            'user' => new User(['role' => 'customer', 'is_active' => true]),
            'restaurant' => null,
            'courier' => null,
            'roles' => self::ROLES,
            'adminRoles' => self::ADMIN_ROLES,
        ]);
    }

    public function store(Request $request, AdminActivityLogger $activityLogger): RedirectResponse
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $data = $request->validate($this->rules());

        $user = DB::transaction(function () use ($data, $request, $activityLogger): User {
            $user = User::query()->create([
                'name' => trim($data['name']),
                'email' => $data['email'],
                'phone' => trim($data['phone']),
                'role' => $data['role'],
                'admin_role' => $data['role'] === 'admin' ? $data['admin_role'] : null,
                'is_active' => (bool) $data['is_active'],
                'password' => $data['password'],
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();

            $this->syncRoleProfile($user, $data);
            $activityLogger->record(
                $request->user(),
                'account.created',
                'Membuat akun '.$user->name.' dengan peran '.$user->role.'.',
                User::class,
                $user->id,
                ['role' => $user->role, 'is_active' => $user->is_active],
            );

            return $user;
        });

        return redirect()->route('admin.accounts.edit', $user)->with('success', 'Akun berhasil dibuat.');
    }

    public function edit(User $user): View
    {
        $user->load(['restaurants', 'courierProfile']);

        return view('admin.accounts.form', [
            'user' => $user,
            'restaurant' => $user->restaurants->first(),
            'courier' => $user->courierProfile,
            'roles' => self::ROLES,
            'adminRoles' => self::ADMIN_ROLES,
            'apiTokenCount' => $user->apiTokens()->count(),
            'sessionCount' => config('session.driver') === 'database' && Schema::hasTable('sessions')
                ? DB::table('sessions')->where('user_id', $user->id)->count()
                : null,
        ]);
    }

    public function update(Request $request, User $user, AdminActivityLogger $activityLogger): RedirectResponse
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $data = $request->validate($this->rules($user));
        $isActive = (bool) $data['is_active'];
        $adminRole = $data['role'] === 'admin' ? $data['admin_role'] : null;
        $this->ensureAdministratorRemains($user, $data['role'], $adminRole, $isActive, $request->user());

        $before = [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->role,
            'admin_role' => $user->admin_role,
            'is_active' => $user->is_active,
        ];
        $beforeProfile = $user->restaurants()->first()?->only(['name', 'description', 'address', 'city', 'phone', 'is_open'])
            ?? $user->courierProfile?->only(['name', 'phone', 'vehicle', 'plate_number', 'is_available']);
        $passwordChanged = filled($data['password'] ?? null);

        DB::transaction(function () use ($data, $request, $user, $activityLogger, $before, $beforeProfile, $passwordChanged, $isActive, $adminRole): void {
            $user->forceFill([
                'name' => trim($data['name']),
                'email' => $data['email'],
                'phone' => trim($data['phone']),
                'role' => $data['role'],
                'admin_role' => $adminRole,
                'is_active' => $isActive,
                ...($passwordChanged ? ['password' => $data['password'], 'remember_token' => Str::random(60)] : []),
                ...($data['role'] !== 'admin' ? [
                    'admin_two_factor_secret' => null,
                    'admin_two_factor_confirmed_at' => null,
                    'admin_two_factor_last_counter' => null,
                ] : []),
            ])->save();

            $this->syncRoleProfile($user, $data);

            if (! $user->is_active || ($before['role'] === 'restaurant_owner' && $user->role !== 'restaurant_owner')) {
                $user->restaurants()->update(['is_open' => false]);
            }
            if (! $user->is_active || ($before['role'] === 'courier' && $user->role !== 'courier')) {
                $user->courierProfile()->update(['is_available' => false]);
            }

            if ($passwordChanged || $before['role'] !== $user->role || $before['admin_role'] !== $user->admin_role || ! $user->is_active) {
                $user->apiTokens()->delete();
                $this->clearOtherSessions($user, $request->user());
            }

            $after = [
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'role' => $user->role,
                'admin_role' => $user->admin_role,
                'is_active' => $user->is_active,
            ];
            $changedFields = array_keys(array_filter(
                $after,
                fn (mixed $value, string $field): bool => $before[$field] !== $value,
                ARRAY_FILTER_USE_BOTH,
            ));
            if ($passwordChanged) {
                $changedFields[] = 'password';
            }
            if ($before['admin_role'] !== $user->admin_role) {
                $changedFields[] = 'admin_role';
            }
            $afterProfile = $user->restaurants()->first()?->only(['name', 'description', 'address', 'city', 'phone', 'is_open'])
                ?? $user->courierProfile()->first()?->only(['name', 'phone', 'vehicle', 'plate_number', 'is_available']);
            if ($beforeProfile !== $afterProfile) {
                $changedFields[] = 'role_profile';
            }

            $activityLogger->record(
                $request->user(),
                'account.updated',
                'Memperbarui akun '.$user->name.'.',
                User::class,
                $user->id,
                ['changed_fields' => $changedFields],
            );
        });

        return back()->with('success', 'Perubahan akun berhasil disimpan.');
    }

    public function toggleStatus(Request $request, User $user, AdminActivityLogger $activityLogger): RedirectResponse
    {
        $isActive = ! $user->is_active;
        $this->ensureAdministratorRemains($user, $user->role, $user->admin_role, $isActive, $request->user());

        DB::transaction(function () use ($request, $user, $activityLogger, $isActive): void {
            $user->forceFill([
                'is_active' => $isActive,
                'remember_token' => Str::random(60),
            ])->save();
            if (! $isActive && $user->role === 'restaurant_owner') {
                $user->restaurants()->update(['is_open' => false]);
            }
            if (! $isActive && $user->role === 'courier') {
                $user->courierProfile()->update(['is_available' => false]);
            }
            $user->apiTokens()->delete();
            $this->clearOtherSessions($user, $request->user());
            $activityLogger->record(
                $request->user(),
                $isActive ? 'account.activated' : 'account.deactivated',
                ($isActive ? 'Mengaktifkan akun ' : 'Menonaktifkan akun ').$user->name.'.',
                User::class,
                $user->id,
                ['is_active' => $isActive],
            );
        });

        return back()->with('success', $isActive ? 'Akun diaktifkan.' : 'Akun dinonaktifkan.');
    }

    public function destroy(Request $request, User $user, AdminActivityLogger $activityLogger): RedirectResponse
    {
        $actor = $request->user();
        $this->ensureAdministratorRemains($user, 'deleted', $user->admin_role, false, $actor);

        $unfinishedOrders = $user->orders()
            ->whereNotIn('status', ['delivered', 'cancelled'])
            ->exists();

        if ($user->role === 'restaurant_owner') {
            $unfinishedOrders = $unfinishedOrders || $user->restaurants()
                ->whereHas('orders', fn ($query) => $query->whereNotIn('status', ['delivered', 'cancelled']))
                ->exists();
        }

        if ($user->role === 'courier' && $user->courierProfile !== null) {
            $unfinishedOrders = $unfinishedOrders || $user->courierProfile->orders()
                ->whereNotIn('status', ['delivered', 'cancelled'])
                ->exists();
        }

        if ($unfinishedOrders) {
            throw ValidationException::withMessages([
                'account' => ['Akun masih terkait pesanan aktif. Selesaikan atau batalkan pesanan sebelum menghapus akun.'],
            ]);
        }

        DB::transaction(function () use ($user, $actor, $activityLogger): void {
            $accountId = $user->id;
            $role = $user->role;

            $user->apiTokens()->delete();
            $this->clearOtherSessions($user, $actor);

            if ($role === 'restaurant_owner') {
                $user->restaurants()->update(['is_open' => false]);
                $user->restaurants()->get()->each(
                    fn ($restaurant) => $restaurant->payoutAccounts()->delete(),
                );
            }

            if ($role === 'courier' && $user->courierProfile !== null) {
                $courier = $user->courierProfile;
                $courier->payoutAccounts()->delete();
                $courier->forceFill([
                    'name' => 'Kurir dihapus #'.$accountId,
                    'phone' => '',
                    'is_available' => false,
                    'latitude' => null,
                    'longitude' => null,
                    'location_updated_at' => null,
                    'home_address' => null,
                    'home_latitude' => null,
                    'home_longitude' => null,
                ])->save();
            }

            $activityLogger->record(
                $actor,
                'account.deleted',
                'Menghapus akun #'.$accountId.' dengan peran '.$role.'; riwayat operasional dipertahankan.',
                User::class,
                $accountId,
                ['role' => $role, 'history_preserved' => true],
            );

            $user->forceFill([
                'name' => 'Akun dihapus #'.$accountId,
                'email' => 'deleted+'.$accountId.'@deleted.gopam.invalid',
                'phone' => null,
                'password' => Str::random(64),
                'remember_token' => Str::random(60),
                'email_verified_at' => null,
                'address' => null,
                'latitude' => null,
                'longitude' => null,
                'is_active' => false,
                'admin_two_factor_secret' => null,
                'admin_two_factor_confirmed_at' => null,
                'admin_two_factor_last_counter' => null,
            ])->save();
            $user->delete();
        });

        return redirect()->route('admin.accounts.index')->with(
            'success',
            'Akun dihapus. Data login dan rekening pencairan dihapus; riwayat pesanan dan transaksi tetap disimpan.',
        );
    }

    /** @return array<string, array<int, mixed>> */
    private function rules(?User $user = null): array
    {
        $emailRule = Rule::unique('users', 'email');
        if ($user !== null) {
            $emailRule->ignore($user->id);
        }

        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', $emailRule],
            'phone' => ['required', 'string', 'max:30'],
            'role' => ['required', 'string', Rule::in(self::ROLES)],
            'admin_role' => ['nullable', 'required_if:role,admin', 'string', Rule::in(self::ADMIN_ROLES)],
            'is_active' => ['required', 'boolean'],
            'password' => [$user === null ? 'required' : 'nullable', 'string', 'min:8', 'confirmed'],
            'restaurant_name' => ['nullable', 'required_if:role,restaurant_owner', 'string', 'max:120'],
            'restaurant_description' => ['nullable', 'string', 'max:1000'],
            'restaurant_address' => ['nullable', 'required_if:role,restaurant_owner', 'string', 'max:1000'],
            'restaurant_city' => ['nullable', 'required_if:role,restaurant_owner', 'string', 'max:120'],
            'restaurant_phone' => ['nullable', 'string', 'max:30'],
            'restaurant_is_open' => ['nullable', 'boolean'],
            'vehicle' => ['nullable', 'required_if:role,courier', 'string', 'max:60'],
            'plate_number' => ['nullable', 'string', 'max:15'],
            'courier_is_available' => ['nullable', 'boolean'],
        ];
    }

    /** @param array<string, mixed> $data */
    private function syncRoleProfile(User $user, array $data): void
    {
        if ($user->role === 'restaurant_owner') {
            $restaurant = $user->restaurants()->first();
            $attributes = [
                'name' => trim($data['restaurant_name']),
                'description' => filled($data['restaurant_description'] ?? null) ? trim($data['restaurant_description']) : null,
                'address' => trim($data['restaurant_address']),
                'city' => trim($data['restaurant_city']),
                'phone' => filled($data['restaurant_phone'] ?? null) ? trim($data['restaurant_phone']) : $user->phone,
                'is_open' => $user->is_active && (bool) ($data['restaurant_is_open'] ?? false),
            ];

            if ($restaurant === null) {
                $user->restaurants()->create([
                    ...$attributes,
                    'slug' => Str::slug($attributes['name']).'-'.$user->id,
                ]);
            } else {
                $restaurant->update($attributes);
            }
        }

        if ($user->role === 'courier') {
            Courier::query()->updateOrCreate(['user_id' => $user->id], [
                'name' => $user->name,
                'phone' => $user->phone,
                'vehicle' => trim($data['vehicle']),
                'plate_number' => filled($data['plate_number'] ?? null)
                    ? strtoupper(trim($data['plate_number']))
                    : null,
                'is_available' => $user->is_active && (bool) ($data['courier_is_available'] ?? false),
            ]);
        }
    }

    private function ensureAdministratorRemains(User $target, string $role, ?string $adminRole, bool $isActive, User $actor): void
    {
        if ($actor->is($target) && ($role !== 'admin' || ! $isActive || $adminRole !== $target->admin_role)) {
            throw ValidationException::withMessages([
                'role' => ['Akun admin yang sedang digunakan tidak dapat dinonaktifkan atau mengubah tingkat aksesnya.'],
            ]);
        }

        if ($target->role === 'admin' && $target->admin_role === 'platform_admin' && $target->is_active
            && ($role !== 'admin' || $adminRole !== 'platform_admin' || ! $isActive)) {
            $anotherPlatformAdminExists = User::query()
                ->where('role', 'admin')
                ->where('admin_role', 'platform_admin')
                ->where('is_active', true)
                ->where('id', '!=', $target->id)
                ->exists();

            if (! $anotherPlatformAdminExists) {
                throw ValidationException::withMessages([
                    'admin_role' => ['Minimal satu admin utama aktif harus dipertahankan.'],
                ]);
            }
        }
    }

    private function clearOtherSessions(User $target, User $actor): void
    {
        if (config('session.driver') === 'database' && Schema::hasTable('sessions')) {
            $sessions = DB::table('sessions')->where('user_id', $target->id);
            if ($target->is($actor)) {
                $sessions->where('id', '!=', session()->getId());
            }
            $sessions->delete();
        } elseif (! $target->is($actor)) {
            return;
        }
    }

    public function revokeAccess(Request $request, User $user, AdminActivityLogger $activityLogger): RedirectResponse
    {
        $actor = $request->user();
        $tokenCount = $user->apiTokens()->count();
        $sessionCount = 0;
        DB::transaction(function () use ($user, $actor, $request, $activityLogger, $tokenCount, &$sessionCount): void {
            $user->apiTokens()->delete();
            $user->forceFill(['remember_token' => Str::random(60)])->save();
            if (config('session.driver') === 'database' && Schema::hasTable('sessions')) {
                $sessions = DB::table('sessions')->where('user_id', $user->id);
                if ($user->is($actor)) {
                    $sessions->where('id', '!=', $request->session()->getId());
                }
                $sessionCount = $sessions->count();
                $sessions->delete();
            }
            $activityLogger->record(
                $actor,
                'account.access_revoked',
                'Mencabut sesi dan token akun '.$user->name.'.',
                User::class,
                $user->id,
                ['api_tokens_revoked' => $tokenCount, 'sessions_revoked' => $sessionCount],
            );
        });

        $message = 'Token aplikasi dicabut: '.$tokenCount.'. Sesi web lain dicabut: '.$sessionCount.'.';
        if (config('session.driver') !== 'database') {
            $message .= ' Driver sesi saat ini tidak mendukung pencabutan sesi web dari panel.';
        }

        return back()->with('success', $message);
    }

    public function resetTwoFactor(Request $request, User $user, AdminActivityLogger $activityLogger): RedirectResponse
    {
        abort_unless($user->role === 'admin', 404);
        if ($user->is($request->user())) {
            throw ValidationException::withMessages([
                'admin_two_factor' => ['2FA tidak dapat direset dari sesi akun yang sama. Gunakan pengaturan keamanan untuk menonaktifkannya dengan kata sandi dan kode aktif.'],
            ]);
        }

        $user->forceFill([
            'admin_two_factor_secret' => null,
            'admin_two_factor_confirmed_at' => null,
            'admin_two_factor_last_counter' => null,
            'remember_token' => Str::random(60),
        ])->save();
        $user->apiTokens()->delete();
        $this->clearOtherSessions($user, $request->user());
        $activityLogger->record(
            $request->user(),
            'admin.two_factor.reset',
            'Admin utama mereset autentikasi dua langkah akun '.$user->name.'.',
            User::class,
            $user->id,
        );

        return back()->with('success', 'Autentikasi dua langkah direset; admin tersebut harus mengaktifkannya kembali.');
    }
}
