<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AttendanceExportOrder
{
    private const int SHARED_ORDER_ID = 1;

    /** @return Builder<User> */
    public function configurableUsers(): Builder
    {
        return User::query()
            ->visibleToWorkers()
            ->where(fn (Builder $query) => $query->active()->orWhereHas('attendanceRecords'));
    }

    /** @return list<int> */
    public function orderedIds(): array
    {
        $storedOrder = DB::table('attendance_export_orders')->where('id', self::SHARED_ORDER_ID)->value('ordered_ids');

        /** @var list<int> $orderedIds */
        $orderedIds = is_string($storedOrder) ? json_decode($storedOrder, true, flags: JSON_THROW_ON_ERROR) : [];

        return $orderedIds;
    }

    /**
     * @param  Collection<int, User>  $users  Eligible users in name order.
     * @param  list<int>  $orderedIds
     * @return Collection<int, User>
     */
    public function apply(Collection $users, array $orderedIds): Collection
    {
        $positions = array_flip($orderedIds);

        return $users->sortBy(fn (User $user): int => $positions[$user->id] ?? PHP_INT_MAX)->values();
    }

    /** @param list<int> $orderedIds */
    public function save(array $orderedIds): void
    {
        DB::table('attendance_export_orders')->upsert([
            'id' => self::SHARED_ORDER_ID,
            'ordered_ids' => json_encode($orderedIds, JSON_THROW_ON_ERROR),
        ], ['id'], ['ordered_ids']);
    }

    public function reset(): void
    {
        DB::table('attendance_export_orders')->where('id', self::SHARED_ORDER_ID)->delete();
    }
}
