<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class InvoiceApprovalRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_repeated_products_are_aggregated_and_approved_invoice_cannot_be_approved_again(): void
    {
        $this->actingAs($this->invoiceApprover());
        [$invoiceId, $detailQuantities, $productIds] = $this->createInvoice([2, 3], 10, true);

        $this->post('/admin/approval/store/'.$invoiceId, ['selling_qty' => $detailQuantities])
            ->assertRedirect();

        $this->assertDatabaseHas('invoices', ['id' => $invoiceId, 'status' => 1]);
        foreach (array_keys($detailQuantities) as $detailId) {
            $this->assertDatabaseHas('invoice_details', ['id' => $detailId, 'status' => 1]);
        }
        $this->assertDatabaseHas('products', ['id' => $productIds[0], 'quantity' => 5]);

        $this->post('/admin/approval/store/'.$invoiceId, ['selling_qty' => $detailQuantities])
            ->assertStatus(409);

        $this->assertDatabaseHas('products', ['id' => $productIds[0], 'quantity' => 5]);
    }

    public function test_combined_demand_exceeding_stock_does_not_partially_approve_invoice(): void
    {
        $this->actingAs($this->invoiceApprover());
        [$invoiceId, $detailQuantities, $productIds] = $this->createInvoice([4, 4], 5, true);

        $this->post('/admin/approval/store/'.$invoiceId, ['selling_qty' => $detailQuantities])
            ->assertRedirect();

        $this->assertDatabaseHas('invoices', ['id' => $invoiceId, 'status' => 0]);
        foreach (array_keys($detailQuantities) as $detailId) {
            $this->assertDatabaseHas('invoice_details', ['id' => $detailId, 'status' => 0]);
        }
        $this->assertDatabaseHas('products', ['id' => $productIds[0], 'quantity' => 5]);
    }

    public function test_details_from_another_invoice_and_tampered_quantities_are_rejected(): void
    {
        $this->actingAs($this->invoiceApprover());
        [$invoiceId, $detailQuantities, $productIds] = $this->createInvoice([2], 10);
        [$otherInvoiceId, $otherDetailQuantities] = $this->createInvoice([1], 10);
        $otherDetailId = array_key_first($otherDetailQuantities);

        $this->post('/admin/approval/store/'.$invoiceId, [
            'selling_qty' => [$otherDetailId => 1],
        ])->assertStatus(422);

        $detailId = array_key_first($detailQuantities);
        $this->post('/admin/approval/store/'.$invoiceId, [
            'selling_qty' => [$detailId => 1],
        ])->assertStatus(422);

        $this->assertDatabaseHas('invoices', ['id' => $invoiceId, 'status' => 0]);
        $this->assertDatabaseHas('invoices', ['id' => $otherInvoiceId, 'status' => 0]);
        $this->assertDatabaseHas('invoice_details', ['id' => $detailId, 'status' => 0]);
        $this->assertDatabaseHas('products', ['id' => $productIds[0], 'quantity' => 10]);
    }

    public function test_approval_select_count_is_constant_for_one_and_ten_lines(): void
    {
        $this->actingAs($this->invoiceApprover());
        DB::connection()->enableQueryLog();
        $selectCountsByWorkload = [];

        foreach ([1, 10] as $detailCount) {
            $elapsedMs = [];
            $targetSelectCounts = [];

            for ($run = 0; $run < 5; $run++) {
                [$invoiceId, $detailQuantities, $productIds] = $this->createInvoice(
                    array_fill(0, $detailCount, 1),
                    100,
                );

                DB::flushQueryLog();
                $startedAt = microtime(true);
                $response = $this->post('/admin/approval/store/'.$invoiceId, [
                    'selling_qty' => $detailQuantities,
                ]);
                $elapsedMs[] = (microtime(true) - $startedAt) * 1000;

                $queries = DB::getQueryLog();
                $targetSelectCounts[] = count(array_filter($queries, function (array $query): bool {
                    $sql = strtolower(ltrim($query['query']));

                    return str_starts_with($sql, 'select')
                        && (
                            str_contains($sql, 'from "invoice_details"')
                            || str_contains($sql, 'from "products"')
                        );
                }));

                $response->assertRedirect();
                $this->assertDatabaseHas('invoices', ['id' => $invoiceId, 'status' => 1]);
                foreach (array_keys($detailQuantities) as $detailId) {
                    $this->assertDatabaseHas('invoice_details', ['id' => $detailId, 'status' => 1]);
                }
                foreach ($productIds as $productId) {
                    $this->assertDatabaseHas('products', ['id' => $productId, 'quantity' => 99]);
                }
            }

            sort($elapsedMs);
            fwrite(STDOUT, sprintf(
                "INVOICE_APPROVAL_METRIC details=%d target_selects=%s median_request_ms=%.3f\n",
                $detailCount,
                implode(',', $targetSelectCounts),
                $elapsedMs[2],
            ));

            $this->assertCount(1, array_unique($targetSelectCounts));
            $selectCountsByWorkload[$detailCount] = $targetSelectCounts[0];
        }

        $this->assertSame($selectCountsByWorkload[1], $selectCountsByWorkload[10]);
        DB::connection()->disableQueryLog();
    }

    private function invoiceApprover(): User
    {
        $permission = Permission::firstOrCreate(
            ['name' => 'approval.invoice.list', 'guard_name' => 'web'],
            ['group_name' => 'Test'],
        );
        $user = User::factory()->create();
        $user->givePermissionTo($permission);

        return $user;
    }

    private function createInvoice(array $quantities, float $stock, bool $reuseProduct = false): array
    {
        $now = now();
        $supplierId = DB::table('suppliers')->insertGetId([
            'name' => 'Invoice test supplier',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $unitId = DB::table('units')->insertGetId([
            'name' => 'Invoice test unit',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $categoryId = DB::table('categories')->insertGetId([
            'name' => 'Invoice test category',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $invoiceId = DB::table('invoices')->insertGetId([
            'invoice_no' => 'INVOICE-APPROVAL-'.uniqid(),
            'date' => $now->toDateString(),
            'status' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $productIds = [];
        $detailQuantities = [];
        $sharedProductId = null;

        foreach ($quantities as $line => $quantity) {
            if ($reuseProduct && $sharedProductId !== null) {
                $productId = $sharedProductId;
            } else {
                $productId = DB::table('products')->insertGetId([
                    'supplier_id' => $supplierId,
                    'unit_id' => $unitId,
                    'category_id' => $categoryId,
                    'name' => 'Invoice test product '.$line,
                    'quantity' => $stock,
                    'status' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $productIds[] = $productId;
                $sharedProductId = $productId;
            }

            $detailId = DB::table('invoice_details')->insertGetId([
                'date' => $now->toDateString(),
                'invoice_id' => $invoiceId,
                'category_id' => $categoryId,
                'product_id' => $productId,
                'selling_qty' => $quantity,
                'unit_price' => 1,
                'selling_price' => $quantity,
                'status' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $detailQuantities[$detailId] = $quantity;
        }

        return [$invoiceId, $detailQuantities, $productIds];
    }
}
