<?php

use App\Models\AttendanceRecord;
use App\Models\ConstructionSchedule;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Symfony\Component\HttpFoundation\Response;

/**
 * @param  TestResponse<Response>  $response
 * @return array<int, array<int, mixed>>
 */
function attendanceExportRows(TestResponse $response): array
{
    $path = tempnam(sys_get_temp_dir(), 'attendance');
    expect($path)->not->toBeFalse();

    try {
        file_put_contents($path, $response->streamedContent());

        return IOFactory::createReader('Xlsx')->load($path)->getActiveSheet()->toArray();
    } finally {
        unlink($path);
    }
}

test('attendance shows inactive staff only for periods with records and excludes their blank days from unmarked totals', function (): void {
    $viewer = User::factory()->create(['name' => 'Active']);
    $recorded = User::factory()->create(['name' => 'Recorded', 'deactivated_at' => '2026-05-15']);
    $otherPeriod = User::factory()->create(['deactivated_at' => '2026-05-25']);
    AttendanceRecord::factory()->working()->create(['user_id' => $recorded->id, 'work_date' => '2026-05-04']);
    AttendanceRecord::factory()->working()->create(['user_id' => $otherPeriod->id, 'work_date' => '2026-05-21']);

    $this->actingAs($viewer)
        ->get(route('attendance-records.index', ['month' => '2026-04-01']))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->has('users', 2)
            ->where('users.0.id', $viewer->id)
            ->where('users.1.id', $recorded->id)
            ->where('users.1.is_active', false)
            ->has('records', 1)
            ->where('records.0.user_id', $recorded->id)
            ->where('userTotals.0.worked_days', 1)
            ->where('stats.unmarked', 30)
        );
});

test('admins cannot add an attendance record for an inactive user on a new day', function (): void {
    $admin = User::factory()->admin()->create();
    $worker = User::factory()->create(['deactivated_at' => '2026-05-15']);
    AttendanceRecord::factory()->working()->create(['user_id' => $worker->id, 'work_date' => '2026-05-04']);

    $this->actingAs($admin)
        ->postJson(route('attendance-records.store'), [
            'user_id' => $worker->id,
            'work_date' => '2026-05-05',
            'status' => AttendanceRecord::STATUS_WORKING,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['user_id' => '無効なアカウントの出勤記録は新規登録できません。']);

    $this->assertDatabaseCount('attendance_records', 1);
});

test('users can view attendance records', function (): void {
    $user = User::factory()->create(['name' => '閲覧者']);
    $worker = User::factory()->create(['name' => '山田 太郎']);
    $hiddenUser = User::factory()->hiddenFromWorkers()->create(['name' => '非表示 管理者']);

    AttendanceRecord::factory()->leave()->create([
        'user_id' => $worker->id,
        'work_date' => '2026-05-04',
        'note' => '有給',
    ]);
    AttendanceRecord::factory()->working()->create([
        'user_id' => $worker->id,
        'work_date' => '2026-04-20',
    ]);
    AttendanceRecord::factory()->earlyOut()->create([
        'user_id' => $worker->id,
        'work_date' => '2026-05-07',
        'note' => '通院のため',
    ]);
    AttendanceRecord::factory()->working()->create([
        'user_id' => $worker->id,
        'work_date' => '2026-05-21',
    ]);
    AttendanceRecord::factory()->leave()->create([
        'user_id' => $hiddenUser->id,
        'work_date' => '2026-05-04',
        'note' => '秘密',
    ]);

    $this->actingAs($user)
        ->get(route('attendance-records.index', ['month' => '2026-04-01']))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('attendance-records/index')
            ->where('canManage', false)
            ->where('filters.month', '2026-04-01')
            ->where('filters.previous_month', '2026-03-01')
            ->where('filters.next_month', '2026-05-01')
            ->has('days', 30)
            ->where('days.0.date', '2026-04-21')
            ->where('days.29.date', '2026-05-20')
            ->has('users', 2)
            ->has('records', 2)
            ->where('records.0.user.name', '山田 太郎')
            ->where('records.0.status', AttendanceRecord::STATUS_LEAVE)
            ->where('records.0.note', '有給')
            ->where('records.1.status', AttendanceRecord::STATUS_EARLY_OUT)
            ->where('records.1.note', '通院のため')
            ->where('stats.working', 0)
            ->where('stats.early_out', 1)
            ->where('stats.leave', 1)
            ->has('userTotals', 1)
            ->where('userTotals.0.user_id', $worker->id)
            ->where('userTotals.0.worked_days', 1)
            ->where('userTotals.0.early_out_days', 1)
            ->where('users', fn ($users): bool => ! collect($users)->contains(
                fn (array $user): bool => $user['id'] === $hiddenUser->id || $user['name'] === '非表示 管理者'
            ))
        );
});

