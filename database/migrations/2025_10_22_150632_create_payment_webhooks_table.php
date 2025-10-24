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
        Schema::create('payment_webhooks', function (Blueprint $table) {
            $table->id();
            $table->uuid('webhook_uuid')->unique();
            
            // Relationship
            $table->foreignId('transaction_id')->nullable()->constrained()->onDelete('set null');
            
            // Webhook details
            $table->string('gateway');
            $table->string('event_type')->nullable();
            $table->string('webhook_id')->nullable(); // External webhook ID
            
            // Payload and headers
            $table->json('payload');
            $table->json('headers')->nullable();
            
            // Processing status
            $table->boolean('is_processed')->default(false);
            $table->timestamp('processed_at')->nullable();
            
            // Verification
            $table->boolean('is_verified')->default(false);
            $table->string('signature')->nullable();
            
            // Error handling
            $table->text('processing_error')->nullable();
            $table->integer('retry_count')->default(0);
            
            $table->timestamps();
            
            // Indexes
            $table->index(['gateway', 'event_type']);
            $table->index(['is_processed', 'created_at']);
            $table->index('webhook_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payment_webhooks');
    }
};
