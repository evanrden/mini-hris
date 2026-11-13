<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        // Local demo logins. The factory sets the password to "password".
        User::factory()->admin()->create([
            'name' => 'Evan Arden Goenawan',
            'email' => 'admin@mini-hris.test',
        ]);
        User::factory()->viewer()->create([
            'name' => 'Demo Viewer',
            'email' => 'viewer@mini-hris.test',
        ]);

        $this->call([
            DepartmentSeeder::class,
            EmployeeSeeder::class,
            AttendanceSeeder::class,
        ]);
    }
}
