<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use App\Services\MonthlyRecap;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;
use ZipArchive;

/**
 * Monthly attendance recap. Test clock: Tuesday 10 Nov 2026, so November is counted up to
 * Monday 9 Nov: working days 2-6 and 9 Nov = 6 (no holidays in November 2026).
 */
class MonthlyRecapTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    private function day(Employee $e, string $date, string $in = '08:00', ?string $out = '17:00'): void
    {
        Attendance::create(['employee_id' => $e->id, 'date' => $date, 'clock_in' => "$date $in:00", 'clock_out' => $out ? "$date $out:00" : null]);
    }

    /** Ani: perfect but late once, forgot to clock out once, worked a Sunday. Budi: 2 of 6. Citra joined on the 5th, Dodi left on the 3rd. */
    private function november(): array
    {
        $dept = Department::factory()->create(['name' => 'Kebun Utara']);
        $other = Department::factory()->create(['name' => 'Kantor Pusat']);
        $ani = Employee::factory()->create(['name' => 'Ani Lestari', 'join_date' => '2025-01-06', 'department_id' => $dept->id]);
        $budi = Employee::factory()->create(['name' => 'Budi Santoso', 'join_date' => '2025-01-06', 'department_id' => $other->id]);
        $citra = Employee::factory()->create(['name' => 'Citra Dewi', 'join_date' => '2026-11-05', 'department_id' => $dept->id]);
        $dodi = Employee::factory()->left('2026-11-03')->create(['name' => 'Dodi Pratama', 'department_id' => $dept->id]);
        Employee::factory()->create(['name' => 'Eko Baru', 'join_date' => '2026-12-01']);
        Employee::factory()->left('2026-10-30')->create(['name' => 'Fajar Lama']);

        foreach (['2026-11-02', '2026-11-04', '2026-11-05', '2026-11-09'] as $d) {
            $this->day($ani, $d);
        }
        $this->day($ani, '2026-11-03', '08:15');            // 15 minutes late
        $this->day($ani, '2026-11-06', '08:00', null);      // no clock out
        $this->day($ani, '2026-11-08', '09:00', '13:00');   // Sunday
        $this->day($ani, '2026-11-10', '07:50', null);      // today: not counted yet
        $this->day($budi, '2026-11-02');
        $this->day($budi, '2026-11-03');

        return compact('dept', 'ani', 'budi', 'citra', 'dodi');
    }

    private function recap(?int $dept = null, string $month = '2026-11-01'): array
    {
        return app(MonthlyRecap::class)->forMonth(CarbonImmutable::parse($month), $dept);
    }

    private function row(array $recap, string $name): array
    {
        return collect($recap['rows'])->first(fn ($r) => $r['employee']->name === $name);
    }

    // ----- the numbers -----

    public function test_totals_per_employee(): void
    {
        $this->november();
        $r = $this->recap();

        $this->assertSame('2026-11-09', $r['until']->toDateString());
        $this->assertSame(['Ani Lestari', 'Budi Santoso', 'Citra Dewi', 'Dodi Pratama'], array_map(fn ($x) => $x['employee']->name, $r['rows']));

        $ani = $this->row($r, 'Ani Lestari');
        $this->assertSame([6, 6, 1, 15, 0, 1, 1, 100], [$ani['work_days'], $ani['present'], $ani['late_count'], $ani['late_minutes'],
            $ani['absent'], $ani['worked_off'], $ani['no_clock_out'], $ani['rate']]);
        $this->assertSame(48.8, $ani['hours']);   // 4 x 9.0 + 8.8 (from 08:15) + 4.0 (Sunday); the day without a clock out adds nothing

        $budi = $this->row($r, 'Budi Santoso');
        $this->assertSame([6, 2, 4, 33], [$budi['work_days'], $budi['present'], $budi['absent'], $budi['rate']]);

        $citra = $this->row($r, 'Citra Dewi');   // joined Thursday 5 Nov: 5, 6, 9
        $this->assertSame([3, 0, 3], [$citra['work_days'], $citra['present'], $citra['absent']]);

        $dodi = $this->row($r, 'Dodi Pratama');  // last day Tuesday 3 Nov: 2, 3
        $this->assertSame([2, 2], [$dodi['work_days'], $dodi['absent']]);

        $this->assertSame(['work_days' => 17, 'present' => 8, 'late_count' => 1, 'late_minutes' => 15, 'absent' => 9,
            'leave' => 0, 'sick' => 0, 'permit' => 0, 'overtime' => 0.0, 'rate' => 47], $r['totals']);
    }

    public function test_daily_codes(): void
    {
        $this->november();
        $r = $this->recap();

        $ani = $this->row($r, 'Ani Lestari')['codes'];
        $this->assertSame(['-', 'H', 'T', 'H', 'H', 'H', '-', 'L', 'H', ''], array_values(array_slice($ani, 0, 10, true)));

        $citra = $this->row($r, 'Citra Dewi')['codes'];
        $this->assertSame(['', '', '', '', 'A', 'A', '-', '-', 'A'], array_values(array_slice($citra, 0, 9, true)));

        $dodi = $this->row($r, 'Dodi Pratama')['codes'];
        $this->assertSame(['-', 'A', 'A', '', ''], array_values(array_slice($dodi, 0, 5, true)));
    }

    public function test_holidays_are_not_work_days_and_working_on_one_is_l(): void
    {
        $e = Employee::factory()->create(['name' => 'Satpam', 'join_date' => '2025-01-06']);
        $this->day($e, '2026-08-17', '07:00', '15:00');   // Proklamasi Kemerdekaan (Monday)

        $r = $this->recap(null, '2026-08-01');
        $row = $this->row($r, 'Satpam');

        $this->assertSame(19, MonthlyRecap::calendarWorkDays(CarbonImmutable::parse('2026-08-01')));   // 21 weekdays - 17 & 25 Aug
        $this->assertSame([19, 0, 19, 1], [$row['work_days'], $row['present'], $row['absent'], $row['worked_off']]);
        $this->assertSame('L', $row['codes'][17]);
        $this->assertSame('-', $row['codes'][25]);
        $this->assertSame('2026-08-31', $r['until']->toDateString());   // a past month counts to its last day
    }

    public function test_nothing_is_counted_on_the_first_of_the_month(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00'));
        Employee::factory()->create(['name' => 'Ani', 'join_date' => '2025-01-06']);

        $r = $this->recap(null, '2026-12-01');
        $this->assertNull($r['until']);
        $this->assertSame([0, 0, null], [$r['rows'][0]['work_days'], $r['rows'][0]['absent'], $r['rows'][0]['rate']]);
    }

    public function test_department_filter_and_query_count(): void
    {
        $data = $this->november();
        Employee::factory()->count(30)->create(['join_date' => '2025-01-06']);

        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });
        $r = $this->recap($data['dept']->id);
        $this->assertLessThan(8, $queries);   // employees + departments + one attendance query, not one per person

        $this->assertSame(['Ani Lestari', 'Citra Dewi', 'Dodi Pratama'], array_map(fn ($x) => $x['employee']->name, $r['rows']));
    }

    // ----- the page -----

    public function test_page_shows_the_recap_and_the_day_grid(): void
    {
        $this->november();
        $this->actingAs(User::factory()->viewer()->create());

        $this->get(route('attendance.recap'))->assertOk()
            ->assertSee('November 2026')->assertSee('counted up to 09 Nov 2026')
            ->assertSee('Ani Lestari')->assertSee('47%');

        Livewire::test('pages::attendance.recap')
            ->assertDontSeeHtml('px-0!')                    // no day columns yet
            ->set('showDays', true)->assertSeeHtml('px-0!')->assertSee('Show days (1-30)')
            ->set('search', 'budi')->assertSee('Budi Santoso')->assertDontSee('Ani Lestari');
    }

    public function test_month_navigation_never_goes_into_the_future(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::attendance.recap')
            ->assertSet('month', '2026-11')
            ->call('shiftMonth', 1)->assertSet('month', '2026-11')
            ->call('shiftMonth', -1)->assertSet('month', '2026-10')->assertSee('October 2026')
            ->set('month', '2027-05')->assertSet('month', '2026-11')
            ->set('month', 'abc')->assertSet('month', '2026-11')
            ->set('month', '2026-02')->assertSet('month', '2026-02');
    }

    // ----- the Excel export -----

    public function test_export_has_the_grid_and_totals(): void
    {
        $this->november();
        $this->actingAs(User::factory()->viewer()->create());

        $response = $this->get(route('attendance.recap.export', ['month' => '2026-11']));
        $response->assertOk()->assertDownload('attendance-recap-2026-11.xlsx');
        $this->tempFiles[] = $path = $response->getFile()->getPathname();

        $reader = new Reader;
        $reader->open($path);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }
        $reader->close();

        $this->assertStringContainsString('November 2026 (counted up to 09 Nov 2026)', $rows[0][0]);
        $this->assertSame(['Employee number', 'Name', 'Department', '1', '2', '3'], array_slice($rows[1], 0, 6));
        $this->assertSame('Work days', $rows[1][33]);   // after the 30 day columns

        $ani = collect($rows)->first(fn ($r) => ($r[1] ?? null) === 'Ani Lestari');
        $this->assertSame(['-', 'H', 'T'], array_slice($ani, 3, 3));
        // work days, present, late, late min, absent, leave, sick, permission, day off worked, no clock out
        $this->assertSame([6, 6, 1, 15, 0, 0, 0, 0, 1, 1], array_map('intval', array_slice($ani, 33, 10)));
        $this->assertStringContainsString('Legend', end($rows)[0]);
    }

    public function test_export_filters_by_department_and_writes_names_as_text(): void
    {
        $data = $this->november();
        $data['ani']->update(['name' => '=HYPERLINK("http://evil.test","x")']);
        $this->actingAs(User::factory()->create());

        $response = $this->get(route('attendance.recap.export', ['month' => '2026-11', 'department' => $data['dept']->id]));
        $this->tempFiles[] = $path = $response->getFile()->getPathname();

        $zip = new ZipArchive;
        $zip->open($path);
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        $this->assertStringNotContainsString('<f>', $xml);
        $this->assertStringContainsString('HYPERLINK', $xml);
        $this->assertStringNotContainsString('Budi Santoso', $xml);   // other department
    }

    public function test_export_refuses_a_future_or_bad_month(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('attendance.recap.export', ['month' => '2027-01']))->assertRedirect(route('attendance.recap'))->assertSessionHas('export_error');
        $this->get(route('attendance.recap.export', ['month' => '2026-13']))->assertRedirect(route('attendance.recap'));
        $this->get(route('attendance.recap.export', ['month' => 'nope']))->assertRedirect(route('attendance.recap'));
    }

    public function test_guests_cannot_see_the_recap(): void
    {
        $this->get(route('attendance.recap'))->assertRedirect(route('login'));
        $this->get(route('attendance.recap.export'))->assertRedirect(route('login'));
    }
}
