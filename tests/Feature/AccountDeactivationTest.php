<?php

declare(strict_types=1);

use App\Models\InternalNotice;
use App\Models\ReceptionCase;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;

test('a deactivated user cannot sign in with their password or reset it', function (): void {
    $admin = User::factory()->admin()->create();
    $member = User::factory()->create();
    $token = Password::broker()->createToken($member);

    $this->actingAs($admin)->patch(route('admin.users.deactivate', $member))->assertRedirect();
    Auth::forgetGuards();

    $this->postJson(route('login.store'), [
        'login_id' => $member->login_id,
        'password' => 'password',
    ])->assertUnprocessable()->assertJsonValidationErrors('login_id');

    $this->postJson(route('password.email'), [
        'email' => $member->email,
    ])->assertUnprocessable()->assertJsonValidationErrors('email');
    expect(Password::broker()->tokenExists($member, $token))->toBeFalse();
    $this->assertGuest();
});

test('old sessions are revoked even after reactivation and a fresh login works', function (): void {
    $admin = User::factory()->admin()->create();
    $member = User::factory()->create();
    $sessionKey = Auth::guard('web')->getName();

    $this->actingAs($admin)->patch(route('admin.users.deactivate', $member))->assertRedirect();
    Auth::forgetGuards();

    $this->withSession([$sessionKey => $member->id])
        ->get(route('dashboard'))
        ->assertRedirect(route('login'))
        ->assertSessionMissing($sessionKey);

    $this->actingAs($admin)->patch(route('admin.users.reactivate', $member))->assertRedirect();
    Auth::forgetGuards();

    $this->withSession([$sessionKey => $member->id])
        ->get(route('dashboard'))
        ->assertRedirect(route('login'))
        ->assertSessionMissing($sessionKey);

    Auth::forgetGuards();
    $this->post(route('login.store'), [
        'login_id' => $member->login_id,
        'password' => 'password',
    ])->assertRedirect(route('dashboard', absolute: false));

    Auth::forgetGuards();
    $this->get(route('profile.edit'))->assertOk();
    $this->assertAuthenticatedAs($member);
});

test('reactivation does not restore an old remember me cookie', function (): void {
    $admin = User::factory()->admin()->create();
    $member = User::factory()->create();
    $cookieName = Auth::guard('web')->getRecallerName();

    $cookie = $this->post(route('login.store'), [
        'login_id' => $member->login_id,
        'password' => 'password',
        'remember' => true,
    ])->getCookie($cookieName);

    $this->flushSession();
    $this->actingAs($admin)->patch(route('admin.users.deactivate', $member))->assertRedirect();
    $this->patch(route('admin.users.reactivate', $member))->assertRedirect();
    Auth::forgetGuards();

    $this->withCookie($cookieName, $cookie->getValue())
        ->get(route('dashboard'))
        ->assertRedirect(route('login'));
    $this->assertGuest();
});

test('deactivation revokes a pending two factor challenge', function (bool $reactivate): void {
    $admin = User::factory()->admin()->create();
    $member = User::factory()->withTwoFactor()->create();

    $this->post(route('login.store'), [
        'login_id' => $member->login_id,
        'password' => 'password',
    ])->assertRedirect(route('two-factor.login'));

    $this->actingAs($admin)->patch(route('admin.users.deactivate', $member))->assertRedirect();

    if ($reactivate) {
        $this->patch(route('admin.users.reactivate', $member))->assertRedirect();
    }

    Auth::forgetGuards();

    $this->postJson(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1'])
        ->assertUnprocessable()
        ->assertSessionMissing('login.id');
    $this->assertGuest();
    expect($member->fresh()->recoveryCodes())->toContain('recovery-code-1');
})->with([
    'while deactivated' => [false],
    'after reactivation' => [true],
]);

test('inactive users cannot be added to new assignments', function (string $resource, array $fields): void {
    $editor = User::factory()->editor()->create();
    $inactive = User::factory()->create(['deactivated_at' => now()]);

    $this->actingAs($editor)
        ->get(route($resource.'.create'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('users', fn ($users): bool => collect($users)->pluck('id')->all() === [$editor->id])
        );

    $this->postJson(route($resource.'.store'), [
        ...$fields,
        'assigned_user_ids' => [$inactive->id],
    ])->assertUnprocessable()->assertJsonValidationErrors('assigned_user_ids.0');
})->with([
    'business schedule' => ['business-schedules', ['scheduled_on' => '2026-12-01', 'location' => 'Office', 'content' => 'Meeting']],
    'construction schedule' => ['construction-schedules', ['scheduled_on' => '2026-12-01', 'location' => 'Site', 'status' => 'scheduled']],
    'internal notice' => ['internal-notices', ['scheduled_on' => '2026-12-01', 'title' => 'Meeting', 'content' => 'Update']],
    'cleaning duty' => ['cleaning-duty-rules', ['weekday' => 1]],
]);

test('an existing inactive assignee can be retained or reassigned', function (): void {
    $editor = User::factory()->editor()->create();
    $inactive = User::factory()->create(['deactivated_at' => now()]);
    $otherInactive = User::factory()->create(['deactivated_at' => now()]);
    $notice = InternalNotice::factory()->create();
    $notice->assignedUsers()->attach($inactive);
    $fields = ['scheduled_on' => '2026-12-01', 'title' => 'Updated', 'content' => 'Update'];

    $this->actingAs($editor)
        ->get(route('internal-notices.edit', $notice))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('users', fn ($users): bool => collect($users)->pluck('id')->sort()->values()->all() === [$editor->id, $inactive->id])
        );

    $this->putJson(route('internal-notices.update', $notice), [
        ...$fields,
        'assigned_user_ids' => [$otherInactive->id],
    ])->assertUnprocessable()->assertJsonValidationErrors('assigned_user_ids.0');

    $this->put(route('internal-notices.update', $notice), [
        ...$fields,
        'assigned_user_ids' => [$inactive->id],
    ])->assertSessionHasNoErrors()->assertRedirect();
    expect($notice->assignedUsers()->pluck('users.id')->all())->toBe([$inactive->id]);

    $this->put(route('internal-notices.update', $notice), [
        ...$fields,
        'assigned_user_ids' => [$editor->id],
    ])->assertSessionHasNoErrors()->assertRedirect();
    expect($notice->assignedUsers()->pluck('users.id')->all())->toBe([$editor->id]);
});

test('inactive employees cannot be assigned a reception case', function (): void {
    $editor = User::factory()->editor()->create();
    $inactive = User::factory()->create(['deactivated_at' => now()]);
    $case = ReceptionCase::factory()->received()->create();

    $this->actingAs($editor)
        ->patchJson(route('reception.cases.assign', $case), ['assigned_user_id' => $inactive->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('assigned_user_id');
});

test('a schedule created from a reception case skips its inactive assignee', function (): void {
    $editor = User::factory()->editor()->create();
    $inactive = User::factory()->create(['deactivated_at' => now()]);
    $case = ReceptionCase::factory()->received()->create(['assigned_user_id' => $inactive->id]);

    $this->actingAs($editor)
        ->get(route('construction-schedules.create', ['reception_case_id' => $case->id]))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('sourceReceptionCase.id', $case->id)
            ->where('initialAssignedUserIds', [])
        );
});

test('a schedule slot only prefills active employees', function (): void {
    $editor = User::factory()->editor()->create();
    $inactive = User::factory()->create(['deactivated_at' => now()]);

    $this->actingAs($editor)
        ->get(route('business-schedules.create', ['assigned_user_ids' => [$inactive->id, $editor->id]]))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('initialAssignedUserIds', [$editor->id])
        );
});
