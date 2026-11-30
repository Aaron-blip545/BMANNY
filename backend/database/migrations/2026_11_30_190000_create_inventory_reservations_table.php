<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('inventory_reservations')) {
            Schema::create('inventory_reservations', function (Blueprint $table) {
                $table->id('reservation_id');
                $table->unsignedBigInteger('quotation_id');
                $table->unsignedBigInteger('product_id');
                $table->decimal('quantity', 14, 4);
                $table->enum('status', ['active', 'consumed', 'released', 'expired'])->default('active');
                $table->timestamp('expires_at');
                $table->timestamp('released_at')->nullable();
                $table->string('release_reason', 160)->nullable();
                $table->timestamps();

                $table->foreign('quotation_id')
                    ->references('quotation_id')
                    ->on('quotations')
                    ->onDelete('cascade');

                $table->foreign('product_id')
                    ->references('product_id')
                    ->on('products')
                    ->onDelete('cascade');

                $table->index(['product_id', 'status', 'expires_at'], 'inv_res_product_status_exp_idx');
                $table->index(['quotation_id', 'status'], 'inv_res_quote_status_idx');
            });
        }

        Schema::table('quotations', function (Blueprint $table) {
            if (! Schema::hasColumn('quotations', 'stock_reserved_until')) {
                $table->timestamp('stock_reserved_until')->nullable()->after('valid_until');
            }
            if (! Schema::hasColumn('quotations', 'reservation_status')) {
                $table->string('reservation_status', 20)->default('none')->after('stock_reserved_until');
            }
        });
    }

    public function down(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            if (Schema::hasColumn('quotations', 'reservation_status')) {
                $table->dropColumn('reservation_status');
            }
            if (Schema::hasColumn('quotations', 'stock_reserved_until')) {
                $table->dropColumn('stock_reserved_until');
            }
        });

        Schema::dropIfExists('inventory_reservations');
    }
};