test('attendance records default to the current attendance period month', function (string $today, string $month, int $dayCount, string $startsOn, string $endsOn): void {
    Carbon::setTestNow(Carbon::parse($today, 'Asia/Tokyo'));

    try {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('attendance-records.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('attendance-records/index')
                ->where('filters.month', $month)
                ->has('days', $dayCount)
                ->where('days.0.date', $startsOn)
                ->where('days.'.($dayCount - 1).'.date', $endsOn)
            );
    } finally {
        Carbon::setTestNow();
    }
})->with([
    'period start uses same month' => ['2026-08-21 09:00:00', '2026-08-01', 31, '2026-08-21', '2026-09-20'],
    'period end uses previous month' => ['2026-09-20 09:00:00', '2026-08-01', 31, '2026-08-21', '2026-09-20'],
    'next period start uses same month' => ['2026-09-21 09:00:00', '2026-09-01', 30, '2026-09-21', '2026-10-20'],
]);

test('malformed ?month= falls back to the default period month', function (string $month): void {
    Carbon::setTestNow(Carbon::parse('2026-08-21 09:00:00', 'Asia/Tokyo'));

    try {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('attendance-records.index', ['month' => $month]))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('attendance-records/index')
                ->where('filters.month', '2026-08-01')
            );
    } finally {
        Carbon::setTestNow();
    }
})->with([
    'garbage' => ['not-a-date'],
    'impossible date' => ['2026-99-99'],
    'empty string' => [''],
]);

test('admins cannot view hidden users on attendance records', function (): void {
    $admin = User::factory()->admin()->create();
    $worker = User::factory()->create(['name' => '山田 太郎']);
    $hiddenUser = User::factory()->hiddenFromWorkers()->create(['name' => '非表示 管理者']);

    AttendanceRecord::factory()->leave()->create([
        'user_id' => $worker->id,
        'work_date' => '2026-05-04',
        'note' => '有給',
    ]);
    AttendanceRecord::factory()->leave()->create([
        'user_id' => $hiddenUser->id,
        'work_date' => '2026-05-04',
        'note' => '秘密',
    ]);

    $this->actingAs($admin)
        ->get(route('attendance-records.index', ['month' => '2026-04-01']))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('attendance-records/index')
            ->where('canManage', true)
            ->has('users', 2)
            ->has('records', 1)
            ->where('records.0.user.name', '山田 太郎')
            ->where('records.0.status', AttendanceRecord::STATUS_LEAVE)
            ->where('stats.leave', 1)
            ->where('users', fn ($users): bool => ! collect($users)->contains(
                fn (array $user): bool => $user['id'] === $hiddenUser->id || $user['name'] === '非表示 管理者'
            ))
        );
});

