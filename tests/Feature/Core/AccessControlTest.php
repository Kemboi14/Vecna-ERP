<?php

namespace Tests\Feature\Core;

use App\Models\User;
use Modules\Core\Models\SubscriptionPlan;
use Modules\Core\Support\Permissions;
use Modules\Core\Support\Plan;
use Modules\CRM\Filament\Resources\CustomerResource;
use Modules\Finance\Models\Expense;
use Modules\Inventory\Filament\Resources\ProductResource;
use Modules\Inventory\Models\Location;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    protected ?array $tenantModules = ['Inventory', 'Finance', 'CRM'];

    protected function staff(string $role, ?int $branchId = null): User
    {
        $user = User::create([
            'name' => $role, 'email' => strtolower(str_replace(' ', '', $role)) . '@staff.test',
            'password' => 'secret123', 'branch_id' => $branchId, 'is_active' => true,
        ]);
        $user->assignRole($role);

        return $user;
    }

    public function test_default_roles_grant_the_expected_permissions(): void
    {
        $this->enterTenant();
        $cashier = $this->staff('Cashier');
        $accountant = $this->staff('Accountant');

        $this->assertTrue($cashier->can('pos.manage'));
        $this->assertFalse($cashier->can('finance.view'));
        $this->assertFalse($cashier->can('pos.void'));
        $this->assertTrue($accountant->can('finance.post'));
        $this->assertFalse($accountant->can('users.manage'));

        $this->actingAs($cashier);
        $this->assertTrue(CustomerResource::canViewAny(), 'Cashiers look customers up at the till.');
        $this->assertFalse(ProductResource::canCreate());

        Permissions::sync();
        $this->assertTrue($cashier->fresh()->can('pos.manage'), 'Re-syncing permissions is idempotent.');
    }

    public function test_plan_gating_hides_modules_outside_the_plan(): void
    {
        $this->enterTenant('starter');

        $this->assertTrue(Plan::allows('pos'));
        $this->assertFalse(Plan::allows('finance'));
        $this->assertFalse(Plan::allows('hr'));
        $this->assertTrue(ProductResource::canViewAny());

        tenant()->forceFill(['plan_id' => SubscriptionPlan::query()->where('slug', 'enterprise')->value('id')])->save();
        Plan::flush();
        $this->assertTrue(Plan::allows('hr'));
    }

    public function test_branch_staff_only_see_their_branch_records(): void
    {
        $this->enterTenant();
        $main = Location::query()->where('code', 'MAIN')->firstOrFail();
        $westlands = Location::create(['name' => 'Westlands', 'code' => 'WST', 'type' => 'branch']);

        $make = fn (?int $branch, string $desc) => Expense::create([
            'number' => $desc, 'expense_date' => today(), 'expense_category_id' => \Modules\Finance\Models\ExpenseCategory::query()->value('id'),
            'branch_id' => $branch, 'description' => $desc, 'net_amount' => 100, 'total_amount' => 100,
        ]);
        $make($main->id, 'EXP-MAIN');
        $make($westlands->id, 'EXP-WST');

        $this->assertSame(2, Expense::query()->count(), 'Owners see every branch.');

        $this->actingAs($this->staff('Branch Manager', $westlands->id));
        $this->assertSame(['EXP-WST'], Expense::query()->pluck('number')->all());

        $created = $make(null, 'EXP-NEW');
        $this->assertSame($westlands->id, $created->branch_id, 'New records are stamped with the user\'s branch.');
    }
}
