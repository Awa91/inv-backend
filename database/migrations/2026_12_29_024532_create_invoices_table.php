<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('title')->nullable();
            $table->date('date')->useCurrent();
            $table->date('due_date');
            $table->date('payment_date')->nullable();
            $table->text('notes')->nullable();
            $table->decimal('discount_percentage', 5, 2)->default(0);
            $table->enum('status', ['pending', 'paid', 'draft'])->default('pending');
           
           // Scrubbing / snapshot columns referenced by AccountDeletionService
            $table->string('company_name')->nullable();
            $table->string('issuer_name')->nullable();
            $table->string('issuer_title')->nullable();
            $table->string('account_name')->nullable();
            $table->string('account_number', 64)->nullable();
            $table->text('invoice_footer')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('signature_path')->nullable();
            
           
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
