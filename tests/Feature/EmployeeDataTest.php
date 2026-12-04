<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use App\Support\EmploymentRules;
use App\Support\IndonesianId;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Faker\Generator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Batch C1: Indonesian employee data (NIK, NPWP, BPJS, bank) and UU 27/2026 contract rules.
 * The test clock is Tuesday 10 Nov 2026 (tests/TestCase.php).
 */
class EmployeeDataTest extends TestCase
{
    use RefreshDatabase;

    /** A woman born 5 March 1995: the NIK's day is 05 + 40 = 45. */
    private const NIK_F = '3174014503950001';

    private function form(array $overrides = []): Testable
    {
        $dept = Department::factory()->create();
        $c = Livewire::test('pages::employees.index')->call('create');
        $fields = array_merge([
            'name' => 'Siti Aminah', 'email' => 'siti@mini-hris.test', 'department_id' => (string) $dept->id,
            'position' => 'Payroll Officer', 'employment_status' => 'permanent', 'join_date' => '2026-11-02',
            'base_salary' => '8000000', 'ptkp_status' => 'TK/0',
        ], $overrides);
        foreach ($fields as $field => $value) {
            $c->set($field, $value);
        }

        return $c;
    }

    private function fullData(array $overrides = []): array
    {
        return array_merge([
            'nik' => self::NIK_F, 'birth_date' => '1995-03-05', 'gender' => 'F', 'npwp' => '',
            'bpjs_kesehatan_no' => '0001234567890', 'bpjs_ketenagakerjaan_no' => '21012345678',
            'bank_name' => 'BCA', 'bank_account_number' => '1234567890', 'bank_account_name' => 'Siti Aminah',
        ], $overrides);
    }

    // ----- identity and bank data -----

    public function test_id_and_bank_numbers_are_stored_encrypted(): void
    {
        $this->actingAs(User::factory()->create());
        $this->form($this->fullData())->call('save')->assertHasNoErrors();

        $raw = DB::table('employees')->first();
        foreach (['nik', 'bpjs_kesehatan_no', 'bpjs_ketenagakerjaan_no', 'bank_account_number'] as $column) {
            $this->assertNotNull($raw->{$column});
            $this->assertStringNotContainsString(substr($this->fullData()[$column], -6), $raw->{$column}, "$column is readable in the database");
        }
        $this->assertSame(IndonesianId::nikHash(self::NIK_F), $raw->nik_hash);

        $e = Employee::first();
        $this->assertSame(self::NIK_F, $e->nik);
        $this->assertSame('1234567890', $e->bank_account_number);
        $this->assertArrayNotHasKey('nik', $e->toArray());
        $this->assertArrayNotHasKey('bank_account_number', $e->toArray());
        $this->assertNull($e->npwp);   // empty = the NIK is used as NPWP
    }

    public function test_numbers_typed_with_spaces_dots_or_dashes_are_cleaned(): void
    {
        $this->actingAs(User::factory()->create());
        $this->form($this->fullData(['nik' => '3174.0145-0395 0001', 'bank_account_number' => '123-456 7890']))
            ->call('save')->assertHasNoErrors();

        $this->assertSame(self::NIK_F, Employee::first()->nik);
        $this->assertSame('1234567890', Employee::first()->bank_account_number);
    }

    public function test_nik_must_match_birth_date_and_gender(): void
    {
        $this->actingAs(User::factory()->create());

        // Same NIK, but a man: his day would be 05, not 45.
        $this->form($this->fullData(['gender' => 'M']))->call('save')->assertHasErrors(['nik']);
        // Wrong birth date.
        $this->form($this->fullData(['email' => 'b@mini-hris.test', 'birth_date' => '1995-03-06']))->call('save')->assertHasErrors(['nik']);
        // Birth date or gender unknown: only the format is checked.
        $this->form($this->fullData(['email' => 'c@mini-hris.test', 'gender' => '']))->call('save')->assertHasNoErrors();
    }

    public function test_impossible_or_duplicate_niks_are_refused(): void
    {
        $this->actingAs(User::factory()->create());
        $existing = Employee::factory()->create(['nik' => self::NIK_F, 'birth_date' => '1995-03-05', 'gender' => 'F']);

        $this->form($this->fullData(['email' => 'x@mini-hris.test', 'birth_date' => '', 'nik' => '3174014513950001']))   // month 13
            ->call('save')->assertHasErrors(['nik']);
        $this->form($this->fullData(['email' => 'y@mini-hris.test', 'nik' => '317401450395']))   // 12 digits
            ->call('save')->assertHasErrors(['nik' => 'digits']);
        $this->form($this->fullData(['email' => 'z@mini-hris.test']))
            ->call('save')->assertHasErrors(['nik']);   // already used by $existing

        // Editing the owner keeps their own NIK fine.
        Livewire::test('pages::employees.index')->call('edit', $existing->id)->call('save')->assertHasNoErrors();
    }

