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
            self::DepartmentHead => 'Department Head',
            self::TeamLead => 'Team Lead',
            self::Employee => 'Employee',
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
     * Rota planners: HR for the whole company, heads and leads for their own department.
     */
    public function canManageShifts(): bool
    {
        return in_array($this, [self::HrAdmin, self::DepartmentHead, self::TeamLead], true);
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
        return collect(self::cases())->mapWithKeys(fn (self $role) => [$role->value => $role->label()])->all();
    }
}
