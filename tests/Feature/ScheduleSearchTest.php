<?php

use App\Models\BusinessSchedule;
use App\Models\ConstructionSchedule;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests cannot view the schedule search', function (): void {
    $this->get(route('schedule-search.index'))
        ->assertRedirect(route('login'));
});

test('users can search construction and business schedules by location and general contractor', function (): void {
    $user = User::factory()->create();
    $constructionSchedule = ConstructionSchedule::factory()->create([
        'scheduled_on' => '2026-05-13',
        'schedule_number' => 21,
        'location' => '虎ノ門ヒルズ 現場',
        'general_contractor' => '清水建設',
        'content' => '配線工事',
    ]);
    $businessSchedule = BusinessSchedule::factory()->create([
        'scheduled_on' => '2026-05-14',
        'schedule_number' => 34,
        'location' => '虎ノ門ヒルズ 定例会',
        'general_contractor' => '清水建設',
        'content' => '工程会議',
    ]);
    $differentLocation = ConstructionSchedule::factory()->create([
        'scheduled_on' => '2026-05-15',
        'location' => '丸の内ビル 現場',
        'general_contractor' => '清水建設',
    ]);
    $differentContractor = BusinessSchedule::factory()->create([
        'scheduled_on' => '2026-05-16',
        'location' => '虎ノ門ヒルズ 調整会',
        'general_contractor' => '大成建設',
    ]);

    $response = $this->actingAs($user)
        ->get(route('schedule-search.index', [
            'location' => ' 虎ノ門 ',
            'general_contractor' => '清水',
            'direction' => 'asc',
            'selected_type' => 'construction',
            'selected_id' => $constructionSchedule->id,
        ]));

    $response
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('schedule-search/index')
            ->where('filters.location', '虎ノ門')
            ->where('filters.general_contractor', '清水')
            ->where('filters.direction', 'asc')
            ->where('selected.type', 'construction')
            ->where('selected.id', $constructionSchedule->id)
            ->has('results.data', 2)
        );

    $resultKeys = collect($response->inertiaProps('results.data'))
        ->map(fn (array $result): string => "{$result['type']}-{$result['id']}");

    expect($resultKeys->all())
        ->toContain("construction-{$constructionSchedule->id}")
        ->toContain("business-{$businessSchedule->id}");
    expect($resultKeys->all())->not->toContain("construction-{$differentLocation->id}");
    expect($resultKeys->all())->not->toContain("business-{$differentContractor->id}");
});

test('users can filter construction and business schedules by content and combine all search filters', function (): void {
    $user = User::factory()->create();
    $constructionSchedule = ConstructionSchedule::factory()->create([
        'location' => '虎ノ門ヒルズ 現場',
        'general_contractor' => '清水建設',
        'content' => '夜間安全確認',
    ]);
    $businessSchedule = BusinessSchedule::factory()->create([
        'location' => '虎ノ門ヒルズ 定例会',
        'general_contractor' => '清水建設',
        'content' => '安全工程会議',
    ]);
    $differentLocation = ConstructionSchedule::factory()->create([
        'location' => '丸の内ビル 現場',
        'general_contractor' => '清水建設',
        'content' => '安全教育',
    ]);
    $differentContractor = BusinessSchedule::factory()->create([
        'location' => '虎ノ門ヒルズ 調整会',
        'general_contractor' => '大成建設',
        'content' => '安全協議会',
    ]);
    $differentContent = ConstructionSchedule::factory()->create([
        'location' => '虎ノ門ヒルズ 別現場',
        'general_contractor' => '清水建設',
        'content' => '配線工事',
    ]);

    $response = $this->actingAs($user)
        ->get(route('schedule-search.index', [
            'location' => '虎ノ門',
            'general_contractor' => '清水',
            'content' => ' 安全 ',
        ]));

    $response
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('filters.location', '虎ノ門')
            ->where('filters.general_contractor', '清水')
            ->where('filters.content', '安全')
            ->has('results.data', 2)
        );

    $resultKeys = collect($response->inertiaProps('results.data'))
        ->map(fn (array $result): string => "{$result['type']}-{$result['id']}");

    expect($resultKeys->all())
        ->toContain("construction-{$constructionSchedule->id}")
        ->toContain("business-{$businessSchedule->id}");
    expect($resultKeys->all())->not->toContain("construction-{$differentLocation->id}");
    expect($resultKeys->all())->not->toContain("business-{$differentContractor->id}");
    expect($resultKeys->all())->not->toContain("construction-{$differentContent->id}");
});

