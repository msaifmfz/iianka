<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\AttendanceExportOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Override;

class UpdateAttendanceExportOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canManageContent() === true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'ordered_ids' => ['required', 'array', 'list'],
            'ordered_ids.*' => ['bail', 'required', 'integer', 'min:1', 'distinct'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(AttendanceExportOrder $order): array
    {
        return [
            function (Validator $validator) use ($order): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $orderedIds = $this->orderedIds();

                if ($order->configurableUsers()->whereKey($orderedIds)->count() !== count($orderedIds)) {
                    $validator->errors()->add('ordered_ids', '出力順を変更できるユーザーを選択してください。');
                }
            },
        ];
    }

    /** @return list<int> */
    public function orderedIds(): array
    {
        /** @var list<int|numeric-string> $orderedIds */
        $orderedIds = $this->input('ordered_ids');

        return array_map(intval(...), $orderedIds);
    }

    /** @return array<string, string> */
    #[Override]
    public function attributes(): array
    {
        return [
            'ordered_ids' => '出力順',
            'ordered_ids.*' => 'ユーザー',
        ];
    }
}