test('admins can mark and clear attendance records', function (): void {
    $admin = User::factory()->admin()->create();
    $worker = User::factory()->create();

    $this->actingAs($admin)
        ->post(route('attendance-records.store'), [
            'user_id' => $worker->id,
            'work_date' => '2026-05-04',
            'status' => AttendanceRecord::STATUS_LEAVE,
            'note' => '午前休',
        ])
        ->assertRedirect()
        ->assertInertiaFlash('toast.type', 'success')
        ->assertInertiaFlash('toast.message', '出勤状況を更新しました。')
        ->assertInertiaFlash('toast.resource.type', 'attendance_cell')
        ->assertInertiaFlash('toast.resource.id', "{$worker->id}-2026-05-04")
        ->assertInertiaFlash('toast.resource.action', 'saved')
        ->assertInertiaFlash('toast.resource.label', "{$worker->name} / 2026-05-04");

    $record = AttendanceRecord::query()->sole();

    expect($record->user_id)->toBe($worker->id)
        ->and($record->work_date->toDateString())->toBe('2026-05-04')
        ->and($record->status)->toBe(AttendanceRecord::STATUS_LEAVE)
        ->and($record->note)->toBe('午前休');

    $this->actingAs($admin)
        ->delete(route('attendance-records.destroy', $record))
        ->assertRedirect()
        ->assertInertiaFlash('toast.type', 'success')
        ->assertInertiaFlash('toast.message', '出勤状況を未設定に戻しました。');

    expect(AttendanceRecord::query()->exists())->toBeFalse();
});

test('admins can edit an existing attendance record for an :dataset user', function (bool $isActive): void {
    $admin = User::factory()->admin()->create();
    $worker = User::factory()->create(['deactivated_at' => $isActive ? null : '2026-05-15']);
    $record = AttendanceRecord::factory()->leave()->create([
        'user_id' => $worker->id,
        'work_date' => '2026-05-04',
        'note' => '午前休',
    ]);

    $this->actingAs($admin)
        ->post(route('attendance-records.store'), [
            'user_id' => $worker->id,
            'work_date' => '2026-05-04',
            'status' => AttendanceRecord::STATUS_WORKING,
            'note' => '出勤に変更',
        ])
        ->assertRedirect();

    expect(AttendanceRecord::query()->count())->toBe(1);

    $record->refresh();

    expect($record->status)->toBe(AttendanceRecord::STATUS_WORKING)
        ->and($record->note)->toBe('出勤に変更');
})->with(['active' => [true], 'inactive' => [false]]);

test('editors can mark attendance records', function (): void {
    $editor = User::factory()->editor()->create();
    $worker = User::factory()->create();

    $this->actingAs($editor)
        ->post(route('attendance-records.store'), [
            'user_id' => $worker->id,
            'work_date' => '2026-05-04',
            'status' => AttendanceRecord::STATUS_WORKING,
        ])
        ->assertRedirect();

    expect(AttendanceRecord::query()
        ->where('user_id', $worker->id)
        ->whereDate('work_date', '2026-05-04')
        ->where('status', AttendanceRecord::STATUS_WORKING)
        ->exists())->toBeTrue();
});

test('admins can mark an early-out attendance record', function (): void {
    $admin = User::factory()->admin()->create();
    $worker = User::factory()->create();

    $this->actingAs($admin)
        ->post(route('attendance-records.store'), [
            'user_id' => $worker->id,
            'work_date' => '2026-05-04',
            'status' => AttendanceRecord::STATUS_EARLY_OUT,
            'note' => '通院のため',
        ])
        ->assertRedirect();

    $record = AttendanceRecord::query()->sole();

    expect($record->status)->toBe(AttendanceRecord::STATUS_EARLY_OUT)
        ->and($record->note)->toBe('通院のため');

    $this->actingAs($admin)
        ->post(route('attendance-records.store'), [
            'user_id' => $worker->id,
            'work_date' => '2026-05-04',
            'status' => AttendanceRecord::STATUS_WORKING,
        ])
        ->assertRedirect();

    expect(AttendanceRecord::query()->count())->toBe(1);

    $record->refresh();

    expect($record->status)->toBe(AttendanceRecord::STATUS_WORKING);
});

