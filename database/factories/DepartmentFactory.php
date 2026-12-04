<?php

namespace Database\Factories;

use App\Models\Department;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Department>
 */
class DepartmentFactory extends Factory
{
    /**
     * Counted, not drawn from faker's word list: that list holds about 180 words, so the 182nd
     * department threw "Maximum retries of 10000 reached" and left the batch half written
     * (review 8, M2). The counter starts after whatever is already in the database.
     */
    private static ?int $next = null;

    public function definition(): array
    {
        self::$next ??= (int) Department::query()->count();
        $n = ++self::$next;

        return [
            'code' => sprintf('D%03d', $n % 1000),
            'name' => 'Department '.$n,
        ];
    }
}
