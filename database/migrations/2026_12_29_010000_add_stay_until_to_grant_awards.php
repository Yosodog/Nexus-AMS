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
        Schema::table('grant_applications', function (Blueprint $table) {
            $table->dateTime('stay_until')->nullable()->after('disbursed_at');
            $table->index('stay_until', 'grant_apps_stay_until_idx');
        });

        Schema::table('city_grant_requests', function (Blueprint $table) {
            $table->dateTime('stay_until')->nullable()->after('approved_at');
            $table->index('stay_until', 'city_grant_requests_stay_until_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('city_grant_requests', function (Blueprint $table) {
            $table->dropIndex('city_grant_requests_stay_until_idx');
            $table->dropColumn('stay_until');
        });

        Schema::table('grant_applications', function (Blueprint $table) {
            $table->dropIndex('grant_apps_stay_until_idx');
            $table->dropColumn('stay_until');
        });
    }
};
