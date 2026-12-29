<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->string('company_name')->nullable();
            $table->string('theme', 32)->default('system');
            $table->string('brand_color', 16)->default('#10B981');
            $table->string('currency', 8)->default('NGN');
            $table->string('issuer_name')->nullable();
            $table->string('issuer_title')->nullable();
            $table->string('account_name')->nullable();
            $table->string('account_number', 64)->nullable();
            $table->text('invoice_footer')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('signature_path')->nullable();
            $table->string('locale', 16)->default('en');

            $table->timestamps();

            $table->unique('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_settings');
    }
};

