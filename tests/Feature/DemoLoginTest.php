<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Review 7, security B2: on a public demo the logins are shared, so one visitor must not be able
 * to change the password, the name, two-factor or the passkeys. Without this, five minutes after
 * going online nobody can log in any more.
 */
class DemoLoginTest extends TestCase
{
    use RefreshDatabase;

    private function demoAdmin(): User
    {
        config(['hris.demo' => true]);

        return User::factory()->admin()->create(['email' => 'admin@mini-hris.test', 'name' => 'Evan Arden Goenawan']);
    }

    public function test_the_demo_login_cannot_change_its_password(): void
    {
        $user = $this->demoAdmin();
        $this->actingAs($user);

        Livewire::test('pages::settings.security')
            ->set('current_password', 'password')
            ->set('password', 'Changed-By-Visitor-123')
            ->set('password_confirmation', 'Changed-By-Visitor-123')
            ->call('updatePassword')
            ->assertForbidden();

        $this->assertTrue(auth()->validate(['email' => $user->email, 'password' => 'password']));
    }

    public function test_the_demo_login_cannot_change_its_name_or_two_factor(): void
    {
        $this->actingAs($this->demoAdmin());

        Livewire::test('pages::settings.profile')->set('name', 'Defaced')->call('updateProfileInformation')->assertForbidden();
        Livewire::test('pages::settings.security')->call('disable')->assertForbidden();
        Livewire::test('pages::settings.two-factor-setup-modal', ['requiresConfirmation' => true])
            ->call('startTwoFactorSetup')->assertForbidden();

        $this->assertSame('Evan Arden Goenawan', auth()->user()->fresh()->name);
    }

    public function test_the_demo_login_cannot_use_fortifys_own_account_routes(): void
    {
        $user = $this->demoAdmin();
        $this->actingAs($user);
        $passkey = $user->passkeys()->create(['name' => 'Demo key', 'credential_id' => 'demo-credential',
            'credential' => ['type' => 'public-key']]);

        $this->post('/user/two-factor-authentication')->assertForbidden();
        $this->delete('/user/two-factor-authentication')->assertForbidden();
        $this->post('/user/two-factor-recovery-codes')->assertForbidden();
        $this->post('/user/passkeys')->assertForbidden();
        $this->delete("/user/passkeys/{$passkey->id}")->assertForbidden();

        $this->assertDatabaseCount('passkeys', 1);
    }

    public function test_the_demo_login_cannot_delete_a_passkey_from_the_page(): void
    {
        $user = $this->demoAdmin();
        $this->actingAs($user);
        $passkey = $user->passkeys()->create(['name' => 'Demo key', 'credential_id' => 'demo-credential',
            'credential' => ['type' => 'public-key']]);

        Livewire::test('pages::settings.security')->call('confirmDelete', $passkey->id)->call('deletePasskey')->assertForbidden();

        $this->assertDatabaseCount('passkeys', 1);
    }

    public function test_the_security_page_says_why(): void
    {
        $this->actingAs($this->demoAdmin());

        Livewire::test('pages::settings.security')->assertSee('This is the shared demo login');
    }

    public function test_a_real_company_is_not_locked_out_of_its_own_account(): void
    {
        config(['hris.demo' => false]);   // the default
        $user = User::factory()->admin()->create(['email' => 'admin@mini-hris.test', 'name' => 'HR Manager']);
        $this->actingAs($user);

        Livewire::test('pages::settings.profile')->set('name', 'HR Team')->call('updateProfileInformation')->assertOk();

        $this->assertSame('HR Team', $user->fresh()->name);
    }

    /** The reset drops every table, so on a real install it must refuse (review 7, security B3). */
    public function test_the_demo_reset_refuses_on_a_real_install(): void
    {
        config(['hris.demo' => false]);
        $user = User::factory()->admin()->create(['email' => 'hr@company.test']);

        $this->artisan('hris:demo-reset')
            ->expectsOutputToContain('only runs on a demo')
            ->assertFailed();

        $this->assertNotNull($user->fresh());   // nothing was dropped
    }

    public function test_the_login_page_says_the_demo_resets(): void
    {
        config(['hris.demo' => true]);

        $this->get('/login')->assertSee('the data goes back to the demo company every night', escape: false);
    }
}
