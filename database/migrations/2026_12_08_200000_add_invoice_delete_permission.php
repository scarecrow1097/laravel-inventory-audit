<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $permissionsTable = config('permission.table_names.permissions');
        $now = now();

        DB::table($permissionsTable)->insertOrIgnore([
            'name' => 'invoice.delete',
            'guard_name' => 'web',
            'group_name' => 'All Invoice',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        $permissionsTable = config('permission.table_names.permissions');

        DB::table($permissionsTable)
            ->where('name', 'invoice.delete')
            ->where('guard_name', 'web')
            ->delete();
    }
};
