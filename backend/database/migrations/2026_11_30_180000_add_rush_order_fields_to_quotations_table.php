<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            if (! Schema::hasColumn('quotations', 'is_rush')) {
                $table->boolean('is_rush')->default(false)->after('status');
            }
            if (! Schema::hasColumn('quotations', 'rush_fee')) {
                $table->decimal('rush_fee', 10, 2)->default(0.00)->after('is_rush');
            }
        });
    }

    public function down(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            if (Schema::hasColumn('quotations', 'rush_fee')) {
                $table->dropColumn('rush_fee');
            }
            if (Schema::hasColumn('quotations', 'is_rush')) {
                $table->dropColumn('is_rush');
            }
        });
    }
};
