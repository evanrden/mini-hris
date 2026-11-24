<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Employee;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\PayrollService;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The payroll pages (docs/research/16 §8). Test clock: Tuesday 10 Nov 2026.
 */
class PayrollPageTest extends TestCase
{
    use RefreshDatabase;

    private function employee(array $attributes = []): Employee
    {
        return Employee::factory()->create(['join_date' => '2025-01-06', 'end_date' => null, 'employment_status' => 'permanent',
            'probation_end_date' => null, 'contract_end_date' => null, 'gender' => 'M', 'ptkp_status' => 'TK/0',
            'base_salary' => 8_000_000, 'fixed_allowance' => 1_000_000, 'bank_name' => 'BCA', 'bank_account_number' => '5432109876', ...$attributes]);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => Role::Admin]);
    }

    public function test_the_viewer_never_sees_payroll(): void
    {
        $e = $this->employee();
        $run = app(PayrollService::class)->calculate(CarbonImmutable::parse('2026-11-01'), $this->admin());
        $payslip = $run->payslips()->first();
        $this->actingAs(User::factory()->create(['role' => Role::Viewer]));

        $this->get('/payroll')->assertForbidden();
        $this->get("/payroll/payslips/{$payslip->id}")->assertForbidden();
        $this->get("/payroll/payslips/{$payslip->id}/pdf")->assertForbidden();
        $this->get('/dashboard')->assertOk()->assertDontSee('Payroll');

        // The page's actions check the role themselves too, not only the route.
        Livewire::test('pages::payroll.index')->call('calculate')->assertForbidden();
        Livewire::test('pages::payroll.index')->call('openItem')->assertForbidden();
    }

    public function test_hr_calculates_and_locks_a_month(): void
    {
        $e = $this->employee(['name' => 'Wiryo Kusumo']);
        $this->actingAs(User::factory()->create(['role' => Role::Hr]));

        $page = Livewire::test('pages::payroll.index')->assertSee('No payroll for this month yet.')
            ->call('calculate')
            ->assertSee('Wiryo Kusumo')->assertSee('Draft')->assertSee('Rp 9.000.000')
            ->assertSee('Lock from 1 Dec')->assertDontSeeHtml('wire:click="lock"');   // 10 Nov: the month isn't over
        $page->call('lock');   // refused (the message is a toast; PayrollReview6 tests it)
        $this->assertSame(PayrollRun::DRAFT, PayrollRun::first()->status);

        $this->travelTo('2026-12-01 09:00');
        $page = Livewire::withQueryParams(['month' => '2026-11'])->test('pages::payroll.index')->assertSeeHtml('wire:click="lock"');

        $page->call('lock')->assertSee('the payslips are final');
        $this->assertSame(PayrollRun::LOCKED, PayrollRun::first()->status);
        $page->assertDontSeeHtml('wire:click="openUnlock"');   // only for an admin
    }

    public function test_only_an_admin_unlocks_with_a_reason_and_paid_is_final(): void
    {
        $this->travelTo('2026-12-01 09:00');
        $this->employee();
        $admin = $this->admin();
        app(PayrollService::class)->lock(app(PayrollService::class)->runFor(CarbonImmutable::parse('2026-11-01')), $admin);
        $this->actingAs($admin);

        Livewire::withQueryParams(['month' => '2026-11'])->test('pages::payroll.index')->assertSeeHtml('wire:click="openUnlock"')
            ->call('openUnlock')->set('unlockReason', 'no')->call('unlock')->assertHasErrors('unlockReason')
            ->set('unlockReason', 'Bonus was missing')->call('unlock')->assertHasNoErrors();
        $this->assertSame(PayrollRun::DRAFT, PayrollRun::first()->status);

        $run = app(PayrollService::class)->lock(PayrollRun::first(), $admin);
        Livewire::withQueryParams(['month' => '2026-11'])->test('pages::payroll.index')->call('openPaid')->set('payDate', '2026-12-02')->call('markPaid')
            ->assertHasErrors('payDate');   // not in the future
        Livewire::withQueryParams(['month' => '2026-11'])->test('pages::payroll.index')->call('openPaid')->set('payDate', '2026-11-25')->call('markPaid')->assertHasNoErrors()
            ->assertSee('Paid on 25 Nov 2026')->assertDontSee('Calculate again');
        $this->assertSame(PayrollRun::PAID, $run->fresh()->status);
    }

    public function test_items_are_added_and_removed_while_the_month_is_open(): void
    {
        $e = $this->employee();
        $this->actingAs($this->admin());

        $page = Livewire::test('pages::payroll.index')->set('tab', 'items')
            ->call('openItem')->set('pickerSearch', $e->employee_number)
            ->set('type', 'deduction')->set('amount', '250000')->set('note', 'Broken scanner, signed')
            ->call('saveItem')->assertHasErrors('deduction_kind')
            ->set('deduction_kind', 'damages')->call('saveItem')->assertHasNoErrors()
            ->assertSee('Damages (ganti rugi)')->assertSee('Broken scanner, signed');

        $page->call('calculate');
        $this->assertSame(250_000, PayrollRun::first()->payslips()->first()->other_deductions);

        $item = PayrollItem::first();
        $page->call('removeItem', $item->id);
        $this->assertSame(0, PayrollItem::count());
    }

    public function test_an_item_for_a_locked_month_is_refused(): void
    {
        $this->travelTo('2026-12-01 09:00');
        $e = $this->employee();
        $admin = $this->admin();
        app(PayrollService::class)->lock(app(PayrollService::class)->runFor(CarbonImmutable::parse('2026-11-01')), $admin);
        $this->actingAs($admin);

        Livewire::withQueryParams(['month' => '2026-11'])->test('pages::payroll.index')->call('openItem', $e->id)->set('type', 'bonus')->set('amount', '100000')
            ->set('note', 'Late bonus')->call('saveItem');
        $this->assertSame(0, PayrollItem::count());
    }

    public function test_the_payslip_page_and_pdf(): void
    {
        $e = $this->employee(['name' => 'Ratna Sari Dewi']);
        $run = app(PayrollService::class)->calculate(CarbonImmutable::parse('2026-11-01'), $this->admin());
        $payslip = $run->payslips()->first();
        $this->actingAs(User::factory()->create(['role' => Role::Hr]));

        $this->get("/payroll/payslips/{$payslip->id}")->assertOk()
            ->assertSee('Ratna Sari Dewi')->assertSee('Basic salary')->assertSee('2% of Rp 9.000.000')
            ->assertSee('Net pay')->assertSee('•••• 9876')->assertDontSee('5432109876')
            ->assertSee('Draft: it changes when the payroll is calculated again.');

        $pdf = $this->get("/payroll/payslips/{$payslip->id}/pdf")->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertStringContainsString('Payslip 2026-11 '.$e->employee_number.'.pdf', (string) $pdf->headers->get('content-disposition'));
        $this->get('/payroll/payslips/999999')->assertNotFound();
    }

    public function test_the_husband_tick_shows_and_saves_only_for_a_married_woman(): void
    {
        $e = $this->employee(['gender' => 'F', 'ptkp_status' => 'K/1', 'nik' => null]);
        $this->actingAs($this->admin());

        $page = Livewire::test('pages::employees.index')->call('edit', $e->id)->assertSee('Husband has no income')
            ->set('husband_no_income', true)->call('save')->assertHasNoErrors();
        $this->assertTrue($e->fresh()->husband_no_income);

        // Once she is unmarried the tick is hidden and cleared.
        $page->call('edit', $e->id)->set('ptkp_status', 'TK/1')->assertDontSee('Husband has no income')->call('save')->assertHasNoErrors();
        $this->assertFalse($e->fresh()->husband_no_income);
    }

    public function test_the_demo_data_has_a_paid_and_a_draft_month(): void
    {
        $this->seed(DatabaseSeeder::class);
        $runs = PayrollRun::orderBy('month')->get();

        $this->assertSame(['2026-10-01' => 'paid', '2026-11-01' => 'draft'], $runs->mapWithKeys(fn ($r) => [$r->month->toDateString() => $r->status])->all());
        $this->assertSame(3, PayrollItem::count());
        $this->assertGreaterThan(30, $runs->first()->payslips()->count());
        $this->assertSame(0, $runs->first()->payslips()->where('net_pay', '<', 0)->count());
    }
}
