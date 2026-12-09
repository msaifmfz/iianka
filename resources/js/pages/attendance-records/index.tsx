import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    CalendarCheck2,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Download,
    Eraser,
    Plane,
    UserCheck,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import {
    destroy as attendanceRecordDestroy,
    exportMethod as attendanceRecordExport,
    index as attendanceRecordIndex,
    store as attendanceRecordStore,
} from '@/actions/App/Http/Controllers/AttendanceRecordController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { RequiredBadge } from '@/components/ui/label';
import {
    recentResourceMatches,
    useRecentResource,
} from '@/hooks/use-recent-resource';
import {
    attendanceStatusBadgeClasses,
    attendanceStatusCellClasses,
    attendanceStatusLabel,
    attendanceStatusPanelClasses,
    attendanceStatuses,
    unmarkedAttendanceBadgeClasses,
    unmarkedAttendanceLabel,
} from '@/lib/attendance-status';
import {
    businessDateString,
    businessMonthTitle,
    parseBusinessDate,
} from '@/lib/dates';
import { cn } from '@/lib/utils';
import type {
    AttendanceRecord,
    AttendanceStatus,
    ConstructionUser,
} from '@/types';
import type { ExportOrder } from './export-order-dialog';
import ExportOrderDialog from './export-order-dialog';

type AttendanceDay = {
    date: string;
    day: number;
    weekday: string;
    is_weekend: boolean;
    is_today: boolean;
};

type Props = {
    filters: {
        month: string;
        previous_month: string;
        next_month: string;
    };
    days: AttendanceDay[];
    users: ConstructionUser[];
    records: AttendanceRecord[];
    userTotals: {
        user_id: number;
        worked_days: number;
        early_out_days: number;
    }[];
    stats: {
        working: number;
        early_out: number;
        leave: number;
        unmarked: number;
    };
    canManage: boolean;
    exportOrder: ExportOrder | null;
};

type AttendanceForm = {
    user_id: number | '';
    work_date: string;
    status: AttendanceStatus;
    note: string;
};

const japaneseWeekdays = ['日', '月', '火', '水', '木', '金', '土'];

/**
 * Hoisted because `new Intl.DateTimeFormat()` resolves locale data on every
 * construction, and this page formats a label per user per day across two
 * responsive layouts — building them per call cost more than the render itself.
 * Mirrors how dates.ts holds its formatters.
 */
const fullDateFormatter = new Intl.DateTimeFormat('ja-JP', {
    year: 'numeric',
    month: 'numeric',
    day: 'numeric',
    timeZone: 'Asia/Tokyo',
});

const shortDateFormatter = new Intl.DateTimeFormat('ja-JP', {
    month: 'numeric',
    day: 'numeric',
    weekday: 'short',
    timeZone: 'Asia/Tokyo',
});

const weekdayNameFormatter = new Intl.DateTimeFormat('ja-JP', {
    weekday: 'long',
    timeZone: 'Asia/Tokyo',
});

function recordKey(userId: number, date: string) {
    return `${userId}-${date}`;
}

function dayLabel(day: AttendanceDay) {
    if (day.day === 1) {
        return `${parseBusinessDate(day.date).getUTCMonth() + 1}/${day.day}`;
    }

    return day.day.toString();
}

function monthLabel(date: string) {
    return businessMonthTitle(date);
}

function dateLabel(date: string) {
    return fullDateFormatter.format(parseBusinessDate(date));
}

function attendancePeriodLabel(days: AttendanceDay[]) {
    const firstDay = days[0];
    const lastDay = days.at(-1);

    if (!firstDay || !lastDay) {
        return '';
    }

    return `${dateLabel(firstDay.date)} - ${dateLabel(lastDay.date)}`;
}

function shortDateLabel(date: string) {
    return shortDateFormatter.format(parseBusinessDate(date));
}

function japaneseWeekdayName(day: AttendanceDay): string {
    if (japaneseWeekdays.includes(day.weekday)) {
        return day.weekday;
    }

    return weekdayNameFormatter.format(parseBusinessDate(day.date));
}

function isHiddenUser(user: ConstructionUser) {
    return user.is_hidden_from_workers === true;
}

