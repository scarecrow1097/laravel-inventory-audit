<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuthorizationRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_ordinary_user_is_denied_sensitive_and_related_mutations(): void
    {
        $this->actingAs(User::factory()->create());

        $requests = [
            ['POST', '/admin/roles/store'],
            ['POST', '/admin/roles/update'],
            ['POST', '/admin/permissions/store'],
            ['POST', '/admin/permissions/update'],
            ['GET', '/admin/permissions/delete/1'],
            ['POST', '/admin/role/permissions/store'],
            ['POST', '/admin/role/permissions/update'],
            ['POST', '/admin/admin/store'],
            ['POST', '/admin/admin/update'],
            ['POST', '/admin/supplier/store'],
            ['POST', '/admin/supplier/update'],
            ['POST', '/admin/customer/store'],
            ['POST', '/admin/customer/update'],
            ['POST', '/admin/customer/update/invoice/1'],
            ['POST', '/admin/unit/store'],
            ['POST', '/admin/unit/update'],
            ['POST', '/admin/category/store'],
            ['POST', '/admin/category/update'],
            ['POST', '/admin/product/store'],
            ['POST', '/admin/product/update'],
            ['POST', '/admin/purchase/store'],
            ['POST', '/admin/invoice/store'],
            ['POST', '/admin/approval/store/1'],
        ];

        foreach ($requests as [$method, $uri]) {
            $this->call($method, $uri)->assertForbidden();
        }

        $this->assertDatabaseMissing('roles', ['name' => 'Super Admin']);
        $this->assertSame(0, DB::table('purchases')->count());
    }

    public function test_invoice_delete_requires_delete_method_and_permission(): void
    {
        $now = now();
        $invoiceId = DB::table('invoices')->insertGetId([
            'invoice_no' => 'DENIED-INVOICE',
            'date' => $now->toDateString(),
            'status' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->actingAs(User::factory()->create());

        $this->get('/admin/invoice/delete/'.$invoiceId)->assertMethodNotAllowed();
        $this->delete('/admin/invoice/delete/'.$invoiceId)->assertForbidden();
        $this->assertDatabaseHas('invoices', ['id' => $invoiceId]);
    }

    public function test_authorized_admin_can_manage_users_only_within_their_privileges(): void
    {
        $actor = $this->userWithPermissions('admin.add', 'admin.edit');
        $assignableRole = Role::create(['name' => 'Basic', 'guard_name' => 'web']);
        $privilegedRole = Role::create(['name' => 'Elevated', 'guard_name' => 'web']);
        $privilegedRole->givePermissionTo($this->permission('admin.delete'));
        Role::create(['name' => 'Super Admin', 'guard_name' => 'web']);

        $this->actingAs($actor);

        $this->post('/admin/admin/store', [
            'name' => 'Allowed Admin',
            'email' => 'allowed-admin@example.test',
            'username' => 'allowed-admin',
            'password' => 'temporary-password',
            'confirm_password' => 'temporary-password',
            'role' => $assignableRole->name,
        ])->assertRedirect();

        $created = User::where('email', 'allowed-admin@example.test')->firstOrFail();
        $this->assertTrue($created->hasRole('Basic'));

        $this->post('/admin/admin/update', [
            'id' => $created->id,
            'name' => 'Updated Admin',
            'email' => $created->email,
            'username' => $created->username,
            'role' => $assignableRole->name,
        ])->assertRedirect();

        $this->post('/admin/admin/update', [
            'id' => $created->id,
            'name' => 'Updated Admin',
            'email' => $created->email,
            'username' => $created->username,
            'role' => $privilegedRole->name,
        ])->assertForbidden();

        $this->post('/admin/admin/update', [
            'id' => $created->id,
            'name' => 'Updated Admin',
            'email' => $created->email,
            'username' => $created->username,
            'role' => 'Super Admin',
        ])->assertForbidden();

        $this->post('/admin/admin/store', [
            'name' => 'Over-privileged Admin',
            'email' => 'over-privileged@example.test',
            'username' => 'over-privileged',
            'password' => 'temporary-password',
            'confirm_password' => 'temporary-password',
            'role' => $privilegedRole->name,
        ])->assertForbidden();

        $this->post('/admin/admin/store', [
            'name' => 'Super Admin Attempt',
            'email' => 'super-admin-attempt@example.test',
            'username' => 'super-admin-attempt',
            'password' => 'temporary-password',
            'confirm_password' => 'temporary-password',
            'role' => 'Super Admin',
        ])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'over-privileged@example.test']);
        $this->assertDatabaseMissing('users', ['email' => 'super-admin-attempt@example.test']);
    }

    public function test_role_manager_cannot_create_reserved_role_or_grant_unheld_permissions(): void
    {
        $actor = $this->userWithPermissions(
            'all.role.add',
            'all.role.edit',
            'all.role.has.permission.edit',
        );
        $basicRole = Role::create(['name' => 'Basic', 'guard_name' => 'web']);
        $this->permission('all.role.edit');
        $this->permission('admin.delete');

        $this->actingAs($actor);

        $this->post('/admin/roles/store', ['role_name' => 'Operations'])->assertRedirect();
        $this->post('/admin/roles/store', ['role_name' => 'Super Admin'])->assertForbidden();

        $this->post('/admin/role/permissions/store', [
            'role_id' => $basicRole->id,
            'permission' => ['all.role.edit'],
        ])->assertRedirect();
        $this->assertTrue($basicRole->fresh()->hasPermissionTo('all.role.edit'));

        $this->post('/admin/role/permissions/update', [
            'role_id' => $basicRole->id,
            'permission' => ['admin.delete'],
        ])->assertForbidden();
        $this->assertFalse($basicRole->fresh()->hasPermissionTo('admin.delete'));
    }

    public function test_only_super_admin_can_change_permission_definitions(): void
    {
        $this->actingAs($this->userWithPermissions('all.permission.add'));
        $this->post('/admin/permissions/store', [
            'group_name' => 'Test',
            'name' => 'test.permission',
        ])->assertForbidden();

        $superAdmin = $this->userWithRole('Super Admin');
        $this->actingAs($superAdmin);
        $this->post('/admin/permissions/store', [
            'group_name' => 'Test',
            'name' => 'test.permission',
        ])->assertRedirect();

        $this->assertDatabaseHas('permissions', ['name' => 'test.permission']);
    }

    public function test_explicit_permissions_allow_purchase_invoice_approval_and_invoice_deletion(): void
    {
        $user = $this->userWithPermissions(
            'all.purchase.add',
            'approval.invoice.list',
            'invoice.delete',
        );
        $this->actingAs($user);

        [$supplierId, $unitId, $categoryId, $productId] = $this->createProductFixture(10);
        $this->post('/admin/purchase/store', [
            'date' => [now()->toDateString()],
            'purchase_no' => ['AUTHORIZED-PURCHASE'],
            'supplier_id' => [$supplierId],
            'category_id' => [$categoryId],
            'product_id' => [$productId],
            'buying_qty' => [1],
            'unit_price' => [1],
            'buying_price' => [1],
            'description' => ['authorized write'],
        ])->assertRedirect();
        $this->assertDatabaseHas('purchases', ['purchase_no' => 'AUTHORIZED-PURCHASE']);

        $now = now();
        $invoiceId = DB::table('invoices')->insertGetId([
            'invoice_no' => 'AUTHORIZED-INVOICE',
            'date' => $now->toDateString(),
            'status' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $detailId = DB::table('invoice_details')->insertGetId([
            'date' => $now->toDateString(),
            'invoice_id' => $invoiceId,
            'category_id' => $categoryId,
            'product_id' => $productId,
            'selling_qty' => 2,
            'unit_price' => 1,
            'selling_price' => 2,
            'status' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->post('/admin/approval/store/'.$invoiceId, [
            'selling_qty' => [$detailId => 2],
        ])->assertRedirect();
        $this->assertDatabaseHas('invoices', ['id' => $invoiceId, 'status' => 1]);
        $this->assertDatabaseHas('invoice_details', ['id' => $detailId, 'status' => 1]);
        $this->assertDatabaseHas('products', ['id' => $productId, 'quantity' => 8]);

        $this->delete('/admin/invoice/delete/'.$invoiceId)->assertRedirect();
        $this->assertDatabaseMissing('invoices', ['id' => $invoiceId]);
    }

    private function userWithPermissions(string ...$permissionNames): User
    {
        $user = User::factory()->create();
        foreach ($permissionNames as $permissionName) {
            $user->givePermissionTo($this->permission($permissionName));
        }

        return $user;
    }

    private function userWithRole(string $roleName): User
    {
        $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function permission(string $name): Permission
    {
        return Permission::firstOrCreate(
            ['name' => $name, 'guard_name' => 'web'],
            ['group_name' => 'Test'],
        );
    }

    private function createProductFixture(float $quantity): array
    {
        $now = now();
        $supplierId = DB::table('suppliers')->insertGetId([
            'name' => 'Test supplier',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $unitId = DB::table('units')->insertGetId([
            'name' => 'Test unit',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $categoryId = DB::table('categories')->insertGetId([
            'name' => 'Test category',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $productId = DB::table('products')->insertGetId([
            'supplier_id' => $supplierId,
            'unit_id' => $unitId,
            'category_id' => $categoryId,
            'name' => 'Test product',
            'quantity' => $quantity,
            'status' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return [$supplierId, $unitId, $categoryId, $productId];
    }
}
