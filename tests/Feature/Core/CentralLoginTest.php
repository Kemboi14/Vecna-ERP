<?php

namespace Tests\Feature\Core;

use App\Models\User;
use Modules\Core\Models\TenantUser;
use Modules\Core\Services\TenantProvisioner;
use Tests\TestCase;

class CentralLoginTest extends TestCase
{
    protected function workspace(string $slug, string $email, string $password = 'secret123'): \Modules\Core\Models\Tenant
    {
        $tenant = app(TenantProvisioner::class)->provision([
            'name' => ucfirst($slug) . ' Ltd', 'slug' => $slug, 'owner_name' => 'Owner',
            'owner_email' => $email, 'owner_password' => $password,
        ]);
        $this->createdTenants[] = $tenant;

        return $tenant;
    }

    protected function tearDown(): void
    {
        TenantUser::query()->delete();
        parent::tearDown();
    }

    public function test_workspace_user_is_signed_straight_into_their_workspace(): void
    {
        $slug = 'shop' . random_int(1000, 9999);
        $this->workspace($slug, 'mary@shop.test');

        $response = $this->post('http://localhost/login', ['email' => 'Mary@Shop.test', 'password' => 'secret123']);

        $location = $response->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith("http://{$slug}.localhost/auth/welcome", $location);

        $this->get($location)->assertRedirect('/app');
        $this->assertAuthenticated();
    }

    public function test_wrong_password_and_unknown_email_get_the_same_generic_error(): void
    {
        $this->workspace('shop' . random_int(1000, 9999), 'mary@shop.test');

        $wrong = $this->from('http://localhost/login')->post('http://localhost/login', ['email' => 'mary@shop.test', 'password' => 'nope']);
        $unknown = $this->from('http://localhost/login')->post('http://localhost/login', ['email' => 'ghost@shop.test', 'password' => 'nope']);

        $wrong->assertRedirect('http://localhost/login')->assertSessionHasErrors('email');
        $this->assertSame($wrong->getSession()->get('errors')->first('email'), $unknown->getSession()->get('errors')->first('email'));
        $this->assertGuest();
    }

    public function test_member_of_two_workspaces_chooses_one(): void
    {
        $suffix = random_int(1000, 9999);
        $this->workspace("north{$suffix}", 'sam@both.test');
        $this->workspace("south{$suffix}", 'sam@both.test');

        $this->post('http://localhost/login', ['email' => 'sam@both.test', 'password' => 'secret123'])
            ->assertOk()
            ->assertSee('Choose a workspace')
            ->assertSee("North{$suffix} Ltd")
            ->assertSee("http://south{$suffix}.localhost/auth/welcome", false);
    }

    public function test_platform_admin_is_signed_into_the_admin_panel(): void
    {
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@vecna.test', 'password' => 'Admin12345', 'is_active' => true]);
        $admin->assignRole(User::SUPER_ADMIN);

        $this->post('http://localhost/login', ['email' => 'admin@vecna.test', 'password' => 'Admin12345'])
            ->assertRedirect('/admin');

        $this->assertAuthenticatedAs($admin);
        $this->get('http://localhost/admin')->assertOk();

        // Paginated tables must render even where PHP lacks the intl extension.
        $this->get('http://localhost/admin/tenants')->assertOk();
        $this->get('http://localhost/admin/subscription-plans')->assertOk()->assertSee('Enterprise');
    }
}
