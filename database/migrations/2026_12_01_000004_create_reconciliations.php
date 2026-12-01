<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Reconciliation: the app suggests, the owner confirms. Until then nothing changes.
     */
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            // Confirmed transfer between own accounts: out of every total.
            $table->boolean('is_transfer')->default(false)->after('status');
            // Confirmed duplicate: the manual entry points to the bank one, the source of truth.
            $table->foreignId('merged_into_id')->nullable()->after('is_transfer')
                ->constrained('transactions')->nullOnDelete();
        });

        Schema::create('reconciliations', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 12); // duplicate, transfer
            // duplicate: a = manual, b = bank. transfer: a = out, b = in.
            $table->foreignId('transaction_a_id')->constrained('transactions')->cascadeOnDelete();
            $table->foreignId('transaction_b_id')->constrained('transactions')->cascadeOnDelete();
            $table->string('status', 10)->default('pending'); // pending, accepted, rejected
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            // A pair is suggested once; a rejected pair is never suggested again.
            $table->unique(['kind', 'transaction_a_id', 'transaction_b_id']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reconciliations');

        Schema::table('transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('merged_into_id');
            $table->dropColumn('is_transfer');
        });
    }
};