    public function test_bpjs_npwp_and_bank_formats(): void
    {
        $this->actingAs(User::factory()->create());

        $this->form($this->fullData([
            'bpjs_kesehatan_no' => '12345', 'bpjs_ketenagakerjaan_no' => '123', 'npwp' => '1234',
        ]))->call('save')->assertHasErrors(['bpjs_kesehatan_no', 'bpjs_ketenagakerjaan_no', 'npwp']);

        $this->form($this->fullData(['email' => 'b@mini-hris.test', 'bank_name' => '']))
            ->call('save')->assertHasErrors(['bank_name' => 'required_with']);
        $this->form($this->fullData(['email' => 'c@mini-hris.test', 'bank_account_name' => '']))
            ->call('save')->assertHasErrors(['bank_account_name' => 'required_with']);

        // Old 15-digit NPWP (with its usual dots) is still accepted.
        $this->form($this->fullData(['email' => 'd@mini-hris.test', 'npwp' => '01.234.567.8-901.000']))
            ->call('save')->assertHasNoErrors();
        $this->assertSame('012345678901000', Employee::where('email', 'd@mini-hris.test')->first()->npwp);
    }

    public function test_hr_can_find_someone_by_full_nik_but_a_viewer_cannot(): void
    {
        Employee::factory()->create(['name' => 'Siti Aminah', 'nik' => self::NIK_F]);
        Employee::factory()->create(['name' => 'Budi Santoso']);

        $this->actingAs(User::factory()->create());
        Livewire::test('pages::employees.index')->set('search', '3174 0145 0395 0001')
            ->assertSee('Siti Aminah')->assertDontSee('Budi Santoso');

        $this->actingAs(User::factory()->viewer()->create());
        Livewire::test('pages::employees.index')->set('search', self::NIK_F)->assertDontSee('Siti Aminah');
    }

    public function test_a_viewer_never_gets_id_or_bank_numbers(): void
    {
        $e = Employee::factory()->create();
        $this->actingAs(User::factory()->viewer()->create());

        $this->get(route('employees.index'))->assertOk()
            ->assertSee($e->name)
            ->assertDontSee($e->nik)
            ->assertDontSee($e->bank_account_number)
            ->assertDontSee('Incomplete');
    }

    public function test_incomplete_badge_and_filter(): void
    {
        Employee::factory()->create(['name' => 'Complete Person', 'employment_status' => 'permanent']);
        Employee::factory()->withoutPersonalData()->create(['name' => 'Missing Person']);
        Employee::factory()->withoutPersonalData()->left()->create(['name' => 'Left Person']);   // former: not counted

        $this->actingAs(User::factory()->create());
        Livewire::test('pages::employees.index')
            ->assertSeeInOrder(['Missing Person', 'Incomplete'])
            ->set('incomplete', true)
            ->assertSee('Missing Person')->assertDontSee('Complete Person')->assertDontSee('Left Person');

        $this->assertSame(['NIK', 'birth date', 'gender', 'BPJS Kesehatan', 'BPJS TK', 'bank account'],
            Employee::where('name', 'Missing Person')->first()->missingData());
    }

    public function test_factory_niks_match_their_birth_date_and_gender(): void
    {
        foreach (Employee::factory()->count(30)->create() as $e) {
            $this->assertTrue(IndonesianId::nikLooksValid($e->nik), $e->nik);
            $this->assertTrue(IndonesianId::nikMatches($e->nik, $e->birth_date, $e->gender), $e->nik);
        }
    }

    // ----- UU 27/2026 contract rules -----

    public function test_a_contract_needs_an_end_date_within_four_years(): void
    {
        $this->actingAs(User::factory()->create());
        $pkwt = ['employment_status' => 'contract', 'join_date' => '2026-11-02'];

        $this->form($pkwt)->call('save')->assertHasErrors(['contract_end_date']);
        $this->form($pkwt + ['contract_end_date' => '2030-11-02'])->call('save')->assertHasErrors(['contract_end_date']);
        $this->form($pkwt + ['contract_end_date' => '2026-11-02'])->call('save')->assertHasErrors(['contract_end_date']);
        $this->form($pkwt + ['contract_end_date' => '2030-11-01'])->call('save')->assertHasNoErrors();
    }

    public function test_contracts_signed_before_uu_27_2026_are_not_capped(): void
    {
        $this->actingAs(User::factory()->create());
        $this->form(['employment_status' => 'contract', 'join_date' => '2024-01-02', 'contract_end_date' => '2028-12-31'])
            ->call('save')->assertHasNoErrors();
    }

    public function test_probation_rules(): void
    {
        $this->actingAs(User::factory()->create());

        // PKWTT: at most 3 months.
        $this->form(['probation_end_date' => '2027-02-03'])->call('save')->assertHasErrors(['probation_end_date']);
        $this->form(['probation_end_date' => '2026-11-01'])->call('save')->assertHasErrors(['probation_end_date']);
        $this->form(['probation_end_date' => '2027-02-02'])->call('save')->assertHasNoErrors();

        // PKWT: never (UU 27/2026 Pasal 86). The field isn't shown for a PKWT, so a value left
        // in it is dropped, not saved (EmploymentRules still refuses it for other callers).
        $this->form(['email' => 'k@mini-hris.test', 'employment_status' => 'contract', 'contract_end_date' => '2027-11-01', 'probation_end_date' => '2027-01-01'])
            ->call('save')->assertHasNoErrors();
        $this->assertNull(Employee::where('email', 'k@mini-hris.test')->first()->probation_end_date);
    }

