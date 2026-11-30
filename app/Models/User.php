<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\UserRole;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Override;

/**
 * @property UserRole $role
 * @property CarbonImmutable|null $deactivated_at
 * @property int $auth_version
 */
#[Fillable(['name', 'login_id', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'auth_version'])]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    #[Override]
    protected $attributes = ['auth_version' => 0];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_hidden_from_workers' => 'boolean',
            'two_factor_confirmed_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'auth_version' => 'integer',
        ];
    }

    public function isActive(): bool
    {
        return $this->deactivated_at === null;
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function canManageUsers(): bool
    {
        return $this->isActive() && $this->isAdmin();
    }

    public function canManageStocks(): bool
    {
        return in_array($this->role, [UserRole::Admin, UserRole::Editor], true);
    }

    public function canManageContent(): bool
    {
        return in_array($this->role, [UserRole::Admin, UserRole::Editor], true);
    }

    public function canViewAllContent(): bool
    {
        return in_array($this->role, [UserRole::Admin, UserRole::Editor, UserRole::Viewer], true);
    }

    public function canViewAuditLogs(): bool
    {
        return $this->isAdmin();
    }

    /** @param Builder<User> $query */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereNull('deactivated_at');
    }

    /** @param list<int> $existingUserIds */
    public static function assignableIdRule(array $existingUserIds = []): Exists
    {
        return Rule::exists(self::class, 'id')
            ->where(fn (QueryBuilder $query) => $query->where(
                fn (QueryBuilder $query) => $query
                    ->whereNull('deactivated_at')
                    ->orWhereIn('id', $existingUserIds)
            ));
    }

    /**
     * @param  Builder<User>  $query
     */
    #[Scope]
    protected function visibleToWorkers(Builder $query): void
    {
        $query->where('is_hidden_from_workers', false);
    }

    /**
     * @param  Builder<User>  $query
     */
    #[Scope]
    protected function assignableAsReceptionHandler(Builder $query): void
    {
        self::assignableReceptionHandlerConstraint($query);
    }

    /**
     * The "assignable as a reception handler" predicate, shared by the
     * {@see assignableAsReceptionHandler} scope and the assignee validation rule.
     * The rule runs on a base query builder (no Eloquent scopes), so this accepts
     * either builder type.
     *
     * @param  \Illuminate\Contracts\Database\Query\Builder|Builder  $query
     */
    public static function assignableReceptionHandlerConstraint(mixed $query): mixed
    {
        return $query->where('is_hidden_from_workers', false)->whereNull('deactivated_at');
    }

    /**
     * Normalize login IDs for case-insensitive authentication.
     */
    protected function setLoginIdAttribute(?string $value): void
    {
        $this->attributes['login_id'] = filled($value)
            ? Str::lower(trim($value))
            : null;
    }

    /**
     * Normalize email addresses for case-insensitive password resets.
     */
    protected function setEmailAttribute(?string $value): void
    {
        $this->attributes['email'] = filled($value)
            ? Str::lower(trim($value))
            : null;
    }

    /**
     * @return BelongsToMany<ConstructionSchedule, $this>
     */
    public function constructionSchedules(): BelongsToMany
    {
        return $this->belongsToMany(ConstructionSchedule::class)->withTimestamps();
    }

    /**
     * @return BelongsToMany<BusinessSchedule, $this>
     */
    public function businessSchedules(): BelongsToMany
    {
        return $this->belongsToMany(BusinessSchedule::class)->withTimestamps();
    }

    /**
     * @return BelongsToMany<InternalNotice, $this>
     */
    public function internalNotices(): BelongsToMany
    {
        return $this->belongsToMany(InternalNotice::class)->withTimestamps();
    }

    /**
     * @return BelongsToMany<CleaningDutyRule, $this>
     */
    public function cleaningDutyRules(): BelongsToMany
    {
        return $this->belongsToMany(CleaningDutyRule::class)->withTimestamps();
    }

    /**
     * @return HasMany<AttendanceRecord, $this>
     */
    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    /**
     * @return HasMany<ReceptionCase, $this>
     */
    public function receptionCases(): HasMany
    {
        return $this->hasMany(ReceptionCase::class, 'receptor_user_id');
    }

    /**
     * @return HasMany<ReceptionCase, $this>
     */
    public function assignedReceptionCases(): HasMany
    {
        return $this->hasMany(ReceptionCase::class, 'assigned_user_id');
    }
}
