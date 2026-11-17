<?php

namespace Database\Seeders;

use App\Models\LeaveType;
use Illuminate\Database\Seeder;

/**
 * The leave types the law gives every worker, with the numbers from UU 27/2026 (in force
 * 28 Oct 2026) and UU 4/2024 (KIA). Loaded by the migration, so every install has them.
 * Running it again updates the legal numbers and keeps anything else HR changed.
 * Sources: docs/research/14-leave-rules-and-design.md §2.
 */
class LeaveTypeSeeder extends Seeder
{
    /**
     * code => [name, recap code, paid %, uses balance, unit, max days per request,
     *          needs a doctor's letter, gender, half day allowed, legal basis]
     *
     * @var array<string, array{0: string, 1: string, 2: int, 3: bool, 4: string, 5: ?int, 6: bool, 7: ?string, 8: bool, 9: string}>
     */
    public const OFFICIAL = [
        'annual' => ['Annual leave (cuti tahunan)', 'C', 100, true, 'working', null, false, null, true, 'UU 27/2026 Ps 118(5), 123(1)'],
        'long_rest' => ['Long rest (istirahat panjang)', 'C', 100, true, 'calendar', null, false, null, false, 'UU 27/2026 Ps 118(2)c, (4)'],
        'sick' => ['Sick (sakit)', 'S', 100, false, 'working', null, true, null, false, 'UU 27/2026 Ps 149(2)a, (3)'],
        'menstrual' => ['Menstrual leave (cuti haid)', 'S', 100, false, 'working', 2, false, 'F', false, 'UU 27/2026 Ps 120, 149(2)b'],
        'maternity' => ['Maternity leave (cuti melahirkan)', 'C', 100, false, 'calendar', null, false, 'F', false, 'UU 27/2026 Ps 121, 123; UU 4/2024 Ps 4-5'],
        'miscarriage' => ['Miscarriage rest (istirahat keguguran)', 'C', 100, false, 'calendar', null, true, 'F', false, 'UU 27/2026 Ps 121(4), 123(2)'],
        'paternity' => ['Paternity leave (pendampingan istri)', 'C', 100, false, 'working', 5, false, 'M', false, 'UU 27/2026 Ps 124, 149(4)e'],
        'marriage' => ['Own wedding', 'I', 100, false, 'working', 3, false, null, false, 'UU 27/2026 Ps 149(4)a'],
        'child_marriage' => ["Child's wedding", 'I', 100, false, 'working', 2, false, null, false, 'UU 27/2026 Ps 149(4)b'],
        'circumcision' => ["Child's circumcision", 'I', 100, false, 'working', 2, false, null, false, 'UU 27/2026 Ps 149(4)c'],
        'baptism' => ["Child's baptism", 'I', 100, false, 'working', 2, false, null, false, 'UU 27/2026 Ps 149(4)d'],
        'bereavement' => ['Death of spouse, parent, in-law, child or child-in-law', 'I', 100, false, 'working', 2, false, null, false, 'UU 27/2026 Ps 149(4)f'],
        'household_death' => ['Death of a household member', 'I', 100, false, 'working', 1, false, null, false, 'UU 27/2026 Ps 149(4)g'],
        'paid_duty' => ['Paid duty (state, religious, union, training)', 'I', 100, false, 'working', null, false, null, false, 'UU 27/2026 Ps 149(2)d, e, h, i'],
        'unpaid' => ['Unpaid leave (izin tanpa upah)', 'I', 0, false, 'working', null, false, null, true, 'UU 27/2026 elucidation Ps 118(1)b'],
    ];

    public function run(): void
    {
        $sort = 0;
        foreach (self::OFFICIAL as $code => [$name, $recap, $paid, $balance, $unit, $max, $attachment, $gender, $halfDay, $law]) {
            LeaveType::updateOrCreate(['code' => $code], [
                'name' => $name,
                'recap_code' => $recap,
                'paid_percent' => $paid,
                'uses_balance' => $balance,
                'unit' => $unit,
                'max_days' => $max,
                'requires_attachment' => $attachment,
                'gender' => $gender,
                'half_day' => $halfDay,
                'law' => $law,
                'sort' => $sort += 10,
            ]);
        }
    }
}