function AttendanceCell({
    user,
    day,
    fullDateLabel,
    record,
    canManage,
    showWeekday = false,
    isRecentResource = false,
    onSelect,
    onClear,
}: {
    user: ConstructionUser;
    day: AttendanceDay;
    /**
     * Formatted once per day by the page rather than per cell: both responsive
     * calendars render every cell, so formatting here would repeat the same
     * thirty dates once per visible user, twice over.
     */
    fullDateLabel: string;
    record?: AttendanceRecord;
    canManage: boolean;
    showWeekday?: boolean;
    isRecentResource?: boolean;
    onSelect: (
        user: ConstructionUser,
        day: AttendanceDay,
        record?: AttendanceRecord,
    ) => void;
    onClear: (record: AttendanceRecord) => void;
}) {
    const todayClass = day.is_today
        ? 'ring-2 ring-amber-500 ring-offset-2 ring-offset-white dark:ring-amber-300 dark:ring-offset-neutral-950'
        : '';
    const recentClass = isRecentResource
        ? 'ring-2 ring-emerald-500 ring-offset-2 ring-offset-white dark:ring-emerald-300 dark:ring-offset-neutral-950'
        : '';
    const isUnavailable = user.is_active === false && record === undefined;
    const statusLabel = record
        ? attendanceStatusLabel(record.status)
        : isUnavailable
          ? '対象外'
          : unmarkedAttendanceLabel;
    const cellLabel = `${user.name} ${fullDateLabel} ${statusLabel}${record?.note ? ` (${record.note})` : ''}`;
    const content = (
        <>
            <span className="text-xs font-semibold">{dayLabel(day)}</span>
            {showWeekday ? (
                <span className="text-[10px] leading-none font-medium text-current opacity-75">
                    {day.is_today ? '今日' : japaneseWeekdayName(day)}
                </span>
            ) : null}
            <span className="text-[11px] whitespace-nowrap">{statusLabel}</span>
        </>
    );

    if (!canManage || isUnavailable) {
        return (
            <div className="relative">
                <div
                    className={cn(
                        `grid ${showWeekday ? 'h-16' : 'h-14'} place-items-center content-center gap-0.5 rounded-md border px-1 text-center ${attendanceStatusCellClasses(record?.status)} ${showWeekday ? todayClass : ''}`,
                        recentClass,
                    )}
                    title={record?.note ?? undefined}
                    aria-label={cellLabel}
                >
                    {content}
                </div>
                {isRecentResource && (
                    <span className="absolute -bottom-1 -left-1 grid size-5 place-items-center rounded-full bg-emerald-600 text-white shadow-sm dark:bg-emerald-400 dark:text-emerald-950">
                        <CheckCircle2 className="size-3" />
                    </span>
                )}
            </div>
        );
    }

    return (
        <div className="relative">
            <button
                type="button"
                className={cn(
                    `grid ${showWeekday ? 'h-16' : 'h-14'} w-full place-items-center content-center gap-0.5 rounded-md border px-1 text-center transition motion-reduce:transition-none ${attendanceStatusCellClasses(record?.status)} ${showWeekday ? todayClass : ''}`,
                    recentClass,
                )}
                onClick={() => onSelect(user, day, record)}
                title={record?.note ?? undefined}
                aria-label={cellLabel}
            >
                {content}
            </button>
            {isRecentResource && (
                <span className="absolute -bottom-1 -left-1 grid size-5 place-items-center rounded-full bg-emerald-600 text-white shadow-sm dark:bg-emerald-400 dark:text-emerald-950">
                    <CheckCircle2 className="size-3" />
                </span>
            )}
            {record ? (
                <button
                    type="button"
                    className="absolute -top-1 -right-1 grid size-5 place-items-center rounded-full bg-neutral-900 text-white shadow-sm dark:bg-white dark:text-neutral-950"
                    onClick={() => onClear(record)}
                    aria-label="未設定に戻す"
                >
                    <Eraser className="size-3" />
                </button>
            ) : null}
        </div>
    );
}

