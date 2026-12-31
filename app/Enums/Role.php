<?php

namespace App\Enums;

enum Role: string
{
    case SuperAdmin = 'super_admin';
    case HrAdmin = 'hr_admin';
    case DepartmentHead = 'department_head';
    case TeamLead = 'team_lead';
    case Employee = 'employee';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::HrAdmin => 'HR Admin',
            self::DepartmentHead => 'Manager',
            self::TeamLead => 'Team Lead',
            self::Employee => 'Employee',
        };
    }

    /**
     * What the role can do, in one line, for the add/edit employee form.
     */
    public function description(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Owns the account: everything, including other admins.',
            self::HrAdmin => 'Runs HR for the whole company: people, leave, settings.',
            self::DepartmentHead => 'Manages their department: rota, approvals, passwords, reports.',
            self::TeamLead => 'Manages employees in their department: rota, approvals, tasks.',
            self::Employee => 'Clocks in, sees their shifts, requests time off.',
        };
    }

    /**
     * Admins see and manage the whole company.
     */
    public function isAdmin(): bool
    {
        return in_array($this, [self::SuperAdmin, self::HrAdmin], true);
    }

    /**
     * Managers approve and assign work for their own department.
     */
    public function isManager(): bool
    {
        return $this->isAdmin() || in_array($this, [self::DepartmentHead, self::TeamLead], true);
    }

    /**
     * Rota planners: admins for the whole company, heads and leads for their own department.
     */
    public function canManageShifts(): bool
    {
        return $this->isManager();
    }

    /**
     * Rank used to stop people from managing anyone above them.
     */
    public function rank(): int
    {
        return match ($this) {
            self::SuperAdmin => 5,
            self::HrAdmin => 4,
            self::DepartmentHead => 3,
            self::TeamLead => 2,
            self::Employee => 1,
        };
    }

    /**
     * Roles the given user is allowed to hand out. Only a super admin can create another one.
     *
     * @return array<string, string>
     */
    public static function assignableBy(self $assigner): array
    {
        return collect(self::options())
            ->reject(fn (string $label, string $value) => $value === self::SuperAdmin->value && $assigner !== self::SuperAdmin)
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->sortBy(fn (self $role) => $role->rank())
            ->mapWithKeys(fn (self $role) => [$role->value => $role->label()])
            ->all();
    }
}
