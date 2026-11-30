<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inquiry_customizations', function (Blueprint $table) {
            if (! Schema::hasColumn('inquiry_customizations', 'logo_status')) {
                $table->string('logo_status', 32)->nullable()->default('pending')->after('design_file_path');
            }
            if (! Schema::hasColumn('inquiry_customizations', 'logo_verified_by')) {
                $table->unsignedBigInteger('logo_verified_by')->nullable()->after('logo_status');
            }
            if (! Schema::hasColumn('inquiry_customizations', 'logo_verified_at')) {
                $table->timestamp('logo_verified_at')->nullable()->after('logo_verified_by');
            }
            if (! Schema::hasColumn('inquiry_customizations', 'logo_remarks')) {
                $table->text('logo_remarks')->nullable()->after('logo_verified_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('inquiry_customizations', function (Blueprint $table) {
            foreach (['logo_remarks', 'logo_verified_at', 'logo_verified_by', 'logo_status'] as $col) {
                if (Schema::hasColumn('inquiry_customizations', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
