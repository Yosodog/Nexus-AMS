<?php

use App\Support\Database\WorldReference;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('milcom_counter_reimbursements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('operation_id');
            WorldReference::nation(
                $table,
                constraintName: 'milcom_reimb_nation_fk',
            )->restrictOnDeleteInStandalone();
            $table->unsignedInteger('payment_number');
            $table->foreignId('account_id');
            $table->foreignId('manual_transaction_id')->nullable();
            $table->foreignId('reimbursed_by')->nullable();
            $table->decimal('gasoline', 14, 2)->default(0);
            $table->decimal('munitions', 14, 2)->default(0);
            $table->decimal('steel', 14, 2)->default(0);
            $table->decimal('aluminum', 14, 2)->default(0);
            $table->decimal('resources_cost', 20, 2)->default(0);
            $table->decimal('unit_loss_cost', 14, 2)->default(0);
            $table->decimal('infra_loss_cost', 14, 2)->default(0);
            $table->decimal('total_cost', 14, 2)->default(0);
            $table->decimal('steel_price', 12, 2)->default(0);
            $table->decimal('aluminum_price', 12, 2)->default(0);
            $table->string('note')->nullable();
            $table->json('meta')->nullable();
            $table->string('idempotency_key', 64);
            $table->timestamps();

            $table->foreign('operation_id', 'milcom_reimb_op_fk')
                ->references('id')->on('milcom_operations')->restrictOnDelete();
            $table->foreign('account_id', 'milcom_reimb_account_fk')
                ->references('id')->on('accounts')->restrictOnDelete();
            $table->foreign('manual_transaction_id', 'milcom_reimb_transaction_fk')
                ->references('id')->on('manual_transactions')->nullOnDelete();
            $table->foreign('reimbursed_by', 'milcom_reimb_user_fk')
                ->references('id')->on('users')->nullOnDelete();
            $table->unique('idempotency_key', 'milcom_reimb_idempotency_unique');
            $table->unique(
                ['operation_id', 'nation_id', 'payment_number'],
                'milcom_reimb_payment_unique'
            );
        });

        Schema::create('milcom_counter_reimbursement_wars', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reimbursement_id');
            $table->foreignId('operation_id');
            $table->unsignedBigInteger('war_id')
                ->comment('Kept without a foreign key so a deleted and re-synced war stays claimed.');
            $table->timestamps();

            $table->foreign('reimbursement_id', 'milcom_reimb_war_reimb_fk')
                ->references('id')->on('milcom_counter_reimbursements')->restrictOnDelete();
            $table->foreign('operation_id', 'milcom_reimb_war_op_fk')
                ->references('id')->on('milcom_operations')->restrictOnDelete();
            $table->unique('war_id', 'milcom_reimb_war_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('milcom_counter_reimbursement_wars');
        Schema::dropIfExists('milcom_counter_reimbursements');
    }
};
