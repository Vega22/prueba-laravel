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
        Schema::create('payment_requests', function (Blueprint $table) {
            $table->id();
            $table->uuid('request_uuid')->unique();
            
            // Relationship
            $table->foreignId('transaction_id')->constrained()->onDelete('cascade');
            
            // Request details
            $table->string('gateway');
            $table->string('endpoint');
            $table->string('method', 10);
            
            // Request/Response data
            $table->json('request_payload');
            $table->json('request_headers')->nullable();
            $table->json('response_payload')->nullable();
            $table->json('response_headers')->nullable();
            
            // Status and timing
            $table->integer('response_status')->nullable();
            $table->integer('response_time_ms')->nullable();
            $table->boolean('is_successful')->default(false);
            
            // Error handling
            $table->text('error_message')->nullable();
            $table->text('error_details')->nullable();
            
            $table->timestamps();
            
            // Indexes
            $table->index(['transaction_id', 'gateway']);
            $table->index(['created_at', 'is_successful']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payment_requests');
    }
};
