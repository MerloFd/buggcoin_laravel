<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Foreign purchases: amount_cents keeps what was charged in BRL; these keep the origin.
     */
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->unsignedBigInteger('original_amount_cents')->nullable()->after('amount_cents');
            $table->char('original_currency', 3)->nullable()->after('original_amount_cents');
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropColumn(['original_amount_cents', 'original_currency']);
        });
    }
};
