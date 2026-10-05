<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Public site smoke test (central domain). */
class ExampleTest extends TestCase
{
    public function test_landing_page_lists_active_plans(): void
    {
        $this->get('http://localhost/')
            ->assertOk()
            ->assertSee('Starter')
            ->assertSee('Business')
            ->assertSee('Enterprise');
    }

    public function test_sign_up_and_sign_in_pages_render(): void
    {
        $this->get('http://localhost/register?plan=business')->assertOk()->assertSee('Create my workspace');
        $this->get('http://localhost/login')->assertOk()->assertSee('Sign in')->assertSee('Go to my workspace by address');
    }
}
