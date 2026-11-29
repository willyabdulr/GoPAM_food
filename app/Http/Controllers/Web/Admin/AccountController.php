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
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    private const ROLES = ['admin', 'restaurant_owner', 'courier', 'customer'];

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
        ]);
    }

    public function create(): View
    {
        return view('admin.accounts.form', [
            'user' => new User(['role' => 'customer', 'is_active' => true]),
            'restaurant' => null,
            'courier' => null,
            'roles' => self::ROLES,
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
                'is_active' => (bool) $data['is_active'],
                'password' => $data['password'],
            ]);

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
        ]);
    }

    public function update(Request $request, User $user, AdminActivityLogger $activityLogger): RedirectResponse
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $data = $request->validate($this->rules($user));
        $isActive = (bool) $data['is_active'];
        $this->ensureAdministratorRemains($user, $data['role'], $isActive, $request->user());

        $before = [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->role,
            'is_active' => $user->is_active,
        ];
        $beforeProfile = $user->restaurants()->first()?->only(['name', 'description', 'address', 'city', 'phone', 'is_open'])
            ?? $user->courierProfile?->only(['name', 'phone', 'vehicle', 'plate_number', 'is_available']);
        $passwordChanged = filled($data['password'] ?? null);

        DB::transaction(function () use ($data, $request, $user, $activityLogger, $before, $beforeProfile, $passwordChanged, $isActive): void {
            $user->forceFill([
                'name' => trim($data['name']),
                'email' => $data['email'],
                'phone' => trim($data['phone']),
                'role' => $data['role'],
                'is_active' => $isActive,
                ...($passwordChanged ? ['password' => $data['password'], 'remember_token' => Str::random(60)] : []),
            ])->save();

            $this->syncRoleProfile($user, $data);

            if (! $user->is_active || ($before['role'] === 'restaurant_owner' && $user->role !== 'restaurant_owner')) {
                $user->restaurants()->update(['is_open' => false]);
            }
            if (! $user->is_active || ($before['role'] === 'courier' && $user->role !== 'courier')) {
                $user->courierProfile()->update(['is_available' => false]);
            }

            if ($passwordChanged || $before['role'] !== $user->role || ! $user->is_active) {
                $user->apiTokens()->delete();
                $this->clearOtherSessions($user, $request->user());
            }

            $after = [
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'role' => $user->role,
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
        $this->ensureAdministratorRemains($user, $user->role, $isActive, $request->user());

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

    private function ensureAdministratorRemains(User $target, string $role, bool $isActive, User $actor): void
    {
        if ($actor->is($target) && ($role !== 'admin' || ! $isActive)) {
            throw ValidationException::withMessages([
                'role' => ['Akun admin yang sedang digunakan tidak dapat dinonaktifkan atau diturunkan perannya.'],
            ]);
        }

        if ($target->role === 'admin' && $target->is_active && ($role !== 'admin' || ! $isActive)) {
            $anotherActiveAdminExists = User::query()
                ->where('role', 'admin')
                ->where('is_active', true)
                ->where('id', '!=', $target->id)
                ->exists();

            if (! $anotherActiveAdminExists) {
                throw ValidationException::withMessages([
                    'role' => ['Minimal satu akun admin aktif harus dipertahankan.'],
                ]);
            }
        }
    }

    private function clearOtherSessions(User $target, User $actor): void
    {
        if (! $target->is($actor)) {
            DB::table('sessions')->where('user_id', $target->id)->delete();
        }
    }
}
