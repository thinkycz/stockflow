<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Thinkycz\LaravelCore\Support\Resolver;

return new class extends Migration {
    public function up(): void
    {
        Resolver::resolveSchemaBuilder()->table('gift_voucher_batches', static function (Blueprint $table): void {
            $table->timestamp('archived_at')->nullable();
            $table->index(['user_id', 'archived_at', 'id']);
        });
    }

    public function down(): void
    {
        Resolver::resolveSchemaBuilder()->table('gift_voucher_batches', static function (Blueprint $table): void {
            $table->dropIndex(['user_id', 'archived_at', 'id']);
            $table->dropColumn('archived_at');
        });
    }
};
