<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Batch B: what a visitor sees before logging in. */
class HomePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_page_is_the_mini_hris_page_not_the_laravel_default(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('An HR system for Indonesian companies')
            ->assertSee('Fingerprint machines')
            ->assertDontSee('Laravel has an incredibly rich ecosystem')
            ->assertDontSee('livewire-starter-kit');
    }

    public function test_demo_logins_only_show_in_demo_mode(): void
    {
        config(['hris.demo' => true]);
        $this->get('/')->assertSee('viewer@mini-hris.test');
        $this->get(route('login'))->assertSee('viewer@mini-hris.test');

        config(['hris.demo' => false]);
        $this->get('/')->assertDontSee('viewer@mini-hris.test');
        $this->get(route('login'))->assertDontSee('viewer@mini-hris.test');
    }

    public function test_favicon_is_our_own(): void
    {
        $this->assertStringContainsString('#059669', file_get_contents(public_path('favicon.svg')));
    }
}
