<?php

declare(strict_types=1);

use App\Models\BusinessSchedule;
use App\Models\CleaningDutyRule;
use App\Models\ConstructionSchedule;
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

test('schedule editors only see inactive staff already assigned to the schedule', function (string $resource, string $model): void {
    $editor = User::factory()->editor()->create(['name' => 'Active']);
    $assigned = User::factory()->create(['name' => 'Assigned', 'deactivated_at' => '2026-05-15']);
    $otherInactive = User::factory()->create(['deactivated_at' => '2026-05-15']);
    $schedule = $model::factory()->create(['scheduled_on' => '2026-05-10']);
    $schedule->assignedUsers()->attach($assigned);
    $otherSchedule = $model::factory()->create();
    $otherSchedule->assignedUsers()->attach($otherInactive);

    $this->actingAs($editor)
        ->get(route($resource.'.edit', $schedule))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->has('users', 2)
            ->where('users.0.id', $editor->id)
            ->where('users.1.id', $assigned->id)
            ->where('users.1.is_active', false)
            ->where('schedule.assigned_users.0.id', $assigned->id)
        );
})->with([
    'business schedule' => ['business-schedules', BusinessSchedule::class],
    'construction schedule' => ['construction-schedules', ConstructionSchedule::class],
]);

test('an existing inactive assignee can be retained or reassigned', function (string $resource, string $model, array $fields): void {
    $editor = User::factory()->editor()->create(['name' => 'Active']);
    $inactive = User::factory()->create(['name' => 'Inactive', 'deactivated_at' => now()]);
    $otherInactive = User::factory()->create(['deactivated_at' => now()]);
    $record = $model::factory()->create();
    $record->assignedUsers()->attach($inactive);

    $this->actingAs($editor)
        ->get(route($resource.'.edit', $record))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->has('users', 2)
            ->where('users.0.id', $editor->id)
            ->where('users.1.id', $inactive->id)
            ->where('users.1.is_active', false)
        );

    $this->putJson(route($resource.'.update', $record), [
        ...$fields,
        'assigned_user_ids' => [$otherInactive->id],
    ])->assertUnprocessable()->assertJsonValidationErrors('assigned_user_ids.0');

    $this->put(route($resource.'.update', $record), [
        ...$fields,
        'assigned_user_ids' => [$inactive->id],
    ])->assertSessionHasNoErrors()->assertRedirect();
    expect($record->assignedUsers()->pluck('users.id')->all())->toBe([$inactive->id]);

    $this->put(route($resource.'.update', $record), [
        ...$fields,
        'assigned_user_ids' => [$editor->id],
    ])->assertSessionHasNoErrors()->assertRedirect();
    expect($record->assignedUsers()->pluck('users.id')->all())->toBe([$editor->id]);
})->with([
    'internal notice' => ['internal-notices', InternalNotice::class, ['scheduled_on' => '2026-12-01', 'title' => 'Updated', 'content' => 'Update']],
    'cleaning duty rule' => ['cleaning-duty-rules', CleaningDutyRule::class, ['weekday' => 1]],
]);

test('dated cleaning duties retain assignees only through the day before deactivation', function (string $date, bool $includesInactive): void {
    $editor = User::factory()->editor()->create();
    $inactive = User::factory()->create(['deactivated_at' => '2026-05-09 15:00:00']);
    $rule = CleaningDutyRule::factory()->create(['weekday' => 0]);
    $rule->assignedUsers()->attach([$editor->id, $inactive->id]);
    $expectedAssignees = $includesInactive ? [$editor->id, $inactive->id] : [$editor->id];

    $this->actingAs($editor)
        ->get(route('construction-schedules.index', ['date' => $date, 'type' => 'cleaning_duty']))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->has('teamSchedules', 1)
            ->where('teamSchedules.0.assigned_users', fn ($users): bool => collect($users)->pluck('id')->sort()->values()->all() === $expectedAssignees)
            ->where('userOptions', fn ($users): bool => collect($users)->pluck('id')->sort()->values()->all() === $expectedAssignees)
        );

    $this->get(route('cleaning-duty-rules.show', [$rule, 'scheduled_on' => $date]))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('rule.assigned_users', fn ($users): bool => collect($users)->pluck('id')->sort()->values()->all() === $expectedAssignees)
        );
})->with([
    'before deactivation' => ['2026-05-03', true],
    'deactivation day in Tokyo' => ['2026-05-10', false],
    'after deactivation' => ['2026-05-17', false],
]);

test('reception keeps a deactivated assignee on their case and offers only active staff for reassignment', function (): void {
    $editor = User::factory()->editor()->create();
    $previousAssignee = User::factory()->create(['deactivated_at' => now()]);
    User::factory()->create(['deactivated_at' => now()]);
    $case = ReceptionCase::factory()->received()->for($editor, 'receptor')->create([
        'assigned_user_id' => $previousAssignee->id,
    ]);

    $this->actingAs($editor)
        ->get(route('reception.cases.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->has('assigneeOptions', 1)
            ->where('assigneeOptions.0.id', $editor->id)
            ->where('reviewCases.0.assigned_user.id', $previousAssignee->id)
            ->where('reviewCases.0.assigned_user.is_active', false)
        );

    $this->get(route('reception.cases.show', $case))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->has('assigneeOptions', 1)
            ->where('assigneeOptions.0.id', $editor->id)
            ->where('caseData.assigned_user.id', $previousAssignee->id)
            ->where('caseData.assigned_user.is_active', false)
        );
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
