<?php

namespace App\Services\Auth;

use App\Enums\UserRole;
use App\Models\Tenant;
use App\Models\User;
use App\Repositories\AuthRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthService
{
    public function __construct(
        protected AuthRepository $authRepository
    ) {}

    /**
     * Register a new user and tenant
     */
    public function register(array $data): array
    {
        return DB::transaction(function () use ($data) {
            $baseSlug = Str::slug($data['tenant_name']) ?: 'tenant';
            $slug = $baseSlug;
            $suffix = 1;
            while (Tenant::where('slug', $slug)->exists()) {
                $slug = "{$baseSlug}-{$suffix}";
                $suffix++;
            }

            $tenant = $this->authRepository->createTenant([
                'name' => $data['tenant_name'],
                'slug' => $slug,
            ]);

            $user = $this->authRepository->createUser([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'password' => Hash::make($data['password']),
                'tenant_id' => $tenant->id,
                'role' => UserRole::ADMIN,
            ]);

            // Assign Spatie role (lowercase 'admin' as per seeder)
            $user->assignRole('admin');

            $token = $user->createToken($data['device_name'], ['*'])->plainTextToken;

            return [
                'user' => $user,
                'token' => $token,
            ];
        });
    }

    /**
     * Login user and generate token
     *
     * @throws ValidationException
     */
    public function login(array $data): array
    {
        $user = $this->authRepository->findUserByEmail($data['email']);

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'email' => ['Your account is inactive.'],
            ]);
        }

        $abilities = $this->getUserAbilities($user);

        $token = $user->createToken($data['device_name'], $abilities)->plainTextToken;

        return [
            'user' => $user,
            'token' => $token,
        ];
    }

    /**
     * Get user abilities based on role
     */
    protected function getUserAbilities(User $user): array
    {
        return match ($user->role) {
            UserRole::ADMIN => ['*'],
            UserRole::MANAGER => ['pos:manage', 'pos:report'],
            UserRole::CASHIER => ['pos:cashier'],
            default => [],
        };
    }

    /**
     * Send password reset link to user email
     */
    public function sendResetLink(array $credentials): string
    {
        return Password::sendResetLink($credentials);
    }

    /**
     * Logout user by revoking current token
     */
    public function logout(User $user): void
    {
        $this->authRepository->revokeCurrentToken($user);
    }
}
