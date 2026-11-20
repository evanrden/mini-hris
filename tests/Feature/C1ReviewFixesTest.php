<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use App\Support\IndonesianId;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Fixes from the fourth review round: the code bug hunt, the end-to-end check and the
 * browser click-through after Batch C1. Test clock: Tue 10 Nov 2026.
 */
class C1ReviewFixesTest extends TestCase
{
    use RefreshDatabase;

    private const NIK_F = '3174014503950001';   // woman born 5 Mar 1995

    private function form(array $fields): Testable
    {
        $dept = Department::factory()->create();
        $c = Livewire::test('pages::employees.index')->call('create');
        $fields += [
            'name' => 'Siti Aminah', 'email' => 'siti'.uniqid().'@mini-hris.test', 'department_id' => (string) $dept->id,
            'position' => 'Staff', 'employment_status' => 'permanent', 'join_date' => '2026-11-02', 'base_salary' => '8000000',
        ];
        foreach ($fields as $field => $value) {
            $c->set($field, $value);
        }

        return $c;
    }

    // ----- High: the seeder skipped the NIK hash (WithoutModelEvents) -----

    public function test_seeded_employees_have_a_nik_hash_so_search_and_duplicates_work(): void
    {
        $this->seed(DatabaseSeeder::class);

        $withNik = Employee::whereNotNull('nik')->get();
        $this->assertGreaterThan(30, $withNik->count());
        foreach ($withNik as $e) {
            $this->assertSame(IndonesianId::nikHash($e->nik), $e->nik_hash, $e->employee_number);
        }

        $first = $withNik->first();
        $this->actingAs(User::factory()->create());
        Livewire::test('pages::employees.index')->set('search', $first->nik)->assertSee($first->name);
        $this->form(['nik' => $first->nik])->call('save')->assertHasErrors(['nik']);
    }

    public function test_an_empty_nik_is_stored_as_null_and_counts_as_missing(): void
    {
        $e = Employee::factory()->create(['nik' => '']);

        $this->assertNull($e->fresh()->nik);
        $this->assertNull($e->fresh()->nik_hash);
        $this->assertContains('NIK', $e->fresh()->missingData());
    }

    public function test_rehash_command_rebuilds_the_index_with_a_new_key(): void
    {
        $e = Employee::factory()->create(['nik' => self::NIK_F]);
        config(['hris.blind_index_key' => 'a-new-key']);

        $this->artisan('hris:rehash-nik')->assertSuccessful();
        $this->assertSame(hash_hmac('sha256', self::NIK_F, 'a-new-key'), $e->fresh()->nik_hash);
    }

    public function test_rehash_command_changes_nothing_when_two_people_share_a_nik(): void
    {
        $a = Employee::factory()->create(['nik' => self::NIK_F]);
        $b = Employee::factory()->create(['nik' => '3174010503950002']);
        $before = $b->fresh()->nik_hash;
        // A row written around the model (e.g. a restored backup) duplicates $a's NIK.
        DB::table('employees')->where('id', $b->id)->update(['nik' => DB::table('employees')->where('id', $a->id)->value('nik')]);

        $this->artisan('hris:rehash-nik')->assertFailed();
        $this->assertSame($before, $b->fresh()->nik_hash);
    }

    // ----- browser High: the hidden date field blocked saving -----

    public function test_a_hidden_date_from_the_other_status_never_blocks_saving(): void
    {
        $this->actingAs(User::factory()->create());

        // Probation typed while permanent, then switched to PKWT: probation is hidden and ignored.
        $this->form(['probation_end_date' => '2027-01-15'])
            ->set('employment_status', 'contract')->set('contract_end_date', '2027-11-01')
            ->call('save')->assertHasNoErrors();
        $this->assertNull(Employee::latest('id')->first()->probation_end_date);

        // And back: a PKWT end date left over is ignored for a permanent employee.
        $this->form(['employment_status' => 'contract', 'contract_end_date' => '2027-11-01'])
            ->set('employment_status', 'permanent')
            ->call('save')->assertHasNoErrors();
        $this->assertNull(Employee::latest('id')->first()->contract_end_date);
    }

