<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class PurchaseReferenceDeleteRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_deletes_explain_restricted_purchase_references_and_preserve_rows(): void
    {
        $user = User::factory()->create();
        foreach (['product.delete', 'supplier.delete', 'category.delete'] as $permissionName) {
            $permission = Permission::firstOrCreate(
                ['name' => $permissionName, 'guard_name' => 'web'],
                ['group_name' => 'Test'],
            );
            $user->givePermissionTo($permission);
        }
        $this->actingAs($user);

        $now = now();
        $supplierId = DB::table('suppliers')->insertGetId([
            'name' => 'Restricted delete supplier',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $categoryId = DB::table('categories')->insertGetId([
            'name' => 'Restricted delete category',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $unitId = DB::table('units')->insertGetId([
            'name' => 'Restricted delete unit',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $productId = DB::table('products')->insertGetId([
            'supplier_id' => $supplierId,
            'category_id' => $categoryId,
            'unit_id' => $unitId,
            'name' => 'Restricted delete product',
            'quantity' => 1,
            'status' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $purchaseId = DB::table('purchases')->insertGetId([
            'supplier_id' => $supplierId,
            'category_id' => $categoryId,
            'product_id' => $productId,
            'purchase_no' => 'RESTRICTED-DELETE',
            'date' => $now->toDateString(),
            'description' => 'Reference-preservation regression',
            'buying_qty' => 1,
            'unit_price' => 1,
            'buying_price' => 1,
            'status' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        foreach ([
            ['/admin/product/delete/'.$productId, 'This product cannot be deleted because it is referenced by existing purchase records.'],
            ['/admin/supplier/delete/'.$supplierId, 'This supplier cannot be deleted because it is referenced by existing purchase records.'],
            ['/admin/category/delete/'.$categoryId, 'This category cannot be deleted because it is referenced by existing purchase records.'],
        ] as [$uri, $message]) {
            $this->get($uri)
                ->assertRedirect()
                ->assertSessionHas('message', $message)
                ->assertSessionHas('alert-type', 'error');
        }

        $this->assertDatabaseHas('purchases', ['id' => $purchaseId]);
        $this->assertDatabaseHas('products', ['id' => $productId]);
        $this->assertDatabaseHas('suppliers', ['id' => $supplierId]);
        $this->assertDatabaseHas('categories', ['id' => $categoryId]);
    }
}
