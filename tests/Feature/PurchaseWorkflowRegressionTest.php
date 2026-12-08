<?php

namespace Tests\Feature;

use App\Models\Purchase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class PurchaseWorkflowRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_purchase_batch_is_persisted(): void
    {
        $this->actingAs($this->purchaseWriter());
        [$supplierId, $categoryId, $productId] = $this->createProductFixture();

        $this->post('/admin/purchase/store', $this->purchaseBatch(
            [$supplierId, $supplierId],
            [$categoryId, $categoryId],
            [$productId, $productId],
            ['PURCHASE-1', 'PURCHASE-2'],
        ))->assertRedirect();

        $this->assertDatabaseCount('purchases', 2);
        $this->assertDatabaseHas('purchases', ['purchase_no' => 'PURCHASE-1', 'product_id' => $productId]);
        $this->assertDatabaseHas('purchases', ['purchase_no' => 'PURCHASE-2', 'product_id' => $productId]);
    }

    public function test_mismatched_purchase_arrays_are_rejected_before_writing(): void
    {
        $this->actingAs($this->purchaseWriter());
        [$supplierId, $categoryId, $productId] = $this->createProductFixture();
        $batch = $this->purchaseBatch(
            [$supplierId, $supplierId],
            [$categoryId, $categoryId],
            [$productId, $productId],
            ['PURCHASE-1', 'PURCHASE-2'],
        );
        $batch['product_id'] = [$productId];

        $this->post('/admin/purchase/store', $batch)
            ->assertRedirect()
            ->assertSessionHasErrors('product_id');

        $this->assertDatabaseCount('purchases', 0);
    }

    public function test_second_save_failure_rolls_back_the_entire_valid_batch(): void
    {
        $this->actingAs($this->purchaseWriter());
        [$supplierId, $categoryId, $productId] = $this->createProductFixture();

        Purchase::saving(function (Purchase $purchase): void {
            if ($purchase->purchase_no === 'PURCHASE-FAIL-SECOND') {
                throw new RuntimeException('Simulated second purchase save failure.');
            }
        });

        $this->withoutExceptionHandling();
        $failed = false;
        try {
            $this->post('/admin/purchase/store', $this->purchaseBatch(
                [$supplierId, $supplierId],
                [$categoryId, $categoryId],
                [$productId, $productId],
                ['PURCHASE-FIRST', 'PURCHASE-FAIL-SECOND'],
            ));
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated second purchase save failure.', $exception->getMessage());
            $failed = true;
        }

        $this->assertTrue($failed);
        $this->assertDatabaseCount('purchases', 0);
    }

    private function purchaseWriter(): User
    {
        $permission = Permission::firstOrCreate(
            ['name' => 'all.purchase.add', 'guard_name' => 'web'],
            ['group_name' => 'Test'],
        );
        $user = User::factory()->create();
        $user->givePermissionTo($permission);

        return $user;
    }

    private function createProductFixture(): array
    {
        $now = now();
        $supplierId = DB::table('suppliers')->insertGetId([
            'name' => 'Batch test supplier',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $unitId = DB::table('units')->insertGetId([
            'name' => 'Batch test unit',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $categoryId = DB::table('categories')->insertGetId([
            'name' => 'Batch test category',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $productId = DB::table('products')->insertGetId([
            'supplier_id' => $supplierId,
            'unit_id' => $unitId,
            'category_id' => $categoryId,
            'name' => 'Batch test product',
            'quantity' => 0,
            'status' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return [$supplierId, $categoryId, $productId];
    }

    private function purchaseBatch(
        array $supplierIds,
        array $categoryIds,
        array $productIds,
        array $purchaseNumbers,
    ): array {
        $count = count($categoryIds);

        return [
            'date' => array_fill(0, $count, now()->toDateString()),
            'purchase_no' => $purchaseNumbers,
            'supplier_id' => $supplierIds,
            'category_id' => $categoryIds,
            'product_id' => $productIds,
            'buying_qty' => array_fill(0, $count, 1),
            'unit_price' => array_fill(0, $count, 2),
            'buying_price' => array_fill(0, $count, 2),
            'description' => array_fill(0, $count, 'batch test'),
        ];
    }
}