    public function test_switching_status_back_keeps_the_probation_date(): void
    {
        $this->actingAs(User::factory()->create());
        $this->form(['probation_end_date' => '2027-01-15'])
            ->set('employment_status', 'contract')->set('employment_status', 'permanent')
            ->assertSet('probation_end_date', '2027-01-15');
    }

    public function test_each_conditional_date_input_has_its_own_wire_key(): void
    {
        $this->actingAs(User::factory()->create());
        $c = Livewire::test('pages::employees.index')->call('create');

        $c->assertSeeHtml('wire:key="probation-end"');
        $c->set('employment_status', 'contract')->assertSeeHtml('wire:key="contract-end"');
        $c->set('employment_status', 'intern')->assertSeeHtml('wire:key="internship-end"');
    }

    // ----- browser Medium: errors in two rounds -----

    public function test_field_errors_and_contract_rules_show_together(): void
    {
        $this->actingAs(User::factory()->create());
        $this->form(['employment_status' => 'contract', 'nik' => '123', 'bpjs_kesehatan_no' => '1'])
            ->call('save')
            ->assertHasErrors(['nik', 'bpjs_kesehatan_no', 'contract_end_date']);
    }

    // ----- Medium: rules -----

    public function test_probation_from_a_month_end_never_overflows(): void
    {
        $this->actingAs(User::factory()->create());
        $this->form(['join_date' => '2026-11-30', 'probation_end_date' => '2027-03-01'])->call('save')->assertHasErrors(['probation_end_date']);
        $this->form(['join_date' => '2026-11-30', 'probation_end_date' => '2027-02-28'])->call('save')->assertHasNoErrors();
    }

    public function test_nik_is_checked_against_the_birth_date_even_without_gender(): void
    {
        $this->actingAs(User::factory()->create());
        $this->form(['nik' => self::NIK_F, 'birth_date' => '1980-03-05'])->call('save')->assertHasErrors(['nik']);
        $this->form(['nik' => self::NIK_F, 'birth_date' => '1995-03-05'])->call('save')->assertHasNoErrors();
    }

    public function test_an_impossible_birth_date_gets_its_own_error_not_a_nik_error(): void
    {
        $this->actingAs(User::factory()->create());
        $this->form(['nik' => self::NIK_F, 'birth_date' => '1995-02-31', 'gender' => 'F'])
            ->call('save')->assertHasErrors(['birth_date'])->assertHasNoErrors(['nik']);
    }

    public function test_an_internship_lasts_at_most_one_year(): void
    {
        $this->actingAs(User::factory()->create());
        $this->form(['employment_status' => 'intern', 'contract_end_date' => '2027-11-02'])->call('save')->assertHasErrors(['contract_end_date']);
        $this->form(['employment_status' => 'intern', 'contract_end_date' => '2027-11-01'])->call('save')->assertHasNoErrors();
    }

    public function test_last_working_day_cannot_be_after_the_contract_end(): void
    {
        $this->actingAs(User::factory()->create());
        $this->form(['employment_status' => 'contract', 'contract_end_date' => '2027-06-30', 'end_date' => '2027-07-15'])
            ->call('save')->assertHasErrors(['end_date']);
        $this->form(['employment_status' => 'contract', 'contract_end_date' => '2027-06-30', 'end_date' => '2027-06-30'])
            ->call('save')->assertHasNoErrors();
        // A contract that already ended: HR records when the person really left, no block.
        $this->form(['employment_status' => 'contract', 'join_date' => '2025-01-06', 'contract_end_date' => '2026-01-05', 'end_date' => '2026-02-27'])
            ->call('save')->assertHasNoErrors();
    }

    // ----- Medium: PostgreSQL 500 on a non-numeric department filter -----

