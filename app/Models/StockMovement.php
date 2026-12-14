<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\StockMovementOriginEnum;
use App\Enums\StockMovementTypeEnum;
use App\Models\Concerns\BelongsToUser;
use Database\Factories\StockMovementFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;
use Thinkycz\LaravelCore\Models\BaseModel;
use Thinkycz\LaravelCore\Support\Typer;

class StockMovement extends BaseModel
{
    use BelongsToUser;
    /** @use HasFactory<StockMovementFactory> */
    use HasFactory;

    /**
     * The table associated with the model.
     */
    protected $table = 'stock_movements';

    /**
     * Scope a query to only include movements matching the search term.
     *
     * @param Builder<StockMovement> $query
     */
    public static function scopeSearch(Builder $query, string $search): void
    {
        $query->where('number', 'like', '%' . $search . '%');
    }

    /**
     * Restrict the query to a curated set of columns for list views.
     *
     * @param Builder<StockMovement> $query
     *
     * @return Builder<StockMovement>
     */
    public static function querySelect(Builder $query): Builder
    {
        return $query->select(['id', 'user_id', 'number', 'type', 'occurred_at', 'origin', 'inventory_session_id', 'reversal_of_id', 'store_id', 'source_store_id', 'note', 'reversal_reason', 'reversed_at', 'created_by', 'total_quantity', 'exact_quantity', 'items_count', 'total_value', 'created_at', 'updated_at']);
    }

    /**
     * Filter by type.
     *
     * @param Builder<StockMovement> $query
     */
    public static function scopeOfType(Builder $query, StockMovementTypeEnum $type): void
    {
        $query->where('type', $type->value);
    }

    /**
     * Filter by store.
     *
     * @param Builder<StockMovement> $query
     */
    public static function scopeForStore(Builder $query, int $storeId): void
    {
        $query->where('store_id', $storeId);
    }

    /**
     * Filter movements created on or after a date.
     *
     * @param Builder<StockMovement> $query
     */
    public static function scopeFromDate(Builder $query, string $date): void
    {
        $query->where('occurred_at', '>=', $date);
    }

    /**
     * Filter movements created on or before a date.
     *
     * @param Builder<StockMovement> $query
     */
    public static function scopeUntilDate(Builder $query, string $date): void
    {
        $query->where('occurred_at', '<=', $date);
    }

    /**
     * Owning user id.
     */
    public function getUserId(): int
    {
        return Typer::assertInt($this->getAttribute('user_id'));
    }

