<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('invoices')) {
            return;
        }

        $columns = [
            'invoice_number' => fn (Blueprint $table) => $table->string('invoice_number', 64)->nullable(),
            'subtotal' => fn (Blueprint $table) => $table->decimal('subtotal', 14, 2)->default(0),
            'tax_total' => fn (Blueprint $table) => $table->decimal('tax_total', 14, 2)->default(0),
            'total' => fn (Blueprint $table) => $table->decimal('total', 14, 2)->default(0),
        ];

        $missing = array_filter(
            $columns,
            fn (callable $define, string $column) => ! Schema::hasColumn('invoices', $column),
            ARRAY_FILTER_USE_BOTH
        );

        if ($missing !== []) {
            Schema::table('invoices', function (Blueprint $table) use ($missing) {
                foreach ($missing as $define) {
                    $define($table);
                }
            });
        }

        // Ensure MySQL enum supports 'sent' alongside 'pending', 'paid', and 'draft'
        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement(
                "ALTER TABLE invoices MODIFY COLUMN status ENUM('pending','paid','draft','sent') NOT NULL DEFAULT 'pending'"
            );
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('invoices')) {
            return;
        }

        $candidates = ['invoice_number', 'subtotal', 'tax_total', 'total'];
        $existing = array_values(array_filter(
            $candidates,
            fn (string $column) => Schema::hasColumn('invoices', $column)
        ));

        if ($existing !== []) {
            Schema::table('invoices', function (Blueprint $table) use ($existing) {
                $table->dropColumn($existing);
            });
        }
    }
};