    public function test_a_non_numeric_department_filter_is_ignored(): void
    {
        $this->actingAs(User::factory()->viewer()->create());
        Employee::factory()->create(['name' => 'Andi']);

        $this->get(route('employees.index', ['department' => 'abc']))->assertOk()->assertSee('Andi');
        $this->get(route('employees.index', ['department' => '1 or 1=1']))->assertOk();
    }

    // ----- Low items -----

    public function test_a_duplicate_nik_saved_at_the_same_moment_gives_a_form_error_not_a_500(): void
    {
        $this->actingAs(User::factory()->create());
        $c = $this->form(['nik' => self::NIK_F]);

        // Another HR user saves the same NIK after this form was validated, just before it is written.
        $inserted = false;
        Employee::creating(function () use (&$inserted) {
            if (! $inserted) {
                $inserted = true;
                Employee::factory()->create(['nik' => self::NIK_F]);
            }
        });

        // (Inside one test connection Laravel's savepoint also rolls back the other insert; in real
        // life it was another user's request. What matters: a form error, not a 500.)
        $c->call('save')->assertHasErrors(['nik']);
    }

    public function test_closing_the_form_clears_the_personal_data_from_the_page(): void
    {
        $e = Employee::factory()->create();
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::employees.index')
            ->call('edit', $e->id)->assertSet('nik', $e->nik)
            ->call('closeForm')
            ->assertSet('nik', '')->assertSet('bank_account_number', '')->assertSet('editingId', null);
    }

    public function test_birth_date_and_bank_details_are_not_in_arrays(): void
    {
        $array = Employee::factory()->create()->toArray();

        foreach (['nik', 'nik_hash', 'npwp', 'birth_date', 'gender', 'bank_name', 'bank_account_number', 'bank_account_name'] as $key) {
            $this->assertArrayNotHasKey($key, $array);
        }
    }

    public function test_missing_data_filter_never_lists_former_employees(): void
    {
        Employee::factory()->withoutPersonalData()->create(['name' => 'Still Here']);
        Employee::factory()->withoutPersonalData()->left()->create(['name' => 'Long Gone']);
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::employees.index')
            ->set('showFormer', true)->set('incomplete', true)
            ->assertSee('Still Here')->assertDontSee('Long Gone');
    }

    public function test_dashboard_says_how_many_more_contracts_end(): void
    {
        foreach (range(1, 10) as $i) {
            Employee::factory()->create(['employment_status' => 'contract', 'join_date' => '2026-01-01', 'contract_end_date' => '2026-11-2'.($i % 10)]);
        }
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::dashboard')->assertSee('Contracts and internships ending')->assertSee('and 2 more');
    }

    public function test_delete_dialog_uses_singular_words(): void
    {
        $e = Employee::factory()->create();
        Attendance::create(['employee_id' => $e->id, 'date' => '2026-11-09', 'clock_in' => '2026-11-09 08:00:00']);
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::employees.index')->call('confirmDelete', $e->id)
            ->assertSee('1 attendance record, 0 scans, 0 leave and 0 overtime requests')->assertDontSee('1 attendance records');
    }

    public function test_seeded_demo_cases_are_realistic(): void
    {
        $this->seed(DatabaseSeeder::class);

        $ump = 5_729_876;
        foreach (Employee::where('employment_status', '!=', 'intern')->get() as $e) {
            $this->assertGreaterThanOrEqual($ump, $e->base_salary, "{$e->employee_number} earns below the Jakarta UMP");
        }
        foreach (Employee::where('employment_status', 'intern')->get() as $e) {
            $this->assertLessThanOrEqual(24, $e->birth_date->age, "{$e->employee_number} is an old intern");
            $this->assertLessThanOrEqual(366, $e->join_date->diffInDays($e->contract_end_date), "{$e->employee_number} internship > 1 year");
        }
        $this->assertTrue(Employee::where('employee_number', 'EMP-0028')->first()->join_date->gt(today()->subWeeks(2)));
        $this->assertTrue(Employee::where('employee_number', 'EMP-0031')->first()->startsLater());
    }
}