test('attendance records reject an unknown status', function (): void {
    $admin = User::factory()->admin()->create();
    $worker = User::factory()->create();

    $this->actingAs($admin)
        ->post(route('attendance-records.store'), [
            'user_id' => $worker->id,
            'work_date' => '2026-05-04',
            'status' => 'sick',
        ])
        ->assertInvalid(['status']);

    expect(AttendanceRecord::query()->exists())->toBeFalse();
});

test('early-out attendance counts as a worked day without becoming a leave warning', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-05-01 09:00:00', 'Asia/Tokyo'));

    try {
        $admin = User::factory()->admin()->create();
        $worker = User::factory()->create(['name' => '早退担当']);

        AttendanceRecord::factory()->earlyOut()->create([
            'user_id' => $worker->id,
            'work_date' => '2026-05-07',
        ]);
        AttendanceRecord::factory()->working()->create([
            'user_id' => $worker->id,
            'work_date' => '2026-05-08',
        ]);
        AttendanceRecord::factory()->leave()->create([
            'user_id' => $worker->id,
            'work_date' => '2026-05-11',
        ]);

        $this->actingAs($admin)
            ->get(route('attendance-records.index', ['month' => '2026-04-01']))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('attendance-records/index')
                ->has('userTotals', 1)
                ->where('userTotals.0.user_id', $worker->id)
                ->where('userTotals.0.worked_days', 2)
                ->where('userTotals.0.early_out_days', 1)
            );

        $this->actingAs($admin)
            ->get(route('construction-schedules.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('construction-schedules/form')
                ->has('attendanceLeaveRecords', 1)
                ->where('attendanceLeaveRecords.0.work_date', '2026-05-11')
            );
    } finally {
        Carbon::setTestNow();
    }
});

test('a status the application no longer knows survives a read without breaking the month', function (): void {
    $admin = User::factory()->admin()->create();
    $worker = User::factory()->create(['name' => '旧区分担当']);

    AttendanceRecord::factory()->working()->create([
        'user_id' => $worker->id,
        'work_date' => '2026-05-08',
    ]);

    // Written straight to the column, as a row from before the 早出 -> 早退 rename
    // would be. `status` is an unconstrained varchar, so nothing at the database
    // level stops one existing; the point of this test is that it degrades in the
    // open instead of blanking the page or quietly inflating a payroll total.
    AttendanceRecord::factory()->create([
        'user_id' => $worker->id,
        'work_date' => '2026-05-07',
        'status' => 'early',
    ]);

    $this->actingAs($admin)
        ->get(route('attendance-records.index', ['month' => '2026-04-01']))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('attendance-records/index')
            ->has('records', 2)
            ->where('records.0.status', 'early')
            ->where('stats.working', 1)
            ->where('stats.early_out', 0)
            ->where('stats.leave', 0)
            ->has('userTotals', 1)
            ->where('userTotals.0.worked_days', 1)
            ->where('userTotals.0.early_out_days', 0)
        );
});

test('the stats payload carries a bucket for every supported status', function (): void {
    $admin = User::factory()->admin()->create();

    // The page types `stats` as Record<AttendanceStatus, number> and reads it by
    // iterating the descriptor map, so a status added to STATUSES without a
    // matching bucket here renders an undefined count in the legend rather than
    // failing anywhere a build would catch.
    $this->actingAs($admin)
        ->get(route('attendance-records.index', ['month' => '2026-04-01']))
        ->assertOk()
        ->assertInertia(function (Assert $page): void {
            $page->component('attendance-records/index')->has('stats.unmarked');

            foreach (AttendanceRecord::STATUSES as $status) {
                $page->has("stats.{$status}");
            }
        });
});

test('viewers cannot edit attendance records', function (): void {
    $user = User::factory()->create();
    $worker = User::factory()->create();
    $record = AttendanceRecord::factory()->leave()->create([
        'user_id' => $worker->id,
        'work_date' => '2026-05-04',
    ]);

    $this->actingAs($user)
        ->post(route('attendance-records.store'), [
            'user_id' => $worker->id,
            'work_date' => '2026-05-05',
            'status' => AttendanceRecord::STATUS_WORKING,
        ])
        ->assertForbidden();

    $this->actingAs($user)
        ->delete(route('attendance-records.destroy', $record))
        ->assertForbidden();
});

