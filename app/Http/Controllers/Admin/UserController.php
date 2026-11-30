<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Models\User;
use App\UserRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('manage-users');

        $search = $request->string('search')->trim()->toString();
        $role = $request->query('role');
        $selectedRole = is_string($role) && UserRole::tryFrom($role) instanceof UserRole
            ? $role
            : 'all';

        $users = User::query()
            ->select(['id', 'name', 'login_id', 'email', 'email_verified_at', 'two_factor_confirmed_at', 'role', 'is_hidden_from_workers', 'deactivated_at', 'created_at', 'updated_at'])
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('login_id', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            }))
            ->when($selectedRole !== 'all', fn ($query) => $query->where('role', $selectedRole))
            ->orderByRaw('case role when ? then 0 when ? then 1 else 2 end', [
                UserRole::Admin->value,
                UserRole::Editor->value,
            ])
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString()
            ->through(fn (User $user): array => $this->userPayload($user, $request->user()));

        return Inertia::render('admin/users/index', [
            'users' => $users,
            'filters' => [
                'search' => $search,
                'role' => $selectedRole,
            ],
            'stats' => [
                'total' => User::query()->count(),
                'admins' => User::query()->where('role', UserRole::Admin->value)->count(),
                'editors' => User::query()->where('role', UserRole::Editor->value)->count(),
                'viewers' => User::query()->where('role', UserRole::Viewer->value)->count(),
                'secured' => User::query()->whereNotNull('two_factor_confirmed_at')->count(),
            ],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('manage-users');

        return Inertia::render('admin/users/form', [
            'managedUser' => null,
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $user = DB::transaction(function () use ($validated): User {
            $user = User::create([
                'name' => $validated['name'],
                'login_id' => $validated['login_id'],
                'email' => $validated['email'] ?: null,
                'password' => $validated['password'],
            ]);
            $user->forceFill([
                'role' => UserRole::from($validated['role']),
                'is_hidden_from_workers' => $validated['is_hidden_from_workers'],
            ])->save();

            return $user;
        });

        $this->auditSuccess('admin.users.created', 'An admin created a user account.', $user, [
            'role' => $user->role->value,
            'is_hidden_from_workers' => $user->is_hidden_from_workers,
        ]);

        $this->flashToast('ユーザーを追加しました。', resource: [
            'type' => 'admin_user',
            'id' => $user->id,
            'action' => 'created',
            'label' => $user->name,
        ]);

        return redirect()
            ->route('admin.users.index');
    }

    public function edit(Request $request, User $user): Response
    {
        Gate::authorize('manage-users');

        return Inertia::render('admin/users/form', [
            'managedUser' => $this->userPayload($user, $request->user()),
        ]);
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $validated = $request->validated();
        $role = UserRole::from($validated['role']);

        $attributes = [
            'name' => $validated['name'],
            'login_id' => $validated['login_id'],
            'email' => $validated['email'] ?: null,
            'role' => $role,
            'is_hidden_from_workers' => $validated['is_hidden_from_workers'],
        ];

        if (filled($validated['password'] ?? null)) {
            $attributes['password'] = $validated['password'];
        }

        $user = DB::transaction(function () use ($request, $user, $attributes): User {
            $user = $this->lockManagedUser($request, $user);
            $user->forceFill($attributes)->save();

            return $user;
        }, 5);

        $this->auditSuccess('admin.users.updated', 'An admin updated a user account.', $user, [
            'changed' => array_values(array_diff(array_keys($user->getChanges()), ['updated_at'])),
        ]);

        $this->flashToast('ユーザー情報を修正しました。', resource: [
            'type' => 'admin_user',
            'id' => $user->id,
            'action' => 'updated',
            'label' => $user->name,
        ]);

        return redirect()
            ->route('admin.users.index');
    }

    public function deactivate(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('manage-users');
        abort_if($request->user()->is($user), 422, '自分自身のアカウントは無効化できません。');

        DB::transaction(function () use ($request, $user): void {
            $user = $this->lockManagedUser($request, $user);

            if (! $user->isActive()) {
                return;
            }

            $user->forceFill([
                'deactivated_at' => now(),
                'auth_version' => $user->auth_version + 1,
            ]);
            $user->setRememberToken(Str::random(60));
            $user->save();

            if ($user->email !== null) {
                Password::broker()->deleteToken($user);
            }

            $this->auditSuccess('admin.users.deactivated', 'An admin deactivated a user account.', $user);
        }, 5);

        $this->flashToast('アカウントを無効化しました。');

        return back(fallback: route('admin.users.index'));
    }

    public function reactivate(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('manage-users');

        DB::transaction(function () use ($request, $user): void {
            $user = $this->lockManagedUser($request, $user);

            if ($user->isActive()) {
                return;
            }

            $user->forceFill(['deactivated_at' => null])->save();

            $this->auditSuccess('admin.users.reactivated', 'An admin reactivated a user account.', $user);
        }, 5);

        $this->flashToast('アカウントを再有効化しました。');

        return back(fallback: route('admin.users.index'));
    }

    private function lockManagedUser(Request $request, User $user): User
    {
        $actor = $request->user();
        $users = User::query()
            ->whereKey([$actor->id, $user->id])
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        abort_unless($users->get($actor->id)?->canManageUsers(), 403);

        $target = $users->get($user->id);
        abort_if($target === null, 404);

        return $target;
    }

    /**
     * @return array<string, mixed>
     */
    private function userPayload(User $user, ?User $currentUser): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'login_id' => $user->login_id,
            'email' => $user->email,
            'email_verified_at' => $user->email_verified_at?->toISOString(),
            'two_factor_confirmed_at' => $user->two_factor_confirmed_at?->toISOString(),
            'role' => $user->role->value,
            'role_label' => $user->role->label(),
            'is_hidden_from_workers' => $user->is_hidden_from_workers,
            'deactivated_at' => $user->deactivated_at?->toISOString(),
            'created_at' => $user->created_at?->toISOString(),
            'updated_at' => $user->updated_at?->toISOString(),
            'is_current_user' => $currentUser?->is($user) === true,
        ];
    }
}
