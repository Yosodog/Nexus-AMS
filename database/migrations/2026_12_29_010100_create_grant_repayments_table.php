<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * `active_key` is 1 for every flag that still settles its grant and null once a flag has been
     * released, so a grant can hold one live flag while keeping any number of released ones.
     */
    public function up(): void
    {
        Schema::create('grant_repayments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('nation_id');
            $table->string('leader_name')->nullable();
            $table->string('nation_name')->nullable();
            $table->string('program', 32);
            $table->unsignedBigInteger('source_id');
            $table->string('label');
            $table->json('amounts');
            $table->dateTime('granted_at');
            $table->dateTime('stay_until');
            $table->string('detected_by', 32);
            $table->dateTime('detected_at');
            $table->string('status', 32)->default('outstanding');
            $table->unsignedTinyInteger('active_key')->nullable()->default(1);
            $table->foreignId('resolved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('resolved_at')->nullable();
            $table->timestamps();

            $table->unique(['program', 'source_id', 'active_key'], 'grant_repayments_one_active_unique');
            $table->index(['status', 'nation_id'], 'grant_repayments_status_nation_idx');
            $table->index('nation_id', 'grant_repayments_nation_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('grant_repayments');
    }
};