test('schedule forms include leave records as warnings without blocking assignment', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-05-01 09:00:00', 'Asia/Tokyo'));

    try {
        $admin = User::factory()->admin()->create();
        $worker = User::factory()->create(['name' => '休み担当']);

        AttendanceRecord::factory()->leave()->create([
            'user_id' => $worker->id,
            'work_date' => '2026-05-04',
            'note' => '有給',
        ]);

        $this->actingAs($admin)
            ->get(route('construction-schedules.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('construction-schedules/form')
                ->has('attendanceLeaveRecords', 1)
                ->where('attendanceLeaveRecords.0.user_id', $worker->id)
                ->where('attendanceLeaveRecords.0.user_name', '休み担当')
            );

        $this->actingAs($admin)
            ->post(route('construction-schedules.store'), [
                'scheduled_on' => '2026-05-04',
                'status' => 'scheduled',
                'location' => '休みでも登録できる現場',
                'assigned_user_ids' => [$worker->id],
            ])
            ->assertRedirect(route('construction-schedules.index', [
                'range' => 'today',
                'date' => '2026-05-04',
            ]));
    } finally {
        Carbon::setTestNow();
    }
});

test('schedule form availability and leave data are bounded to the surrounding window', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-05-01 09:00:00', 'Asia/Tokyo'));

    try {
        $admin = User::factory()->admin()->create();
        $worker = User::factory()->create(['name' => '窓内担当']);

        AttendanceRecord::factory()->leave()->create([
            'user_id' => $worker->id,
            'work_date' => '2026-05-10',
        ]);
        AttendanceRecord::factory()->leave()->create([
            'user_id' => $worker->id,
            'work_date' => '2026-02-10',
        ]);

        $inWindow = ConstructionSchedule::factory()->create([
            'scheduled_on' => '2026-05-10',
            'starts_at' => '09:00',
            'ends_at' => '10:00',
        ]);
        $inWindow->assignedUsers()->sync([$worker->id]);

        $outOfWindow = ConstructionSchedule::factory()->create([
            'scheduled_on' => '2026-02-10',
            'starts_at' => '09:00',
            'ends_at' => '10:00',
        ]);
        $outOfWindow->assignedUsers()->sync([$worker->id]);

        $this->actingAs($admin)
            ->get(route('construction-schedules.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('construction-schedules/form')
                ->has('attendanceLeaveRecords', 1)
                ->where('attendanceLeaveRecords.0.work_date', '2026-05-10')
                ->has('scheduleAvailability', 1)
                ->where('scheduleAvailability.0.id', $inWindow->id)
            );
    } finally {
        Carbon::setTestNow();
    }
});

