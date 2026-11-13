<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $this->actingAs($user = User::factory()->create());

        $this->get(route('profile.edit'))->assertOk();
    }

    public function test_name_can_be_updated_and_the_account_stays_verified(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test('pages::settings.profile')
            ->set('name', 'Test User')
            ->call('updateProfileInformation')
            ->assertHasNoErrors();

        $user->refresh();

        $this->assertEquals('Test User', $user->name);
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_the_login_email_cannot_be_changed_here(): void
    {
        // HR sets the login email. Changing it here marked the account unverified, and with no
        // email being sent, that locked the person out.
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->get(route('profile.edit'))->assertSee('Ask your HR administrator to change it');

        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::test('pages::settings.profile')->set('email', 'test@example.com');
    }

    public function test_profile_page_has_no_self_delete(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('profile.edit'))->assertOk()->assertDontSee('delete-user-button', false)->assertDontSee('Delete account');
    }
}
