<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Purchase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuditEvidenceProbeTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_registration_can_be_followed_by_super_admin_creation(): void
    {
        $this->post('/register', [
            'name' => 'Audit Privilege Probe',
            'username' => 'audit-privilege-probe',
            'email' => 'audit-privilege-probe@example.test',
            'password' => 'temporary-password',
            'password_confirmation' => 'temporary-password',
        ])->assertRedirect();
        $this->assertAuthenticated();

        $this->post('/admin/roles/store', ['role_name' => 'Super Admin']);

        $this->assertDatabaseHas('roles', ['name' => 'Super Admin', 'guard_name' => 'web']);

        $this->post('/admin/admin/store', [
            'name' => 'Audit Privilege Probe',
            'email' => 'audit-created-admin@example.test',
            'username' => 'audit-created-admin',
            'password' => 'temporary-password',
            'confirm_password' => 'temporary-password',
            'role' => 'Super Admin',
        ]);

        $created = User::where('email', 'audit-created-admin@example.test')->firstOrFail();
        $this->assertTrue($created->hasRole('Super Admin'));
    }

    public function test_authenticated_user_without_invoice_permissions_can_approve_invoice(): void
    {
        $this->actingAs(User::factory()->create());
        $now = now();
        $supplierId = DB::table('suppliers')->insertGetId([
            'name' => 'Audit supplier',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $unitId = DB::table('units')->insertGetId([
            'name' => 'Audit unit',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $categoryId = DB::table('categories')->insertGetId([
            'name' => 'Audit category',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $productId = DB::table('products')->insertGetId([
            'supplier_id' => $supplierId,
            'unit_id' => $unitId,
            'category_id' => $categoryId,
            'name' => 'Audit product',
            'quantity' => 10,
            'status' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $invoiceId = DB::table('invoices')->insertGetId([
            'invoice_no' => 'AUDIT-APPROVAL-PROBE',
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
            'selling_qty' => 1,
            'unit_price' => 1,
            'selling_price' => 1,
            'status' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $response = $this->post('/admin/approval/store/'.$invoiceId, [
            'selling_qty' => [$detailId => 1],
        ]);

        $this->assertSame(302, $response->getStatusCode());
        $this->assertDatabaseHas('invoices', ['id' => $invoiceId, 'status' => 1]);
        $this->assertDatabaseHas('products', ['id' => $productId, 'quantity' => 9]);
    }

    public function test_authenticated_user_without_invoice_permissions_can_delete_invoice_by_get(): void
    {
        $this->actingAs(User::factory()->create());
        $now = now();
        $invoiceId = DB::table('invoices')->insertGetId([
            'invoice_no' => 'AUDIT-DELETE-PROBE',
            'date' => $now->toDateString(),
            'status' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->assertDatabaseHas('invoices', ['id' => $invoiceId]);
        $this->get('/admin/invoice/delete/'.$invoiceId);
        $this->assertDatabaseMissing('invoices', ['id' => $invoiceId]);
    }

    public function test_invoice_approval_query_count_scales_with_detail_count(): void
    {
        $this->actingAs(User::factory()->create());
        $now = now();
        $supplierId = DB::table('suppliers')->insertGetId([
            'name' => 'Audit supplier',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $unitId = DB::table('units')->insertGetId([
            'name' => 'Audit unit',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $categoryId = DB::table('categories')->insertGetId([
            'name' => 'Audit category',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::connection()->enableQueryLog();

        foreach ([1, 10] as $detailCount) {
            $timesMs = [];
            $targetSelectCounts = [];

            for ($run = 0; $run < 5; $run++) {
                $invoiceId = DB::table('invoices')->insertGetId([
                    'invoice_no' => 'AUDIT-PERF-'.$detailCount.'-'.$run,
                    'date' => $now->toDateString(),
                    'status' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $sellingQty = [];

                for ($line = 0; $line < $detailCount; $line++) {
                    $productId = DB::table('products')->insertGetId([
                        'supplier_id' => $supplierId,
                        'unit_id' => $unitId,
                        'category_id' => $categoryId,
                        'name' => 'Audit product '.$line,
                        'quantity' => 100,
                        'status' => 1,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $detailId = DB::table('invoice_details')->insertGetId([
                        'date' => $now->toDateString(),
                        'invoice_id' => $invoiceId,
                        'category_id' => $categoryId,
                        'product_id' => $productId,
                        'selling_qty' => 1,
                        'unit_price' => 1,
                        'selling_price' => 1,
                        'status' => 0,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $sellingQty[$detailId] = 1;
                }

                DB::flushQueryLog();
                $startedAt = microtime(true);
                $this->post('/admin/approval/store/'.$invoiceId, ['selling_qty' => $sellingQty]);
                $timesMs[] = (microtime(true) - $startedAt) * 1000;

                $queries = DB::getQueryLog();
                $targetSelectCounts[] = count(array_filter($queries, function (array $query): bool {
                    $sql = strtolower(ltrim($query['query']));

                    return str_starts_with($sql, 'select')
                        && (str_contains($sql, 'from "invoice_details"') || str_contains($sql, 'from "products"'));
                }));
            }

            sort($timesMs);
            fwrite(STDOUT, sprintf(
                "AUDIT_METRIC details=%d target_selects=%s median_request_ms=%.3f\n",
                $detailCount,
                implode(',', $targetSelectCounts),
                $timesMs[2],
            ));

            $this->assertCount(5, $targetSelectCounts);
            $this->assertSame(array_fill(0, 5, 4 * $detailCount), $targetSelectCounts);
        }

        DB::connection()->disableQueryLog();
    }

    public function test_failed_later_purchase_line_leaves_earlier_lines_persisted(): void
    {
        $this->actingAs(User::factory()->create());
        $today = now()->toDateString();

        $response = $this->post('/admin/purchase/store', [
            'date' => [$today, $today],
            'purchase_no' => ['AUDIT-PARTIAL-1', 'AUDIT-PARTIAL-2'],
            'supplier_id' => [1, 1],
            'category_id' => [1, 1],
            'product_id' => [1],
            'buying_qty' => [1, 1],
            'unit_price' => [1, 1],
            'buying_price' => [1, 1],
            'description' => ['first', 'second'],
        ]);

        fwrite(STDOUT, sprintf(
            "AUDIT_PURCHASE_PROBE response_status=%d persisted_rows=%d\n",
            $response->getStatusCode(),
            DB::table('purchases')->count(),
        ));

        $this->assertSame(500, $response->getStatusCode());
        $this->assertDatabaseCount('purchases', 1);
    }

    public function test_purchase_store_accepts_nonexistent_foreign_ids(): void
    {
        $this->actingAs(User::factory()->create());
        $today = now()->toDateString();
        $missingId = 987654;

        $response = $this->post('/admin/purchase/store', [
            'date' => [$today],
            'purchase_no' => ['AUDIT-ORPHAN-PROBE'],
            'supplier_id' => [$missingId],
            'category_id' => [$missingId],
            'product_id' => [$missingId],
            'buying_qty' => [1],
            'unit_price' => [1],
            'buying_price' => [1],
            'description' => ['orphan reference probe'],
        ]);
        $purchase = Purchase::where('purchase_no', 'AUDIT-ORPHAN-PROBE')->firstOrFail();
        $approvalResponse = $this->get('/admin/purchase/approve/'.$purchase->id);

        fwrite(STDOUT, sprintf(
            "AUDIT_FK_PROBE response_status=%d approval_status=%d stored_ids=%s,%s,%s product_relation_is_null=%s\n",
            $response->getStatusCode(),
            $approvalResponse->getStatusCode(),
            $purchase->supplier_id,
            $purchase->category_id,
            $purchase->product_id,
            $purchase->product === null ? 'true' : 'false',
        ));

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(403, $approvalResponse->getStatusCode());
        $this->assertSame($missingId, $purchase->product_id);
        $this->assertNull($purchase->product);
    }
}
