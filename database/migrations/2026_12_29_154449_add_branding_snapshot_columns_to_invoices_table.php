<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    //Guard the Branding Snapshot Migration
//Since 2026_12_29_024532_create_invoices_table.php already creates company_name, issuer_name, issuer_title, account_name, account_number, invoice_footer, logo_path, and signature_path, guard each column in your add_branding_snapshot_columns_to_invoices_table migration with Schema::hasColumn() so SQLite and MySQL both succeed without duplicate-column errors:

    public function up(): void
    {
        $columns = [
            'company_name' => fn (Blueprint $table) => $table->string('company_name')->nullable(),
            'brand_color' => fn (Blueprint $table) => $table->string('brand_color', 20)->nullable(),
            'currency' => fn (Blueprint $table) => $table->string('currency', 8)->default('NGN'),
            'issuer_name' => fn (Blueprint $table) => $table->string('issuer_name')->nullable(),
            'issuer_title' => fn (Blueprint $table) => $table->string('issuer_title')->nullable(),
            'account_name' => fn (Blueprint $table) => $table->string('account_name')->nullable(),
            'account_number' => fn (Blueprint $table) => $table->string('account_number', 64)->nullable(),
            'invoice_footer' => fn (Blueprint $table) => $table->text('invoice_footer')->nullable(),
            'logo_path' => fn (Blueprint $table) => $table->string('logo_path')->nullable(),
            'signature_path' => fn (Blueprint $table) => $table->string('signature_path')->nullable(),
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
    }

    public function down(): void
    {
        $columns = [
            'company_name',
            'brand_color',
            'currency',
            'issuer_name',
            'issuer_title',
            'account_name',
            'account_number',
            'invoice_footer',
            'logo_path',
            'signature_path',
        ];

        $existing = array_values(array_filter(
            $columns,
            fn (string $column) => Schema::hasColumn('invoices', $column)
        ));

        if ($existing !== []) {
            Schema::table('invoices', function (Blueprint $table) use ($existing) {
                $table->dropColumn($existing);
            });
        }
    }
};