    /**
     * Store relationship.
     *
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id');
    }

    /**
     * Source store relationship for transfers.
     *
     * @return BelongsTo<Store, $this>
     */
    public function sourceStore(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'source_store_id');
    }

    /**
     * Creator relationship.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Inventory session that generated this reconciliation.
     *
     * @return BelongsTo<InventorySession, $this>
     */
    public function inventorySession(): BelongsTo
    {
        return $this->belongsTo(InventorySession::class, 'inventory_session_id');
    }

    /**
     * @return BelongsTo<StockMovement, $this>
     */
    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    /**
     * Movement items relationship.
     *
     * @return HasMany<StockMovementItem, $this>
     */
    public function movementItems(): HasMany
    {
        return $this->hasMany(StockMovementItem::class, 'stock_movement_id');
    }

    /**
     * Items relationship (through movement items).
     *
     * @return BelongsToMany<Item, $this>
     */
    public function items(): BelongsToMany
    {
        return $this->belongsToMany(Item::class, 'stock_movement_items', 'stock_movement_id', 'item_id')
            ->withPivot(['quantity', 'total', 'quantity_before', 'quantity_after', 'quantity_difference', 'adjustment_reason']);
    }

    /**
     * Loaded or queried destination store.
     */
    public function getStore(): Store|null
    {
        if ($this->relationLoaded('store')) {
            return $this->assertNullableRelation('store', Store::class);
        }

        return $this->store()->first();
    }

    /**
     * Loaded or queried source store.
     */
    public function getSourceStore(): Store|null
    {
        if ($this->relationLoaded('sourceStore')) {
            return $this->assertNullableRelation('sourceStore', Store::class);
        }

        return $this->sourceStore()->first();
    }

    /**
     * Loaded or queried creator.
     */
    public function getCreator(): User|null
    {
        if ($this->relationLoaded('creator')) {
            return $this->assertNullableRelation('creator', User::class);
        }

        return $this->creator()->first();
    }

    /**
     * Loaded or queried movement rows.
     *
     * @return Collection<array-key, StockMovementItem>
     */
    public function getMovementItems(): Collection
    {
        if ($this->relationLoaded('movementItems')) {
            return $this->assertRelationshipCollection('movementItems', StockMovementItem::class);
        }

        return $this->movementItems()->get();
    }

    /**
     * Loaded or queried movement items.
     *
     * @return Collection<array-key, Item>
     */
    public function getItems(): Collection
    {
        if ($this->relationLoaded('items')) {
            return $this->assertRelationshipCollection('items', Item::class);
        }

        return $this->items()->get();
    }

    /**
     * Pivot quantity getter for item detail movement rows.
     */
    public function getPivotQuantity(): float|null
    {
        return Typer::parseNullableFloat($this->readPivotAttribute('quantity'));
    }

    /**
     * Pivot quantity-before getter for adjustment rows.
     */
    public function getPivotQuantityBefore(): float|null
    {
        return Typer::parseNullableFloat($this->readPivotAttribute('quantity_before'));
    }

    /**
     * Pivot quantity-after getter for adjustment rows.
     */
    public function getPivotQuantityAfter(): float|null
    {
        return Typer::parseNullableFloat($this->readPivotAttribute('quantity_after'));
    }

    /**
     * Pivot quantity-difference getter for movement rows.
     */
    public function getPivotQuantityDifference(): float|null
    {
        return Typer::parseNullableFloat($this->readPivotAttribute('quantity_difference'));
    }

    /**
     * Pivot adjustment reason getter.
     */
    public function getPivotAdjustmentReason(): string|null
    {
        return Typer::assertNullableString($this->readPivotAttribute('adjustment_reason'));
    }

    /**
     * Number getter.
     */
    public function getNumber(): string
    {
        return $this->assertString('number');
    }

    /**
     * Type getter.
     */
    public function getType(): StockMovementTypeEnum
    {
        $value = $this->getAttribute('type');

        if ($value instanceof StockMovementTypeEnum) {
            return $value;
        }

        return StockMovementTypeEnum::from(Typer::assertString($value));
    }

    /**
     * Display label key for UI.
     */
    public function getDisplayLabelKey(): string
    {
        if ($this->getType() !== StockMovementTypeEnum::TRANSFER) {
            return $this->getType()->value;
        }

        $sourceStore = $this->getSourceStore();
        $destinationStore = $this->getStore();
        if (
            $sourceStore instanceof Store &&
            $destinationStore instanceof Store &&
            $sourceStore->isWarehouse() &&
            !$destinationStore->isWarehouse()
        ) {
            return 'outgoing';
        }

        return $this->getType()->value;
    }

    /**
     * Time when the stock event occurred.
     */
    public function getOccurredAt(): Carbon
    {
        return Typer::assertCarbon($this->getAttribute('occurred_at'));
    }

    /**
     * Origin of the movement.
     */
    public function getOrigin(): StockMovementOriginEnum
    {
        $value = $this->getAttribute('origin');

        if ($value instanceof StockMovementOriginEnum) {
            return $value;
        }

        return StockMovementOriginEnum::from(Typer::assertString($value));
    }

    /**
     * Linked inventory session id.
     */
    public function getInventorySessionId(): int|null
    {
        return $this->assertNullableInt('inventory_session_id');
    }

    /**
     * Original movement id when this row is a reversal.
     */
    public function getReversalOfId(): int|null
    {
        return $this->assertNullableInt('reversal_of_id');
    }

    /**
     * Administrator-provided reversal reason.
     */
    public function getReversalReason(): string|null
    {
        return $this->assertNullableString('reversal_reason');
    }

    /**
     * Timestamp marking an original movement as reversed.
     */
    public function getReversedAt(): Carbon|null
    {
        return Typer::assertNullableCarbon($this->getAttribute('reversed_at'));
    }

    /**
     * Store id getter.
     */
    public function getStoreId(): int|null
    {
        return $this->assertNullableInt('store_id');
    }

    /**
     * Source store id getter.
     */
    public function getSourceStoreId(): int|null
    {
        return $this->assertNullableInt('source_store_id');
    }

    /**
     * Created at date string getter (Y-m-d).
     */
    public function getCreatedAtDate(): string
    {
        return $this->getCreatedAt()->toDateString();
    }

    /**
     * Note getter.
     */
    public function getNote(): string|null
    {
        return $this->assertNullableString('note');
    }

    /**
     * Created by getter.
     */
    public function getCreatedBy(): int|null
    {
        return $this->assertNullableInt('created_by');
    }

    /**
     * Total quantity getter.
     */
    public function getTotalQuantity(): float|int
    {
        $quantity = Typer::parseFloat($this->getAttribute('exact_quantity') ?? $this->getAttribute('total_quantity'));

        return $quantity === \floor($quantity) ? (int) $quantity : $quantity;
    }

    /**
     * Identify retries of the same normalized command.
     */
    public function matchesRequest(string $hash): bool
    {
        return $hash === $this->getAttribute('request_hash');
    }

    /**
     * Total value getter.
     */
    public function getTotalValue(): float
    {
        return (float) Typer::assertString($this->getAttribute('total_value'));
    }

    /**
     * Net signed value for inventory reconciliation movements.
     */
    public function getNetValue(): float
    {
        if ($this->getType() !== StockMovementTypeEnum::INVENTORY_RECONCILIATION) {
            return $this->getTotalValue();
        }

        return \round($this->getMovementItems()->sum(
            static fn(StockMovementItem $item): float => $item->getSignedTotal(),
        ), 2);
    }

    /**
     * Item count getter.
     */
    public function getItemsCount(): int
    {
        $count = $this->getAttribute('movement_items_count');

        if ($count !== null) {
            return Typer::assertInt($count);
        }

        $persistedCount = $this->getAttribute('items_count');
        if ($persistedCount !== null) {
            return Typer::assertInt($persistedCount);
        }

        return $this->movementItems()->count();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'reversed_at' => 'datetime',
            'total_quantity' => 'integer',
            'total_value' => 'decimal:2',
        ];
    }

    /**
     * Read a belongs-to-many pivot attribute without triggering Eloquent accessors.
     */
    private function readPivotAttribute(string $key): mixed
    {
        $pivot = $this->getAttribute('pivot');

        if (!$pivot instanceof Pivot) {
            return null;
        }

        return $pivot->getAttribute($key);
    }
}
