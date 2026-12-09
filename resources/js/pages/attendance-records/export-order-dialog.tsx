import { arrayMove } from '@dnd-kit/sortable';
import { router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, ListOrdered } from 'lucide-react';
import { useState } from 'react';
import {
    destroy as resetExportOrder,
    update as updateExportOrder,
} from '@/actions/App/Http/Controllers/AttendanceExportOrderController';
import SortableOrderList from '@/components/sortable-order-list';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { fieldOrElementError } from '@/lib/validation';

type ExportUser = {
    id: number;
    name: string;
};

export type ExportOrder = {
    custom: boolean;
    users: ExportUser[];
};

function userId(user: ExportUser) {
    return user.id;
}

function userName(user: ExportUser) {
    return user.name;
}

export default function ExportOrderDialog({ custom, users }: ExportOrder) {
    const [open, setOpen] = useState(false);
    const [pendingUsers, setPendingUsers] = useState<ExportUser[] | null>(null);
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string>();
    const orderedUsers = pendingUsers ?? users;
    const changed = orderedUsers.some(
        (user, index) => user.id !== users[index]?.id,
    );

    function handleOpenChange(nextOpen: boolean) {
        if (processing) {
            return;
        }

        setOpen(nextOpen);
        setPendingUsers(null);
        setError(undefined);
    }

    function reorder(nextUsers: ExportUser[]) {
        setPendingUsers(nextUsers);
        setError(undefined);
    }

    function submit(reset: boolean) {
        setProcessing(true);
        setError(undefined);

        router.visit(reset ? resetExportOrder() : updateExportOrder(), {
            data: reset ? {} : { ordered_ids: orderedUsers.map(userId) },
            preserveScroll: true,
            preserveState: true,
            onError: (errors) => {
                setError(
                    fieldOrElementError(errors, 'ordered_ids') ??
                        '出力順を変更できませんでした。',
                );
            },
            onFinish: () => setProcessing(false),
            onSuccess: () => {
                setOpen(false);
                setPendingUsers(null);
            },
        });
    }

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogTrigger asChild>
                <Button type="button" variant="outline">
                    <ListOrdered className="size-4" />
                    出力順を変更
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90dvh] grid-rows-[auto_minmax(0,1fr)_auto]">
                <DialogHeader>
                    <DialogTitle>Excelの出力順</DialogTitle>
                    <DialogDescription>
                        ドラッグまたは上下ボタンで、Excelの左から右への列順を変更できます。設定は全員・全期間で共通です。
                    </DialogDescription>
                </DialogHeader>
                <div className="space-y-2 overflow-y-auto pr-1">
                    {error && (
                        <p role="alert" className="text-sm text-destructive">
                            {error}
                        </p>
                    )}
                    <SortableOrderList
                        className="space-y-2"
                        disabled={processing}
                        emptyState={
                            <p className="text-sm text-muted-foreground">
                                並べ替えできるユーザーがいません。
                            </p>
                        }
                        getId={userId}
                        getLabel={userName}
                        items={orderedUsers}
                        onReorder={reorder}
                        renderItem={(
                            user,
                            { dragHandle, index, isDragging },
                        ) => (
                            <div
                                className={cn(
                                    'flex items-center gap-2 rounded-lg border bg-background p-2',
                                    isDragging &&
                                        'shadow-lg ring-2 ring-ring/20',
                                )}
                            >
                                {dragHandle}
                                <span className="min-w-6 text-right text-sm text-muted-foreground tabular-nums">
                                    {index + 1}.
                                </span>
                                <span className="min-w-0 flex-1 text-sm font-medium wrap-break-word">
                                    {user.name}
                                </span>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    aria-label={`${user.name}を上へ移動`}
                                    disabled={processing || index === 0}
                                    onClick={() =>
                                        reorder(
                                            arrayMove(
                                                orderedUsers,
                                                index,
                                                index - 1,
                                            ),
                                        )
                                    }
                                >
                                    <ArrowUp className="size-4" />
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    aria-label={`${user.name}を下へ移動`}
                                    disabled={
                                        processing ||
                                        index === orderedUsers.length - 1
                                    }
                                    onClick={() =>
                                        reorder(
                                            arrayMove(
                                                orderedUsers,
                                                index,
                                                index + 1,
                                            ),
                                        )
                                    }
                                >
                                    <ArrowDown className="size-4" />
                                </Button>
                            </div>
                        )}
                    />
                </div>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        disabled={processing || !custom}
                        onClick={() => submit(true)}
                    >
                        名前順に戻す
                    </Button>
                    <Button
                        type="button"
                        disabled={processing || !changed}
                        onClick={() => submit(false)}
                    >
                        出力順を保存
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
