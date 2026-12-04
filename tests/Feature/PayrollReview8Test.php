<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\Payslip;
use App\Models\User;
use App\Services\PayrollService;
use Database\Seeders\AttendanceSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\EmployeeSeeder;
use Database\Seeders\LeaveSeeder;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Review 8: what two reviewers found in the review-7 fix batches themselves
 * (mini-hris-notes/code-reviews/review8-code.md and review8-data.md).
 */
class PayrollReview8Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-25 09:00:00');
    }

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    /** M1: a recalculation that shortens the run must not leave the user on an empty page. */
    public function test_the_payroll_list_goes_back_to_page_one_when_the_run_is_recalculated(): void
    {
        $this->actingAs($this->admin());
        Employee::factory()->count(60)->create(['join_date' => '2024-01-10', 'base_salary' => 8_000_000]);

        $page = Livewire::withQueryParams(['month' => '2026-11'])->test('pages::payroll.index')
            ->call('calculate')
            ->call('gotoPage', 2);
        $this->assertSame(10, substr_count($page->html(), 'aria-label="Open the payslip of'));

        // 55 of them left in an earlier month, so the new run is one page long.
        Employee::query()->orderByDesc('id')->limit(55)->update(['end_date' => '2026-09-30']);
        $page->call('calculate');

        $this->assertSame(1, $page->instance()->getPage());
        $this->assertSame(5, substr_count($page->html(), 'aria-label="Open the payslip of'));
        $this->assertSame(5, $page->instance()->totals['count']);
    }

    /** Data M1: the columns of a row have to add up to the net pay, absent days included. */
    public function test_the_payroll_row_explains_its_net_pay(): void
    {
        $this->actingAs($this->admin());
        $employee = Employee::factory()->create(['join_date' => '2024-01-10', 'base_salary' => 9_000_000, 'fixed_allowance' => 1_000_000]);
        // One absent working day: the cut lives in the payslip lines, not in a payslip column.
        Attendance::query()->where('employee_id', $employee->id)->delete();

        app(PayrollService::class)->calculate(now()->startOfMonth()->toImmutable(), $this->admin());
        $slip = Payslip::query()->firstOrFail();
        $cuts = $slip->earnings - $slip->employee_bpjs - $slip->pph21 - $slip->net_pay;

        $this->assertGreaterThan(0, $cuts, 'absent days should cut the pay');

        $html = Livewire::withQueryParams(['month' => now()->format('Y-m')])->test('pages::payroll.index')->html();
        $this->assertStringContainsString(number_format($cuts, 0, ',', '.'), $html);
    }

    /**
     * M3: a demo flag left in a production .env must not drop a real company's tables.
     *
     * The production branch itself is not run here: switching the environment inside the suite
     * leaves Livewire unable to find the page components in every later test of the process.
     * What is checked is the wiring that decides it - the confirmation and the --force switch
     * the scheduler passes - plus the maintenance mode around the drop.
     */
    public function test_the_demo_reset_can_only_run_in_production_after_a_confirmation(): void
    {
        $command = Artisan::all()['hris:demo-reset'];

        $this->assertContains(ConfirmableTrait::class, class_uses($command));
        $this->assertTrue($command->getDefinition()->hasOption('force'));

        $source = file_get_contents(app_path('Console/Commands/DemoReset.php'));
        $this->assertStringContainsString('confirmToProceed', $source);
        $this->assertStringContainsString("Artisan::call('down'", $source);
        $this->assertStringContainsString("Artisan::call('up'", $source);

        // And the nightly run passes --force, or the scheduler would sit at the question.
        $this->assertStringContainsString('hris:demo-reset --force', file_get_contents(base_path('routes/console.php')));
    }

    /** M2: 250 employees in one go used to run faker's word list out at ~181 departments. */
    public function test_a_big_batch_of_employees_can_be_created(): void
    {
        Employee::factory()->count(250)->create(['join_date' => '2024-01-10']);

        $this->assertSame(250, Employee::query()->count());
        $this->assertSame(250, Employee::query()->distinct()->count('employee_number'));
    }

    /** L2: employee numbers past 9,999 keep counting up instead of starting again at 1. */
    public function test_the_employee_number_counter_reads_the_highest_number_as_a_number(): void
    {
        Employee::factory()->create(['employee_number' => 'EMP-10000', 'join_date' => '2024-01-10']);

        $next = Employee::factory()->create(['join_date' => '2024-01-10']);

        $this->assertSame('EMP-10001', $next->employee_number);
    }

    /** Data L1: running one seeder on top of a seeded database must not duplicate or crash. */
    public function test_a_single_seeder_run_twice_changes_nothing(): void
    {
        $this->seed(DatabaseSeeder::class);

        $counts = [Employee::query()->count(), Attendance::query()->count(), LeaveRequest::query()->count()];
        $this->assertNotContains(0, $counts);

        $this->seed(EmployeeSeeder::class);
        $this->seed(AttendanceSeeder::class);
        $this->seed(LeaveSeeder::class);

        $this->assertSame($counts, [Employee::query()->count(), Attendance::query()->count(), LeaveRequest::query()->count()]);
    }
}
