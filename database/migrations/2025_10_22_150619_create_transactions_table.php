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
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->uuid('transaction_uuid')->unique();
            
            // Transaction details
            $table->decimal('amount', 10, 2);
            $table->string('currency', 3);
            $table->string('status'); // PaymentStatus enum values
            $table->string('gateway'); // PaymentGateway enum values
            
            // External references
            $table->string('gateway_transaction_id')->nullable();
            $table->string('gateway_reference')->nullable();
            
            // Metadata
            $table->json('metadata')->nullable();
            $table->text('notes')->nullable();
            
            // Timestamps and tracking
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
            
            // Indexes for performance
            $table->index(['status', 'gateway']);
            $table->index(['created_at', 'status']);
            $table->index('gateway_transaction_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
