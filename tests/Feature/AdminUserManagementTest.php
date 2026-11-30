<?php

use App\Models\AuditLog;
use App\Models\ReceptionCase;
use App\Models\User;
use App\UserRole;
use Inertia\Testing\AssertableInertia as Assert;

test('admins can view the user management page', function (): void {
    $admin = User::factory()->admin()->create(['name' => 'Admin User']);
    $member = User::factory()->create(['name' => 'Member User']);

    $this->actingAs($admin)
        ->get(route('admin.users.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('admin/users/index')
            ->where('stats.total', 2)
            ->where('stats.admins', 1)
            ->where('stats.viewers', 1)
            ->has('users.data', 2)
            ->where('users.data', fn ($users): bool => collect($users)->contains(
                fn (array $user): bool => $user['id'] === $member->id
                    && $user['name'] === 'Member User'
                    && $user['role'] === UserRole::Viewer->value
            ))
        );
});

test('non admins cannot view user management', function (): void {
    $user = User::factory()->editor()->create();

    $this->actingAs($user)
        ->get(route('admin.users.index'))
        ->assertForbidden();
});

test('admins can create users', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post(route('admin.users.store'), [
            'name' => 'New Member',
            'login_id' => 'new-member',
            'email' => null,
            'password' => 'password',
            'password_confirmation' => 'password',
            'role' => UserRole::Editor->value,
            'is_hidden_from_workers' => true,
        ])
        ->assertRedirect(route('admin.users.index'))
        ->assertInertiaFlash('toast.type', 'success')
        ->assertInertiaFlash('toast.message', 'ユーザーを追加しました。')
        ->assertInertiaFlash('toast.resource.type', 'admin_user')
        ->assertInertiaFlash('toast.resource.action', 'created')
        ->assertInertiaFlash('toast.resource.label', 'New Member');

    expect(User::query()->where('login_id', 'new-member')->where('role', UserRole::Editor->value)->exists())->toBeTrue()
        ->and(User::query()->where('login_id', 'new-member')->value('email'))->toBeNull()
        ->and(User::query()->where('login_id', 'new-member')->value('is_hidden_from_workers'))->toBeTrue();
});

test('user creation rolls back all writes when a write fails', function (): void {
    $admin = User::factory()->admin()->create();

    User::updated(function (): void {
        throw new RuntimeException('boom');
    });

    $this->actingAs($admin)
        ->post(route('admin.users.store'), [
            'name' => 'New Member',
            'login_id' => 'new-member',
            'email' => null,
            'password' => 'password',
            'password_confirmation' => 'password',
            'role' => UserRole::Editor->value,
            'is_hidden_from_workers' => true,
        ])
        ->assertServerError();

    expect(User::query()->where('login_id', 'new-member')->exists())->toBeFalse();
});

test('admins can update user roles', function (): void {
    $admin = User::factory()->admin()->create();
    $member = User::factory()->create();

    $this->actingAs($admin)
        ->put(route('admin.users.update', $member), [
            'name' => 'Promoted Member',
            'login_id' => $member->login_id,
            'email' => $member->email,
            'password' => null,
            'password_confirmation' => null,
            'role' => UserRole::Admin->value,
            'is_hidden_from_workers' => true,
        ])
        ->assertRedirect(route('admin.users.index'))
        ->assertInertiaFlash('toast.type', 'success')
        ->assertInertiaFlash('toast.message', 'ユーザー情報を修正しました。')
        ->assertInertiaFlash('toast.resource.type', 'admin_user')
        ->assertInertiaFlash('toast.resource.id', $member->id)
        ->assertInertiaFlash('toast.resource.action', 'updated')
        ->assertInertiaFlash('toast.resource.label', 'Promoted Member');

    $member->refresh();

    expect($member->name)->toBe('Promoted Member')
        ->and($member->role)->toBe(UserRole::Admin)
        ->and($member->is_hidden_from_workers)->toBeTrue();
});

test('admins cannot remove their own admin role', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->put(route('admin.users.update', $admin), [
            'name' => $admin->name,
            'login_id' => $admin->login_id,
            'email' => $admin->email,
            'password' => null,
            'password_confirmation' => null,
            'role' => UserRole::Editor->value,
            'is_hidden_from_workers' => false,
        ])
        ->assertSessionHasErrors('role');

    expect($admin->refresh()->role)->toBe(UserRole::Admin);
});

test('admins cannot assign duplicate login ids', function (): void {
    $admin = User::factory()->admin()->create();
    $existingUser = User::factory()->create(['login_id' => 'worker-0009']);

    $this->actingAs($admin)
        ->post(route('admin.users.store'), [
            'name' => 'Another Member',
            'login_id' => 'worker-0009',
            'email' => null,
            'password' => 'password',
            'password_confirmation' => 'password',
            'role' => UserRole::Viewer->value,
            'is_hidden_from_workers' => false,
        ])
        ->assertSessionHasErrors('login_id');
});

test('admins can deactivate and reactivate users while preserving their records', function (): void {
    $admin = User::factory()->admin()->create();
    $member = User::factory()->create();
    $case = ReceptionCase::factory()->create([
        'receptor_user_id' => $member->id,
        'assigned_user_id' => $member->id,
    ]);

    $this->actingAs($admin)
        ->patch(route('admin.users.deactivate', $member))
        ->assertRedirect(route('admin.users.index'))
        ->assertInertiaFlash('toast.type', 'success')
        ->assertInertiaFlash('toast.message', 'アカウントを無効化しました。');

    $member->refresh();
    expect($member->deactivated_at)->not->toBeNull()
        ->and($case->fresh()->receptor_user_id)->toBe($member->id)
        ->and($case->fresh()->assigned_user_id)->toBe($member->id);

    $this->get(route('admin.users.index'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('users.data.1.id', $member->id)
            ->where('users.data.1.deactivated_at', $member->deactivated_at->toISOString())
        );

    $this->patch(route('admin.users.deactivate', $member))->assertRedirect();

    $this->patch(route('admin.users.reactivate', $member))
        ->assertRedirect()
        ->assertInertiaFlash('toast.message', 'アカウントを再有効化しました。');

    expect($member->refresh()->isActive())->toBeTrue()
        ->and($member->auth_version)->toBe(1);

    foreach (['admin.users.deactivated', 'admin.users.reactivated'] as $event) {
        expect(AuditLog::query()->where('event', $event)->where('actor_user_id', $admin->id)->count())->toBe(1);
    }
});

test('admins cannot deactivate themselves', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->patch(route('admin.users.deactivate', $admin))
        ->assertUnprocessable();

    expect($admin->refresh()->isActive())->toBeTrue();
});

test('non admins cannot change account status', function (): void {
    $member = User::factory()->editor()->create();
    $active = User::factory()->create();
    $inactive = User::factory()->create(['deactivated_at' => now()]);

    $this->actingAs($member)
        ->patch(route('admin.users.deactivate', $active))
        ->assertForbidden();

    $this->patch(route('admin.users.reactivate', $inactive))->assertForbidden();

    expect($active->refresh()->isActive())->toBeTrue()
        ->and($inactive->refresh()->isActive())->toBeFalse();
});
