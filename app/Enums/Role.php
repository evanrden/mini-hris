<?php

namespace App\Enums;

/**
 * Who may do what. Kept small on purpose; real HRIS products add per-module permissions and
 * approval roles (manager, payroll) on top of this, which comes with the leave and payroll steps.
 *
 *  - admin:  everything, including adding users
 *  - hr:     manage employees, departments and attendance, and see salaries
 *  - viewer: read-only, salaries hidden (e.g. a line manager, or the public demo login)
 */
enum Role: string
{
    case Admin = 'admin';
    case Hr = 'hr';
    case Viewer = 'viewer';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Hr => 'HR',
            self::Viewer => 'Viewer (read-only)',
        };
    }

    /** Add, edit and remove employees, departments and attendance. */
    public function canManage(): bool
    {
        return $this !== self::Viewer;
    }

    /** Salaries are personal data (UU PDP 27/2022): only HR needs them. */
    public function canSeeSalary(): bool
    {
        return $this !== self::Viewer;
    }
}
