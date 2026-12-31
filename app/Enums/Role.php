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
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $role) => [$role->value => $role->label()])->all();
    }
}
