<?php

namespace Database\Seeders;

use App\Models\Department;
use Illuminate\Database\Seeder;

class DepartmentSeeder extends Seeder
{
    public function run(): void
    {
        $departments = [
            'HR' => 'Human Resources',
            'FIN' => 'Finance & Accounting',
            'IT' => 'Information Technology',
            'OPS' => 'Plantation Operations',
            'SCM' => 'Supply Chain',
            'LGL' => 'Legal & Compliance',
        ];

        foreach ($departments as $code => $name) {
            Department::firstOrCreate(['code' => $code], ['name' => $name]);
        }
    }
}
