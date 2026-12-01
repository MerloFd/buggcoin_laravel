<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pluggy's operationType (PIX, PAGAMENTO_FATURA, ESTORNO…): tells a card bill
     * payment or a refund apart even when the category comes empty.
     */
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->string('operation_type', 40)->nullable()->after('category');
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropColumn('operation_type');
        });
    }
};