export default function AttendanceRecordIndex({
    filters,
    days,
    users,
    records,
    userTotals,
    stats,
    canManage,
    exportOrder,
}: Props) {
    const recentResource = useRecentResource();
    const [selectedRecord, setSelectedRecord] =
        useState<AttendanceRecord | null>(null);
    const [selectedUser, setSelectedUser] = useState<ConstructionUser | null>(
        null,
    );
    const { data, setData, post, processing, errors, reset } =
        useForm<AttendanceForm>({
            user_id: '',
            work_date: '',
            status: 'working',
            note: '',
        });
    const visibleUsers = useMemo(() => {
        return users.filter((user) => !isHiddenUser(user));
    }, [users]);
    const visibleUserIds = useMemo(() => {
        return new Set(visibleUsers.map((user) => user.id));
    }, [visibleUsers]);
    const visibleRecords = useMemo(() => {
        return records.filter(
            (record) =>
                visibleUserIds.has(record.user_id) &&
                !isHiddenUser(record.user),
        );
    }, [records, visibleUserIds]);
    const recordMap = useMemo(() => {
        return new Map(
            visibleRecords.map((record) => [
                recordKey(record.user_id, record.work_date),
                record,
            ]),
        );
    }, [visibleRecords]);
    const workedDayCountByUser = useMemo(() => {
        return new Map(
            userTotals.map((total) => [total.user_id, total.worked_days]),
        );
    }, [userTotals]);
    const earlyOutCountByUser = useMemo(() => {
        return new Map(
            userTotals.map((total) => [total.user_id, total.early_out_days]),
        );
    }, [userTotals]);
    const fullDateLabels = useMemo(() => {
        return Object.fromEntries(
            days.map((day) => [day.date, dateLabel(day.date)]),
        );
    }, [days]);
    const today = businessDateString();
    const earlyOutToday = visibleRecords.filter(
        (record) => record.status === 'early_out' && record.work_date === today,
    );
    const leaveToday = visibleRecords.filter(
        (record) => record.status === 'leave' && record.work_date === today,
    );
    const statusCounts: Record<AttendanceStatus, number> = {
        working: stats.working,
        early_out: stats.early_out,
        leave: stats.leave,
    };
    const periodLabel = attendancePeriodLabel(days);
    const submitLabel = selectedRecord ? '出勤状況を修正' : '出勤状況を登録';
    const processingLabel = selectedRecord
        ? '出勤状況を修正中...'
        : '出勤状況を登録中...';

    function openEditor(
        user: ConstructionUser,
        day: AttendanceDay,
        record?: AttendanceRecord,
    ) {
        setSelectedUser(user);
        setSelectedRecord(record ?? null);
        setData({
            user_id: user.id,
            work_date: day.date,
            status: record?.status ?? 'working',
            note: record?.note ?? '',
        });
    }

    function closeEditor() {
        setSelectedUser(null);
        setSelectedRecord(null);
        reset();
    }

    function submit(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();

        post(attendanceRecordStore.url(), {
            preserveScroll: true,
            onSuccess: closeEditor,
        });
    }

    function clearRecord(record: AttendanceRecord) {
        router.delete(attendanceRecordDestroy.url(record.id), {
            preserveScroll: true,
        });
    }

    return (
        <>
            <Head title="出勤管理" />
            <div className="max-w-7xl space-y-3 px-2 py-4 sm:p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p className="text-sm text-muted-foreground">
                            Attendance
                        </p>
                        <h1 className="text-2xl font-bold">出勤管理</h1>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline">
                            <a
                                href={attendanceRecordExport.url({
                                    query: { month: filters.month },
                                })}
                                download
                            >
                                <Download className="size-4" />
                                Excel出力
                            </a>
                        </Button>
                        {canManage && exportOrder && (
                            <ExportOrderDialog {...exportOrder} />
                        )}
                        <Button asChild variant="outline">
                            <Link
                                href={attendanceRecordIndex({
                                    query: { month: filters.previous_month },
                                })}
                            >
                                <ChevronLeft className="size-4" />
                                前月
                            </Link>
                        </Button>
                        <Button asChild variant="outline">
                            <Link
                                href={attendanceRecordIndex({
                                    query: { month: filters.next_month },
                                })}
                            >
                                翌月
                                <ChevronRight className="size-4" />
                            </Link>
                        </Button>
                    </div>
                </div>

                <section className="grid gap-3 md:grid-cols-4">
                    <div className="rounded-lg border bg-white p-4 shadow-sm md:col-span-2 dark:border-neutral-800 dark:bg-neutral-950">
                        <p className="text-sm text-muted-foreground">対象月</p>
                        <div className="mt-2 flex items-center gap-3">
                            <CalendarCheck2 className="size-6 text-emerald-600" />
                            <div>
                                <p className="text-2xl font-bold">
                                    {monthLabel(filters.month)}
                                </p>
                                {periodLabel ? (
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        {periodLabel}
                                    </p>
                                ) : null}
                            </div>
                        </div>
                    </div>
                </section>

                {earlyOutToday.length > 0 ? (
                    <section
                        className={cn(
                            'rounded-lg border p-4',
                            attendanceStatusPanelClasses('early_out'),
                        )}
                    >
                        <div className="font-semibold">今日早退</div>
                        <div className="mt-3 flex flex-wrap gap-2">
                            {earlyOutToday.map((record) => (
                                <Badge
                                    key={record.id}
                                    variant="outline"
                                    className="bg-white dark:bg-neutral-950"
                                >
                                    {record.user.name}
                                    {record.note ? `: ${record.note}` : ''}
                                </Badge>
                            ))}
                        </div>
                    </section>
                ) : null}

                {leaveToday.length > 0 ? (
                    <section
                        className={cn(
                            'rounded-lg border p-4',
                            attendanceStatusPanelClasses('leave'),
                        )}
                    >
                        <div className="flex items-center gap-2 font-semibold">
                            <Plane className="size-4" />
                            今日休み
                        </div>
                        <div className="mt-3 flex flex-wrap gap-2">
                            {leaveToday.map((record) => (
                                <Badge
                                    key={record.id}
                                    variant="outline"
                                    className="bg-white dark:bg-neutral-950"
                                >
                                    {record.user.name}
                                    {record.note ? `: ${record.note}` : ''}
                                </Badge>
                            ))}
                        </div>
                    </section>
                ) : null}

                <section className="overflow-hidden rounded-lg border bg-white shadow-sm dark:border-neutral-800 dark:bg-neutral-950">
                    <div className="border-b p-4 dark:border-neutral-800">
                        <h2 className="font-semibold">月間カレンダー</h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {canManage
                                ? '日付を選択して出勤・早退・休みを更新できます。'
                                : '管理者以外は閲覧のみです。'}
                        </p>
                        <ul className="mt-3 flex flex-wrap gap-2">
                            {attendanceStatuses.map((status) => (
                                <li key={status}>
                                    <span
                                        className={cn(
                                            'flex items-center gap-1.5 rounded-md border px-2 py-1 text-xs font-medium',
                                            attendanceStatusBadgeClasses(
                                                status,
                                            ),
                                        )}
                                    >
                                        {attendanceStatusLabel(status)}
                                        <span className="font-semibold tabular-nums">
                                            {statusCounts[status]}
                                        </span>
                                    </span>
                                </li>
                            ))}
                            <li>
                                <span
                                    className={cn(
                                        'flex items-center gap-1.5 rounded-md border px-2 py-1 text-xs font-medium',
                                        unmarkedAttendanceBadgeClasses,
                                    )}
                                >
                                    未設定
                                    <span className="font-semibold tabular-nums">
                                        {stats.unmarked}
                                    </span>
                                </span>
                            </li>
                        </ul>
                    </div>

                    <div className="hidden overflow-x-auto lg:block">
                        <div
                            className="grid min-w-[1180px] gap-2 p-4"
                            style={{
                                gridTemplateColumns: `180px 84px repeat(${days.length}, minmax(46px, 1fr))`,
                            }}
                        >
                            <div className="sticky left-0 z-10 bg-white text-sm font-semibold dark:bg-neutral-950">
                                ユーザー
                            </div>
                            <div className="sticky left-[188px] z-10 bg-white text-center text-sm font-semibold dark:bg-neutral-950">
                                出勤日数
                            </div>
                            {days.map((day) => (
                                <div
                                    key={day.date}
                                    className={`text-center text-xs font-semibold ${day.is_weekend ? 'text-rose-600' : 'text-muted-foreground'}`}
                                >
                                    <div
                                        className={
                                            day.date === today
                                                ? 'grid justify-items-center rounded-md bg-amber-100 py-1 text-amber-950 dark:bg-amber-950 dark:text-amber-100'
                                                : 'grid justify-items-center'
                                        }
                                    >
                                        <span className="text-sm leading-none">
                                            {dayLabel(day)}
                                        </span>
                                        <span className="mt-1 text-[10px] leading-none font-medium">
                                            {japaneseWeekdayName(day)}
                                        </span>
                                    </div>
                                </div>
                            ))}
                            {visibleUsers.map((user) => (
                                <div key={user.id} className="contents">
                                    <div className="sticky left-0 z-10 flex items-center gap-2 bg-white py-2 pr-3 dark:bg-neutral-950">
                                        <div className="grid size-9 shrink-0 place-items-center rounded-full bg-neutral-900 text-sm font-bold text-white dark:bg-white dark:text-neutral-950">
                                            {user.name
                                                .slice(0, 1)
                                                .toUpperCase()}
                                        </div>
                                        <div className="min-w-0">
                                            <p className="truncate text-sm font-semibold">
                                                {user.name}
                                            </p>
                                            <p className="truncate text-xs text-muted-foreground">
                                                {user.email ?? 'メール未登録'}
                                            </p>
                                        </div>
                                    </div>
                                    <div className="sticky left-[188px] z-10 grid place-content-center justify-items-center gap-1 bg-white py-2 dark:bg-neutral-950">
                                        <Badge
                                            variant="outline"
                                            className={attendanceStatusBadgeClasses(
                                                'working',
                                            )}
                                            aria-label={`出勤 ${workedDayCountByUser.get(user.id) ?? 0}日`}
                                        >
                                            {workedDayCountByUser.get(
                                                user.id,
                                            ) ?? 0}
                                            日
                                        </Badge>
                                        {(earlyOutCountByUser.get(user.id) ??
                                            0) > 0 ? (
                                            <Badge
                                                variant="outline"
                                                className={cn(
                                                    'px-1.5',
                                                    attendanceStatusBadgeClasses(
                                                        'early_out',
                                                    ),
                                                )}
                                                aria-label={`早退 ${earlyOutCountByUser.get(user.id)}日`}
                                            >
                                                {earlyOutCountByUser.get(
                                                    user.id,
                                                )}
                                            </Badge>
                                        ) : null}
                                    </div>
                                    {days.map((day) => (
                                        <AttendanceCell
                                            key={day.date}
                                            user={user}
                                            day={day}
                                            fullDateLabel={
                                                fullDateLabels[day.date]
                                            }
                                            record={recordMap.get(
                                                recordKey(user.id, day.date),
                                            )}
                                            canManage={canManage}
                                            isRecentResource={recentResourceMatches(
                                                recentResource,
                                                'attendance_cell',
                                                recordKey(user.id, day.date),
                                            )}
                                            onSelect={openEditor}
                                            onClear={clearRecord}
                                        />
                                    ))}
                                </div>
                            ))}
                        </div>
                    </div>

                    <div className="grid gap-4 p-4 lg:hidden">
                        {visibleUsers.map((user) => (
                            <article
                                key={user.id}
                                className="rounded-lg border p-3 dark:border-neutral-800"
                            >
                                <div className="flex flex-wrap items-center gap-2">
                                    <UserCheck className="size-4 shrink-0 text-emerald-600" />
                                    <h3 className="min-w-0 flex-1 truncate font-semibold">
                                        {user.name}
                                    </h3>
                                    <Badge
                                        variant="outline"
                                        className={cn(
                                            'ml-auto',
                                            attendanceStatusBadgeClasses(
                                                'working',
                                            ),
                                        )}
                                    >
                                        出勤{' '}
                                        {workedDayCountByUser.get(user.id) ?? 0}
                                        日
                                    </Badge>
                                    {(earlyOutCountByUser.get(user.id) ?? 0) >
                                    0 ? (
                                        <Badge
                                            variant="outline"
                                            className={attendanceStatusBadgeClasses(
                                                'early_out',
                                            )}
                                        >
                                            早退
                                            {earlyOutCountByUser.get(user.id)}日
                                        </Badge>
                                    ) : null}
                                </div>
                                <div className="mt-3 grid grid-cols-4 gap-2 sm:grid-cols-7">
                                    {days.map((day) => (
                                        <AttendanceCell
                                            key={day.date}
                                            user={user}
                                            day={day}
                                            fullDateLabel={
                                                fullDateLabels[day.date]
                                            }
                                            record={recordMap.get(
                                                recordKey(user.id, day.date),
                                            )}
                                            canManage={canManage}
                                            showWeekday
                                            isRecentResource={recentResourceMatches(
                                                recentResource,
                                                'attendance_cell',
                                                recordKey(user.id, day.date),
                                            )}
                                            onSelect={openEditor}
                                            onClear={clearRecord}
                                        />
                                    ))}
                                </div>
                            </article>
                        ))}
                    </div>
                </section>

                {selectedUser ? (
                    <div className="fixed inset-0 z-50 grid place-items-end bg-black/40 p-3 sm:place-items-center">
                        <form
                            onSubmit={submit}
                            className="w-full max-w-md rounded-lg bg-white p-5 shadow-xl dark:bg-neutral-950"
                        >
                            <div className="flex items-start justify-between gap-3">
                                <div>
                                    <p className="text-sm text-muted-foreground">
                                        {shortDateLabel(data.work_date)}
                                    </p>
                                    <h2 className="text-xl font-bold">
                                        {selectedUser.name}
                                    </h2>
                                </div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={closeEditor}
                                >
                                    閉じる
                                </Button>
                            </div>

                            <div className="mt-5 flex items-center gap-2 text-sm font-medium">
                                <span>区分</span>
                                <RequiredBadge />
                            </div>

                            <div className="mt-2 grid grid-cols-3 gap-2">
                                {attendanceStatuses.map((status) => {
                                    const isSelected = data.status === status;

                                    return (
                                        <button
                                            key={status}
                                            type="button"
                                            aria-pressed={isSelected}
                                            className={cn(
                                                'flex items-center justify-center gap-1 rounded-lg border px-3 py-3 text-sm font-semibold transition motion-reduce:transition-none',
                                                attendanceStatusCellClasses(
                                                    isSelected
                                                        ? status
                                                        : undefined,
                                                ),
                                            )}
                                            onClick={() =>
                                                setData('status', status)
                                            }
                                        >
                                            {attendanceStatusLabel(status)}
                                        </button>
                                    );
                                })}
                            </div>
                            {errors.status ? (
                                <p className="mt-2 text-xs text-destructive">
                                    {errors.status}
                                </p>
                            ) : null}

                            <label className="mt-4 grid gap-2 text-sm font-medium">
                                メモ
                                <Input
                                    value={data.note}
                                    onChange={(event) =>
                                        setData('note', event.target.value)
                                    }
                                    placeholder="例: 有給、午前休、通院で早退"
                                />
                                {errors.note ? (
                                    <span className="text-xs text-destructive">
                                        {errors.note}
                                    </span>
                                ) : null}
                            </label>

                            {errors.user_id ? (
                                <p className="mt-2 text-xs text-destructive">
                                    {errors.user_id}
                                </p>
                            ) : null}

                            <div className="mt-5 flex flex-wrap justify-between gap-2">
                                {selectedRecord ? (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => {
                                            clearRecord(selectedRecord);
                                            closeEditor();
                                        }}
                                    >
                                        未設定に戻す
                                    </Button>
                                ) : (
                                    <span />
                                )}
                                <Button type="submit" disabled={processing}>
                                    {processing ? processingLabel : submitLabel}
                                </Button>
                            </div>
                        </form>
                    </div>
                ) : null}
            </div>
        </>
    );
}

AttendanceRecordIndex.layout = {
    breadcrumbs: [
        {
            title: '出勤管理',
            href: attendanceRecordIndex(),
        },
    ],
};