    public function test_switching_the_status_saves_only_the_date_that_applies(): void
    {
        $this->actingAs(User::factory()->create());

        $this->form(['probation_end_date' => '2027-01-15'])
            ->set('employment_status', 'contract')
            ->set('contract_end_date', '2027-11-01')
            ->set('employment_status', 'permanent')
            ->call('save')->assertHasNoErrors();

        $e = Employee::first();
        $this->assertSame('2027-01-15', $e->probation_end_date->toDateString());
        $this->assertNull($e->contract_end_date);
    }

    public function test_the_rules_never_change_the_callers_date(): void
    {
        $join = Carbon::parse('2026-11-02');   // mutable on purpose
        EmploymentRules::check('permanent', $join, null, CarbonImmutable::parse('2027-03-01'));
        EmploymentRules::check('contract', $join, CarbonImmutable::parse('2031-01-01'), null);

        $this->assertSame('2026-11-02', $join->toDateString());
    }

    public function test_list_shows_contract_ending_and_probation_badges(): void
    {
        Employee::factory()->create(['name' => 'Kontrak Habis', 'employment_status' => 'contract', 'join_date' => '2025-11-20', 'contract_end_date' => '2026-11-20']);
        Employee::factory()->create(['name' => 'Kontrak Lewat', 'employment_status' => 'contract', 'join_date' => '2025-11-01', 'contract_end_date' => '2026-11-01']);
        Employee::factory()->create(['name' => 'Baru Masuk', 'employment_status' => 'permanent', 'join_date' => '2026-10-01', 'probation_end_date' => '2026-12-31']);

        $this->actingAs(User::factory()->create());
        Livewire::test('pages::employees.index')
            ->assertSee('Contract ends 20 Nov')
            ->assertSee('Contract ended 01 Nov')
            ->assertSee('Probation until 31 Dec');
    }

    public function test_dashboard_needs_attention_for_hr_only(): void
    {
        Employee::factory()->create(['name' => 'Kontrak Habis', 'employment_status' => 'contract', 'join_date' => '2025-11-20', 'contract_end_date' => '2026-11-20']);
        Employee::factory()->create(['name' => 'Kontrak Lama', 'employment_status' => 'contract', 'join_date' => '2026-01-01', 'contract_end_date' => '2027-06-30']);
        Employee::factory()->create(['name' => 'Baru Masuk', 'employment_status' => 'permanent', 'join_date' => '2026-08-17', 'probation_end_date' => '2026-11-16']);
        Employee::factory()->withoutPersonalData()->count(2)->create(['employment_status' => 'intern', 'join_date' => '2026-09-01']);   // ends Feb 2027

        $this->actingAs(User::factory()->create());
        $dashboard = Livewire::test('pages::dashboard')
            ->assertSee('Needs attention')
            ->assertSee('Kontrak Habis')->assertSee('20 Nov (10 days)')
            ->assertSee('employees without NIK, BPJS or bank details');
        $attention = $dashboard->instance()->attention;
        $this->assertSame(['Kontrak Habis'], $attention['contracts']->pluck('name')->all());   // not Kontrak Lama (ends 2027)
        $this->assertSame(['Baru Masuk'], $attention['probation']->pluck('name')->all());
        $this->assertSame(2, $attention['incomplete']);

        $this->actingAs(User::factory()->viewer()->create());
        Livewire::test('pages::dashboard')->assertDontSee('Needs attention')->assertDontSee('Probation ending')->assertDontSee('Missing payroll data');
    }

    /**
     * The demo must look the same on every seed, so the README screenshots keep matching
     * (review 7, data L2): both fakers are seeded, and the dates are whole days from today().
     * The NIK is left out: it is encrypted, so the stored value differs every time.
     */
    public function test_the_factory_dates_do_not_depend_on_the_time_of_day(): void
    {
        $batch = function (string $at) {
            $this->travelTo($at);

            // Faker draws from PHP's one global random stream (mt_rand). After a long run on
            // PostgreSQL the two batches drifted apart mid-employee, and the drift moved when the
            // code around it changed, which points at the garbage collector running a destructor
            // that draws from the same stream. Cleaning up first and keeping the collector off
            // while the batch is drawn made the failing order pass (review 8).
            gc_collect_cycles();
            gc_disable();
            try {
                fake()->seed(2026);
                app(Generator::class)->seed(2026);

                return collect(range(1, 25))->map(fn () => collect(Employee::factory()->make(['department_id' => 1])->getAttributes())
                    ->only(['name', 'employment_status', 'join_date', 'birth_date', 'probation_end_date', 'contract_end_date', 'base_salary'])
                    ->all())->all();
            } finally {
                gc_enable();
            }
        };

        $first = $batch('2026-11-10 00:30');
        $this->assertSame($first, $batch('2026-11-10 23:45'));
        $this->assertNotSame($first[0]['join_date'], $first[1]['join_date']);   // the data is still varied
    }
}