test('users can download the attendance period as an excel sheet', function (): void {
    $viewer = User::factory()->create(['name' => 'Aoki']);
    $worker = User::factory()->create(['name' => 'Baba', 'deactivated_at' => '2026-01-22']);
    $hiddenUser = User::factory()->hiddenFromWorkers()->create(['name' => 'Hidden']);
    $otherPeriod = User::factory()->create(['name' => 'Other', 'deactivated_at' => '2026-01-22']);

    AttendanceRecord::factory()->working()->create(['user_id' => $worker->id, 'work_date' => '2025-12-21']);
    AttendanceRecord::factory()->earlyOut()->create(['user_id' => $worker->id, 'work_date' => '2025-12-22']);
    AttendanceRecord::factory()->leave()->create(['user_id' => $worker->id, 'work_date' => '2026-01-01']);
    AttendanceRecord::factory()->working()->create(['user_id' => $worker->id, 'work_date' => '2026-01-21']);
    AttendanceRecord::factory()->leave()->create(['user_id' => $hiddenUser->id, 'work_date' => '2025-12-21']);
    AttendanceRecord::factory()->working()->create(['user_id' => $otherPeriod->id, 'work_date' => '2026-01-21']);

    $response = $this->actingAs($viewer)
        ->get(route('attendance-records.export', ['month' => '2025-12-01']));

    $response->assertOk()
        ->assertDownload('attendance_2025-12-21_2026-01-20.xlsx');

    $rows = attendanceExportRows($response);

    expect($rows)->toHaveCount(33)
        ->and($rows[0])->toBe(['氏名', null, 'Aoki', 'Baba'])
        ->and($rows[1])->toBe(['年月日', null, null, null])
        ->and($rows[2])->toBe(['07/12/21/(日)', null, null, '出'])
        ->and($rows[3])->toBe(['07/12/22/(月)', null, null, '出'])
        ->and($rows[4])->toBe(['07/12/23/(火)', null, null, null])
        ->and($rows[13])->toBe(['08/1/1/(木)', '元旦', null, '休'])
        ->and($rows[24])->toBe(['08/1/12/(月)', '祝', null, null])
        ->and($rows[32])->toBe(['08/1/20/(火)', null, null, null]);
});

test('guests cannot download the attendance sheet', function (): void {
    $this->get(route('attendance-records.export'))
        ->assertRedirect(route('login'));
});

test('the shared excel order preserves attendance data and period eligibility across sessions and months', function (): void {
    $editor = User::factory()->editor()->create(['name' => 'Endo']);
    $viewer = User::factory()->create(['name' => 'Baba']);
    $inactive = User::factory()->create(['name' => 'Chiba', 'deactivated_at' => '2026-06-01']);
    $laterHidden = User::factory()->create(['name' => 'Goto']);
    $laterDeleted = User::factory()->create(['name' => 'Hara']);
    User::factory()->create(['name' => 'Ito', 'deactivated_at' => '2026-06-01']);
    $month = ['month' => '2026-04-01'];
    $nextMonth = ['month' => '2026-05-01'];
    $index = route('attendance-records.index', $month);

    AttendanceRecord::factory()->working()->create(['user_id' => $editor->id, 'work_date' => '2026-04-21']);
    AttendanceRecord::factory()->leave()->create(['user_id' => $viewer->id, 'work_date' => '2026-04-21']);
    AttendanceRecord::factory()->leave()->create(['user_id' => $inactive->id, 'work_date' => '2026-05-21']);
    AttendanceRecord::factory()->working()->create(['user_id' => $laterHidden->id, 'work_date' => '2026-04-21']);

    $this->actingAs($editor)->get($index)->assertInertia(fn (Assert $page): Assert => $page
        ->where('exportOrder.custom', false)
        ->has('exportOrder.users', 5)
        ->where('exportOrder.users.1.id', $inactive->id)
    );
    $this->from($index)
        ->patch(route('attendance-records.export-order.update'), [
            'ordered_ids' => [$laterDeleted->id, $editor->id, $laterHidden->id, $inactive->id, $viewer->id],
        ])
        ->assertRedirect($index);

    $laterHidden->forceFill(['is_hidden_from_workers' => true])->save();
    $laterDeleted->delete();
    User::factory()->create(['name' => 'Fujita']);
    User::factory()->create(['name' => 'Aoki']);

    $this->get($index)->assertInertia(fn (Assert $page): Assert => $page
        ->where('users.0.name', 'Aoki')
        ->where('users.1.id', $viewer->id)
        ->where('users.2.id', $editor->id)
        ->where('exportOrder.custom', true)
        ->where('exportOrder.users.0.id', $editor->id)
        ->where('exportOrder.users.1.id', $inactive->id)
        ->where('exportOrder.users.2.id', $viewer->id)
    );
    $firstResponse = $this->get(route('attendance-records.export', $month))->assertOk();
    $firstPeriodRows = attendanceExportRows($firstResponse);

    expect($firstPeriodRows[0])->toBe(['氏名', null, 'Endo', 'Baba', 'Aoki', 'Fujita'])
        ->and($firstPeriodRows[2])->toBe(['08/4/21/(火)', null, '出', '休', null, null]);

    $this->flushSession()->actingAs($viewer);
    $this->get(route('attendance-records.index', $nextMonth))->assertInertia(fn (Assert $page): Assert => $page
        ->where('exportOrder', null)
        ->has('users', 5)
        ->where('users.2.id', $inactive->id)
    );
    $viewerResponse = $this->get(route('attendance-records.export', $month))->assertOk();
    $nextResponse = $this->get(route('attendance-records.export', $nextMonth))->assertOk();
    $nextPeriodRows = attendanceExportRows($nextResponse);

    expect(attendanceExportRows($viewerResponse))->toBe($firstPeriodRows)
        ->and($nextPeriodRows[0])->toBe(['氏名', null, 'Endo', 'Chiba', 'Baba', 'Aoki', 'Fujita'])
        ->and($nextPeriodRows[2])->toBe(['08/5/21/(木)', null, null, '休', null, null, null]);
});

