<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesScheduleReturnTo;
use App\Http\Requests\StoreCleaningDutyRuleRequest;
use App\Http\Requests\UpdateCleaningDutyRuleRequest;
use App\Models\CleaningDutyRule;
use App\Services\ScheduleFormOptionsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CleaningDutyRuleController extends Controller
{
    use HandlesScheduleReturnTo;

    public function __construct(private readonly ScheduleFormOptionsService $scheduleFormOptions) {}

    public function index(Request $request): Response
    {
        Gate::authorize('view-all-content');

        $rules = CleaningDutyRule::query()
            ->with('assignedUsers:id,name,email')
            ->orderBy('weekday')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return Inertia::render('cleaning-duty-rules/index', [
            'rules' => $this->rulePayload($rules),
            'canManage' => $request->user()->canManageContent(),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('manage-content');

        return Inertia::render('cleaning-duty-rules/form', [
            'rule' => null,
            ...$this->formOptions(collect()),
        ]);
    }

    public function store(StoreCleaningDutyRuleRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $rule = DB::transaction(function () use ($request, $validated): CleaningDutyRule {
            $rule = CleaningDutyRule::create($this->ruleAttributes($validated));
            $rule->assignedUsers()->sync($request->input('assigned_user_ids', []));

            return $rule;
        });

        $this->auditSuccess('cleaning_duty_rules.created', 'A cleaning duty rule was created.', $rule, [
            'assigned_user_ids' => $request->input('assigned_user_ids', []),
        ]);

        $this->flashToast('掃除当番設定を作成しました。', resource: [
            'type' => 'cleaning_duty_rule',
            'id' => $rule->id,
            'action' => 'created',
            'label' => $rule->label,
        ]);

        return redirect()
            ->route('cleaning-duty-rules.index');
    }

    public function show(Request $request, CleaningDutyRule $cleaningDutyRule): Response
    {
        $cleaningDutyRule->load('assignedUsers:id,name,email,deactivated_at');
        $scheduledOn = $this->scheduledOn($request);

        return Inertia::render('cleaning-duty-rules/show', [
            'rule' => $this->rulePayload(collect([$cleaningDutyRule]), $scheduledOn)->first(),
            'canManage' => $request->user()?->canManageContent() === true,
            'returnTo' => $this->returnTo($request),
            'scheduledOn' => $scheduledOn,
        ]);
    }

    public function edit(CleaningDutyRule $cleaningDutyRule): Response
    {
        Gate::authorize('manage-content');

        $cleaningDutyRule->load('assignedUsers:id,name,email');

        return Inertia::render('cleaning-duty-rules/form', [
            'rule' => $this->rulePayload(collect([$cleaningDutyRule]))->first(),
            ...$this->formOptions($cleaningDutyRule->assignedUsers->pluck('id')),
        ]);
    }

    public function update(UpdateCleaningDutyRuleRequest $request, CleaningDutyRule $cleaningDutyRule): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($request, $validated, $cleaningDutyRule): void {
            $cleaningDutyRule->update($this->ruleAttributes($validated));
            $cleaningDutyRule->assignedUsers()->sync($request->input('assigned_user_ids', []));
        });

        $this->auditSuccess('cleaning_duty_rules.updated', 'A cleaning duty rule was updated.', $cleaningDutyRule, [
            'changed' => array_values(array_diff(array_keys($cleaningDutyRule->getChanges()), ['updated_at'])),
            'assigned_user_ids' => $request->input('assigned_user_ids', []),
        ]);

        $this->flashToast('掃除当番設定を修正しました。', resource: [
            'type' => 'cleaning_duty_rule',
            'id' => $cleaningDutyRule->id,
            'action' => 'updated',
            'label' => $cleaningDutyRule->label,
        ]);

        return redirect()
            ->route('cleaning-duty-rules.index');
    }

    public function destroy(CleaningDutyRule $cleaningDutyRule): RedirectResponse
    {
        Gate::authorize('manage-content');

        $this->auditSuccess('cleaning_duty_rules.deleted', 'A cleaning duty rule was deleted.', $cleaningDutyRule);

        $cleaningDutyRule->delete();

        $this->flashToast('掃除当番設定を削除しました。');

        return redirect()
            ->route('cleaning-duty-rules.index');
    }

    /**
     * @return list<string>
     */
    protected function allowedReturnToPrefixes(): array
    {
        return ['/construction-schedules'];
    }

    private function scheduledOn(Request $request): ?string
    {
        $scheduledOn = $request->query('scheduled_on');

        return is_string($scheduledOn) && Carbon::canBeCreatedFromFormat($scheduledOn, 'Y-m-d')
            ? $scheduledOn
            : null;
    }

    /**
     * @param  Collection<int, int>  $selectedUserIds
     * @return array<string, mixed>
     */
    private function formOptions(Collection $selectedUserIds): array
    {
        return [
            'users' => $this->scheduleFormOptions->staffPayload(
                $this->scheduleFormOptions->userOptions($selectedUserIds, includeHidden: true)
            ),
            'weekdayOptions' => collect(CleaningDutyRule::WEEKDAY_LABELS)
                ->map(fn (string $label, int $value): array => [
                    'value' => $value,
                    'label' => $label,
                ])
                ->values(),
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function ruleAttributes(array $validated): array
    {
        return [
            'weekday' => $validated['weekday'],
            'label' => $validated['label'] ?? '掃除当番',
            'location' => $validated['location'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
            'sort_order' => $validated['sort_order'] ?? 0,
        ];
    }

    /**
     * @param  Collection<int, CleaningDutyRule>  $rules
     * @return Collection<int, array<string, mixed>>
     */
    private function rulePayload(Collection $rules, ?string $scheduledOn = null): Collection
    {
        return $rules->map(fn (CleaningDutyRule $rule): array => [
            'id' => $rule->id,
            'weekday' => $rule->weekday,
            'weekday_label' => $rule->weekdayLabel(),
            'label' => $rule->label,
            'location' => $rule->location,
            'notes' => $rule->notes,
            'is_active' => $rule->is_active,
            'sort_order' => $rule->sort_order,
            'assigned_users' => $this->scheduleFormOptions->userPayload(
                $scheduledOn === null ? $rule->assignedUsers : $rule->assignedUsersOn($scheduledOn)
            ),
        ])->values();
    }
}
