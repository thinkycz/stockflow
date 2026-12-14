<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Keep legacy headers readable while upgrading the ledger from its lines.
     */
    public function up(): void
    {
        Schema::table('stock_movements', static function (Blueprint $table): void {
            $table->decimal('exact_quantity', 20, 3)->nullable();
            $table->char('request_key', 64)->nullable()->unique();
            $table->char('request_hash', 64)->nullable();
        });
        Schema::table('bank_statements', static function (Blueprint $table): void {
            $table->unsignedBigInteger('review_revision')->default(0);
        });
        DB::table('stock_movements')->update([
            'exact_quantity' => DB::raw('(SELECT ROUND(SUM(ABS(COALESCE(quantity_difference, quantity))), 3) FROM stock_movement_items WHERE stock_movement_id = stock_movements.id)'),
        ]);
    }
};