test('schedule search defaults to recent schedules and can sort oldest first', function (): void {
    $user = User::factory()->create();

    ConstructionSchedule::factory()->create([
        'scheduled_on' => '2026-04-01',
        'location' => '古い現場',
        'general_contractor' => 'A建設',
    ]);
    BusinessSchedule::factory()->create([
        'scheduled_on' => '2026-05-15',
        'location' => '中間現場',
        'general_contractor' => 'B建設',
    ]);
    ConstructionSchedule::factory()->create([
        'scheduled_on' => '2026-06-20',
        'location' => '新しい現場',
        'general_contractor' => 'C建設',
    ]);

    $descendingResponse = $this->actingAs($user)
        ->get(route('schedule-search.index'));

    $descendingResponse
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('filters.direction', 'desc')
        );

    expect(collect($descendingResponse->inertiaProps('results.data'))->pluck('scheduled_on')->all())
        ->toBe([
            '2026-06-20',
            '2026-05-15',
            '2026-04-01',
        ]);

    $ascendingResponse = $this->actingAs($user)
        ->get(route('schedule-search.index', ['direction' => 'asc']));

    expect(collect($ascendingResponse->inertiaProps('results.data'))->pluck('scheduled_on')->all())
        ->toBe([
            '2026-04-01',
            '2026-05-15',
            '2026-06-20',
        ]);
});

test('schedule search retains deactivated assignees while respecting worker visibility', function (): void {
    $user = User::factory()->create();
    $visibleAssignee = User::factory()->create(['name' => '表示担当者', 'deactivated_at' => '2026-05-15']);
    $hiddenAssignee = User::factory()->hiddenFromWorkers()->create(['name' => '非表示担当者']);

    $schedule = ConstructionSchedule::factory()->create([
        'scheduled_on' => '2026-05-13',
        'location' => '虎ノ門ヒルズ 現場',
    ]);
    $schedule->assignedUsers()->attach([$visibleAssignee->id, $hiddenAssignee->id]);

    $response = $this->actingAs($user)
        ->get(route('schedule-search.index'))
        ->assertOk();

    $assignedNames = collect($response->inertiaProps('results.data'))
        ->firstWhere('id', $schedule->id)['assigned_users'];

    expect(collect($assignedNames)->pluck('name')->all())->toContain('表示担当者');
    expect(collect($assignedNames)->pluck('name')->all())->not->toContain('非表示担当者');
});

test('schedule search exposes voucher confirmation state on construction results only', function (): void {
    $user = User::factory()->create();
    $checkedSchedule = ConstructionSchedule::factory()->create([
        'voucher_checked_at' => now(),
        'voucher_checked_by_user_id' => $user->id,
    ]);
    $uncheckedSchedule = ConstructionSchedule::factory()->create([
        'voucher_checked_at' => null,
    ]);
    $canceledSchedule = ConstructionSchedule::factory()->create([
        'status' => ConstructionSchedule::STATUS_CANCELED,
        'voucher_checked_at' => null,
    ]);
    $businessSchedule = BusinessSchedule::factory()->create();

    $response = $this->actingAs($user)
        ->get(route('schedule-search.index'))
        ->assertOk();

    $results = collect($response->inertiaProps('results.data'));
    $resultFor = fn (string $type, int $id): array => $results
        ->first(fn (array $result): bool => $result['type'] === $type && $result['id'] === $id);

    expect($resultFor('construction', $checkedSchedule->id)['voucher_checked'])->toBeTrue();
    expect($resultFor('construction', $uncheckedSchedule->id)['voucher_checked'])->toBeFalse();
    expect($resultFor('construction', $canceledSchedule->id)['voucher_checked'])->toBeFalse();
    expect($resultFor('business', $businessSchedule->id))->not->toHaveKey('voucher_checked');
});

test('schedule search ignores invalid share query values', function (): void {
    $user = User::factory()->create();

    ConstructionSchedule::factory()->create();

    $this->actingAs($user)
        ->get(route('schedule-search.index', [
            'direction' => 'sideways',
            'selected_type' => 'internal_notice',
            'selected_id' => 'abc',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('filters.direction', 'desc')
            ->where('selected.type', null)
            ->where('selected.id', null)
        );
});
