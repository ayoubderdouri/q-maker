<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Http\Requests\Admin\UpdateUserStatusRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->string('search'));
        $role = (string) $request->string('role');
        $status = (string) $request->string('status');

        $query = User::query()
            ->with('roles')
            ->latest()
            ->when($search !== '', function (Builder $query) use ($search) {
                $query->where(function (Builder $query) use ($search) {
                    $query->whereLike('name', "%{$search}%")
                        ->orWhereLike('email', "%{$search}%");
                });
            })
            ->when(in_array($role, User::ROLES, true), fn (Builder $query) => $query->role($role))
            ->when(in_array($status, ['active', 'inactive'], true), function (Builder $query) use ($status) {
                $query->where('is_active', $status === 'active');
            });

        $adminCount = User::role(User::ROLE_ADMIN)->count();
        $activeAdminCount = User::role(User::ROLE_ADMIN)->where('is_active', true)->count();

        $users = $query->paginate(10)
            ->withQueryString()
            ->through(fn (User $user): array => $this->serializeUser(
                $user,
                $request->user(),
                $adminCount,
                $activeAdminCount,
            ));

        return Inertia::render('admin/users/index', [
            'users' => $users,
            'filters' => [
                'search' => $search,
                'role' => $role,
                'status' => $status,
            ],
            'roles' => User::ROLES,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/users/form', [
            'roles' => User::ROLES,
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $user = DB::transaction(function () use ($validated): User {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'email_verified_at' => now(),
                'password' => $validated['password'],
                'is_active' => $validated['is_active'],
            ]);

            $user->syncRoles($validated['role']);

            return $user;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('User created.')]);

        return to_route('admin.users.show', $user);
    }

    public function show(User $user, Request $request): Response
    {
        $user->load('roles');

        return Inertia::render('admin/users/show', [
            'user' => $this->serializeUser(
                $user,
                $request->user(),
                User::role(User::ROLE_ADMIN)->count(),
                User::role(User::ROLE_ADMIN)->where('is_active', true)->count(),
            ),
        ]);
    }

    public function edit(User $user, Request $request): Response
    {
        $user->load('roles');

        return Inertia::render('admin/users/form', [
            'user' => $this->serializeUser(
                $user,
                $request->user(),
                User::role(User::ROLE_ADMIN)->count(),
                User::role(User::ROLE_ADMIN)->where('is_active', true)->count(),
            ),
            'roles' => User::ROLES,
        ]);
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $validated = $request->validated();
        $this->ensureAccessChangeIsAllowed(
            $user,
            $request->user(),
            $validated['role'],
            (bool) $validated['is_active'],
        );

        DB::transaction(function () use ($user, $validated): void {
            $emailChanged = $user->email !== $validated['email'];

            $attributes = [
                'name' => $validated['name'],
                'email' => $validated['email'],
                'is_active' => $validated['is_active'],
            ];

            if (! empty($validated['password'])) {
                $attributes['password'] = $validated['password'];
            }

            if ($emailChanged) {
                $attributes['email_verified_at'] = null;
            }

            $user->update($attributes);
            $user->syncRoles($validated['role']);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('User updated.')]);

        return to_route('admin.users.show', $user);
    }

    public function updateStatus(
        UpdateUserStatusRequest $request,
        User $user,
    ): RedirectResponse {
        $isActive = $request->boolean('is_active');
        $role = $user->getRoleNames()->first() ?? User::ROLE_CREATOR;

        $this->ensureAccessChangeIsAllowed($user, $request->user(), $role, $isActive);

        $user->update(['is_active' => $isActive]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $isActive ? __('User activated.') : __('User deactivated.'),
        ]);

        return back();
    }

    public function destroy(User $user, Request $request): RedirectResponse
    {
        if ($user->is($request->user())) {
            throw ValidationException::withMessages([
                'user' => __('You cannot delete your own account.'),
            ]);
        }

        if ($user->hasRole(User::ROLE_ADMIN)) {
            $adminCount = User::role(User::ROLE_ADMIN)->count();
            $activeAdminCount = User::role(User::ROLE_ADMIN)->where('is_active', true)->count();

            if ($adminCount <= 1 || ($user->is_active && $activeAdminCount <= 1)) {
                throw ValidationException::withMessages([
                    'user' => __('The last administrator account cannot be deleted.'),
                ]);
            }
        }

        $user->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('User deleted.')]);

        return to_route('admin.users.index');
    }

    private function ensureAccessChangeIsAllowed(
        User $user,
        User $actor,
        string $newRole,
        bool $newIsActive,
    ): void {
        $currentlyAdmin = $user->hasRole(User::ROLE_ADMIN);
        $removesAdminRole = $currentlyAdmin && $newRole !== User::ROLE_ADMIN;
        $deactivatesAdmin = $currentlyAdmin && ! $newIsActive;

        if ($user->is($actor) && ($removesAdminRole || $deactivatesAdmin)) {
            throw ValidationException::withMessages([
                'role' => __('You cannot remove your own administrator access or deactivate your account.'),
            ]);
        }

        if ($removesAdminRole && User::role(User::ROLE_ADMIN)->count() <= 1) {
            throw ValidationException::withMessages([
                'role' => __('The last administrator must keep the Admin role.'),
            ]);
        }

        if (
            $deactivatesAdmin
            && $user->is_active
            && User::role(User::ROLE_ADMIN)->where('is_active', true)->count() <= 1
        ) {
            throw ValidationException::withMessages([
                'is_active' => __('At least one active administrator must remain.'),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeUser(
        User $user,
        User $actor,
        int $adminCount,
        int $activeAdminCount,
    ): array {
        $role = $user->getRoleNames()->first();
        $isCurrentUser = $user->is($actor);
        $isLastAdmin = $role === User::ROLE_ADMIN && $adminCount <= 1;
        $isLastActiveAdmin = $role === User::ROLE_ADMIN
            && $user->is_active
            && $activeAdminCount <= 1;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'email_verified_at' => $user->email_verified_at?->toISOString(),
            'is_active' => $user->is_active,
            'role' => $role,
            'created_at' => $user->created_at?->toISOString(),
            'updated_at' => $user->updated_at?->toISOString(),
            'is_current_user' => $isCurrentUser,
            'can_change_role' => ! $isCurrentUser && ! $isLastAdmin,
            'can_change_status' => ! $isCurrentUser && ! $isLastActiveAdmin,
            'can_delete' => ! $isCurrentUser && ! $isLastAdmin && ! $isLastActiveAdmin,
        ];
    }
}
