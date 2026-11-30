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
        Schema::create('customer_email_logs', function (Blueprint $table) {
            $table->id('log_id');
            $table->string('entity_type', 40); // 'inquiry', 'order'
            $table->unsignedBigInteger('entity_id');
            $table->string('event_type', 60); // 'inquiry_sent', 'order_placed', 'order_approved', 'payment_received_initial', 'payment_received_balance', 'in_production', 'ready_for_pickup', 'for_delivery', 'completed', 'cancelled'
            $table->string('recipient_email', 255);
            $table->string('subject', 255);
            $table->enum('status', ['sent', 'failed'])->default('sent');
            $table->text('error_message')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            // Guard against duplicate customer emails for the exact same event
            $table->unique(['entity_type', 'entity_id', 'event_type'], 'uniq_entity_event');
            $table->index(['entity_type', 'entity_id'], 'idx_entity');
            $table->index('recipient_email', 'idx_recipient');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_email_logs');
    }
};
