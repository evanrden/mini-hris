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
        // Demo data with known passwords: never on a real (production) install, unless it is
        // a public demo (HRIS_DEMO=true).
        if (app()->isProduction() && ! config('hris.demo')) {
            $this->command?->warn('Skipped the demo data: this is production. Create logins with php artisan hris:user.');

            return;
        }

        // Seeding twice would duplicate the demo data (and fail on the demo emails).
        if (User::where('email', 'admin@mini-hris.test')->exists()) {
            $this->command?->warn('The demo data is already there. To start over: php artisan migrate:fresh --seed');

            return;
        }

        // The same demo company on every fresh seed, so the README's screenshots and numbers match
        // what someone gets after setting it up (dates still follow today).
        fake()->seed(2026);

        // Demo logins. The factory sets the password to "password".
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
            LeaveSeeder::class,
            OvertimeSeeder::class,
            PayrollSeeder::class,
        ]);
    }
}
