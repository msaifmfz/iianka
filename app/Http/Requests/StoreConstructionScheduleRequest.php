<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Reception\Enums\ReceptionCaseStatus;
use App\Http\Requests\Concerns\ValidatesConstructionScheduleTiming;
use App\Http\Requests\Concerns\ValidatesGuideFileUploads;
use App\Http\Requests\Concerns\ValidatesScheduleNumber;
use App\Models\ConstructionSchedule;
use App\Models\ReceptionCase;
use App\Models\SiteGuideFile;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Override;

class StoreConstructionScheduleRequest extends FormRequest
{
    use ValidatesConstructionScheduleTiming;
    use ValidatesGuideFileUploads;
    use ValidatesScheduleNumber;

    #[Override]
    protected function prepareForValidation(): void
    {
        $this->prepareConstructionScheduleFieldsForValidation();
        $this->prepareScheduleNumberForValidation();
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
        return [
            'reception_case_id' => [
                'nullable',
                'integer',
                Rule::exists(ReceptionCase::class, 'id')->whereNot('status', ReceptionCaseStatus::Draft),
            ],
            'scheduled_on' => ['required', 'date'],
            'schedule_number' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date_format:H:i'],
            'ends_at' => ['nullable', 'date_format:H:i', 'after:starts_at'],
            'time_note' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::in(['scheduled', 'confirmed', 'postponed', 'canceled'])],
            'meeting_place' => ['nullable', 'string', 'max:255'],
            'personnel' => ['nullable', 'string', 'max:255'],
            'location' => ['required', 'string', 'max:255'],
            'site_region' => ['nullable', 'string', Rule::in(ConstructionSchedule::SITE_REGIONS)],
            'general_contractor' => ['nullable', 'string', 'max:255'],
            'person_in_charge' => ['nullable', 'string', 'max:255'],
            'content' => ['nullable', 'string'],
            'carry_out_note' => ['nullable', 'string'],
            'navigation_address' => ['nullable', 'string', 'max:255'],
            'assigned_user_ids' => ['nullable', 'array'],
            'assigned_user_ids.*' => ['integer', User::assignableIdRule()],
            'subcontractor_ids' => ['nullable', 'array'],
            'subcontractor_ids.*' => ['integer', 'exists:construction_subcontractors,id'],
            'new_subcontractors' => ['nullable', 'array'],
            'new_subcontractors.*.name' => ['required', 'string', 'max:255'],
            'new_subcontractors.*.phone' => ['nullable', 'string', 'max:255'],
            'site_guide_file_ids' => ['nullable', 'array'],
            'site_guide_file_ids.*' => ['integer', 'exists:site_guide_files,id'],
            'guide_files' => ['nullable', 'array'],
            'guide_files.*' => [
                ...$this->guideFileRules(),
            ],
            'guide_file_names' => ['nullable', 'array'],
            'guide_file_names.*' => ['nullable', 'string', 'max:255', 'distinct:strict', Rule::unique(SiteGuideFile::class, 'name')],
        ];
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    public function attributes(): array
    {
        return [
            'reception_case_id' => '受付案件',
            'location' => '現場名',
            'site_region' => '現場地域',
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            ...$this->constructionScheduleTimingAfterValidation(),
            ...$this->scheduleNumberAfterValidation(),
            ...$this->guideFileUploadAfterValidation(),
        ];
    }
}
