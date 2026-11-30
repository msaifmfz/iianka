<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\InternalNotice;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Override;

class UpdateInternalNoticeRequest extends FormRequest
{
    #[Override]
    protected function prepareForValidation(): void
    {
        foreach (['time_note', 'location', 'memo'] as $field) {
            if ($this->has($field)) {
                $value = trim((string) $this->input($field));

                $this->merge([$field => $value === '' ? null : $value]);
            }
        }
    }

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->canManageContent() === true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $internalNotice = $this->route('internal_notice');
        $existingUserIds = $internalNotice instanceof InternalNotice
            ? $internalNotice->assignedUsers()->pluck('users.id')->all()
            : [];

        return [
            'scheduled_on' => ['required', 'date'],
            'starts_at' => ['nullable', 'date_format:H:i'],
            'ends_at' => ['nullable', 'date_format:H:i', 'after_or_equal:starts_at'],
            'time_note' => ['nullable', 'string', 'max:255'],
            'title' => ['required', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
            'content' => ['required', 'string'],
            'memo' => ['nullable', 'string'],
            'assigned_user_ids' => ['nullable', 'array'],
            'assigned_user_ids.*' => ['integer', User::assignableIdRule($existingUserIds)],
        ];
    }
}