test('authorized staff can reset excel columns to name order without reordering the page', function (): void {
    $admin = User::factory()->admin()->create(['name' => 'Endo']);
    $worker = User::factory()->create(['name' => 'Aoki']);
    $month = ['month' => '2026-04-01'];
    $index = route('attendance-records.index', $month);
    $export = route('attendance-records.export', $month);

    $this->actingAs($admin)->from($index)
        ->patch(route('attendance-records.export-order.update'), ['ordered_ids' => [$admin->id]])
        ->assertRedirect($index);

    expect(attendanceExportRows($this->get($export)->assertOk())[0])->toBe(['氏名', null, 'Endo', 'Aoki']);

    $this->from($index)->delete(route('attendance-records.export-order.destroy'))->assertRedirect($index);
    $this->get($index)->assertInertia(fn (Assert $page): Assert => $page
        ->where('users.0.id', $worker->id)
        ->where('users.1.id', $admin->id)
        ->where('exportOrder.custom', false)
        ->where('exportOrder.users.0.id', $worker->id)
    );

    expect(attendanceExportRows($this->actingAs($worker)->get($export)->assertOk())[0])
        ->toBe(['氏名', null, 'Aoki', 'Endo']);
});

test('invalid and unauthorized requests cannot change the shared excel order', function (): void {
    $admin = User::factory()->admin()->create(['name' => 'Endo']);
    $viewer = User::factory()->create(['name' => 'Aoki']);
    $hidden = User::factory()->hiddenFromWorkers()->create();
    $inactive = User::factory()->create(['deactivated_at' => '2026-05-01']);
    $update = route('attendance-records.export-order.update');

    $this->actingAs($admin)->patch($update, ['ordered_ids' => [$admin->id]])->assertRedirect();
    $this->patch($update, ['ordered_ids' => [$viewer->id, (string) $viewer->id]])
        ->assertInvalid(['ordered_ids.1']);
    $this->patch($update, ['ordered_ids' => ['not-an-id']])->assertInvalid(['ordered_ids.0']);
    $this->patch($update, ['ordered_ids' => [2 => $viewer->id]])->assertInvalid(['ordered_ids']);

    foreach ([$inactive->id + 1, $hidden->id, $inactive->id] as $invalidId) {
        $this->patch($update, ['ordered_ids' => [$invalidId]])->assertInvalid(['ordered_ids']);
    }

    $this->actingAs($viewer)->patch($update, ['ordered_ids' => [$viewer->id]])->assertForbidden();
    $this->delete(route('attendance-records.export-order.destroy'))->assertForbidden();

    $response = $this->get(route('attendance-records.export', ['month' => '2026-04-01']))->assertOk();

    expect(attendanceExportRows($response)[0])->toBe(['氏名', null, 'Endo', 'Aoki']);
});
