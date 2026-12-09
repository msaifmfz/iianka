<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\UpdateAttendanceExportOrderRequest;
use App\Services\AttendanceExportOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class AttendanceExportOrderController extends Controller
{
    public function update(UpdateAttendanceExportOrderRequest $request, AttendanceExportOrder $order): RedirectResponse
    {
        $orderedIds = $request->orderedIds();
        $order->save($orderedIds);

        $this->auditSuccess(
            'attendance_export_order.updated',
            'The shared attendance export order was updated.',
            metadata: ['ordered_ids' => $orderedIds],
        );
        $this->flashToast('Excelの出力順を保存しました。');

        return back();
    }

    public function destroy(AttendanceExportOrder $order): RedirectResponse
    {
        Gate::authorize('manage-content');

        $order->reset();

        $this->auditSuccess('attendance_export_order.reset', 'The shared attendance export order was reset.');
        $this->flashToast('Excelの出力順を名前順に戻しました。');

        return back();
    }
}
