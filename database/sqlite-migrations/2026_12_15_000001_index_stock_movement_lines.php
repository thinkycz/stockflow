<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Thinkycz\LaravelCore\Support\Resolver;

return new class extends Migration {
    /**
     * SQLite does not implicitly index foreign keys as MySQL does.
     */
    public function up(): void
    {
        $schema = Resolver::resolveSchemaBuilder();
        if (!$schema->hasIndex('stock_movement_items', ['stock_movement_id'])){
            $schema->table('stock_movement_items', static function (Blueprint $table): void {
                $table->index('stock_movement_id', 'movement_lines_by_movement');
            });
        }
    }

    /**
     * Only remove the explicit lookup index created by this migration.
     */
    public function down(): void
    {
        $schema = Resolver::resolveSchemaBuilder();
        if ($schema->hasIndex('stock_movement_items', 'movement_lines_by_movement')){
            $schema->table('stock_movement_items', static function (Blueprint $table): void {
                $table->dropIndex('movement_lines_by_movement');
            });
        }
    }
};
