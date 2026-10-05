<?php

namespace Tests\Feature\Core;

use App\Mail\WorkspaceLinks;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Modules\Core\Models\Tenant;
use Modules\Core\Models\TenantUser;
use Tests\TestCase;

class SignupTest extends TestCase
{
    protected function signup(array $overrides = []): \Illuminate\Testing\TestResponse
    {
        return $this->post('http://localhost/register', $overrides + [
            'company_name' => 'Duka Bora Ltd',
            'slug' => 'dukabora' . random_int(1000, 9999),
            'name' => 'Achieng Otieno',
            'email' => 'achieng@dukabora.test',
            'phone' => '0712345678',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'plan' => 'business',
            'terms' => '1',
        ]);
    }

    public function test_sign_up_provisions_a_trial_workspace_and_signs_the_owner_in_once(): void
    {
        $response = $this->signup(['slug' => 'dukabora']);

        $tenant = Tenant::query()->findOrFail('dukabora');
        $this->createdTenants[] = $tenant;

        $this->assertSame(Tenant::STATUS_TRIALING, $tenant->subscription_status);
        $this->assertSame('business', $tenant->plan->slug);
        $this->assertTrue($tenant->trial_ends_at->isFuture());
        $this->assertSame('dukabora.localhost', $tenant->primaryDomain());
        $this->assertDatabaseHas('tenant_users', ['tenant_id' => 'dukabora', 'email' => 'achieng@dukabora.test', 'role' => 'owner'], 'central');

        $welcome = $response->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('http://dukabora.localhost/auth/welcome', $welcome);

        $this->get($welcome)->assertRedirect('/app');
        $this->assertAuthenticated();

        // The link is single-use.
        auth()->logout();
        $this->get($welcome)->assertRedirect('/app/login');
        $this->assertGuest();

        $tenant->run(function () {
            $owner = User::query()->where('email', 'achieng@dukabora.test')->firstOrFail();
            $this->assertTrue($owner->isOwner());
            $this->assertSame('Duka Bora Ltd', app(\Modules\Core\Services\Settings::class)->companyName());
        });

        // A fresh request initialises tenancy inside the panel middleware; the workspace
        // panel (not the default admin panel) must stay current and admit the owner.
        $owner = $tenant->run(fn () => User::query()->where('email', 'achieng@dukabora.test')->firstOrFail());
        tenancy()->end();
        $this->actingAs($owner)->get('http://dukabora.localhost/app')->assertOk()->assertSee('Duka Bora Ltd');
    }

    public function test_reserved_and_taken_workspace_addresses_are_rejected(): void
    {
        $this->signup(['slug' => 'admin'])->assertSessionHasErrors('slug');

        $this->signup(['slug' => 'takenname']);
        $this->createdTenants[] = Tenant::query()->findOrFail('takenname');

        $this->signup(['slug' => 'takenname', 'email' => 'other@x.test'])->assertSessionHasErrors('slug');
    }

    public function test_sign_up_validates_phone_password_and_terms(): void
    {
        $this->signup(['phone' => '12', 'password' => 'short', 'password_confirmation' => 'short', 'terms' => null])
            ->assertSessionHasErrors(['phone', 'password', 'terms']);

        $this->assertSame(0, Tenant::query()->count());
    }

    public function test_workspace_finder_redirects_by_address_and_emails_links_without_revealing_accounts(): void
    {
        Mail::fake();

        $this->signup(['slug' => 'findme']);
        $this->createdTenants[] = Tenant::query()->findOrFail('findme');

        $this->post('http://localhost/login/workspace', ['workspace' => 'FindMe.localhost'])
            ->assertRedirect('http://findme.localhost/app/login');

        $this->post('http://localhost/login/workspace', ['workspace' => 'nope'])->assertSessionHasErrors('workspace');

        $known = $this->post('http://localhost/login/email', ['email' => 'Achieng@dukabora.test']);
        $unknown = $this->post('http://localhost/login/email', ['email' => 'stranger@nowhere.test']);

        $this->assertSame($known->getSession()->get('status'), $unknown->getSession()->get('status'));
        Mail::assertSent(WorkspaceLinks::class, 1);
        Mail::assertSent(WorkspaceLinks::class, fn (WorkspaceLinks $mail) => $mail->workspaces[0]['url'] === 'http://findme.localhost/app/login');
    }

    public function test_tenant_routes_are_not_served_on_the_central_domain_and_vice_versa(): void
    {
        $this->signup(['slug' => 'isolated']);
        $this->createdTenants[] = Tenant::query()->findOrFail('isolated');

        $this->get('http://isolated.localhost/')->assertRedirect('/app');
        $this->get('http://isolated.localhost/register')->assertNotFound();
        $this->get('http://localhost/auth/welcome')->assertNotFound();
        $this->get('http://unknown.localhost/app/login')->assertNotFound();
    }

    protected function tearDown(): void
    {
        TenantUser::query()->delete();

        parent::tearDown();
    }
}
