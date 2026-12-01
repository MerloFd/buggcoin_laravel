<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * - `category` now holds the category text of bank and manual entries alike.
     * - Installments as the bank reports them on card purchases ("3 de 10").
     * - The due date of a card's open bill.
     */
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->renameColumn('pluggy_category', 'category');
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->unsignedSmallInteger('installment_number')->nullable()->after('status');
            $table->unsignedSmallInteger('installment_total')->nullable()->after('installment_number');
        });

        Schema::table('accounts', function (Blueprint $table) {
            $table->date('bill_due_on')->nullable()->after('credit_limit_cents');
        });
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropColumn('bill_due_on');
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->dropColumn(['installment_number', 'installment_total']);
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->renameColumn('category', 'pluggy_category');
        });
    }
};
