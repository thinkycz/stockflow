<?php

declare(strict_types=1);

namespace App\Http\Validation;

use App\Enums\StockMovementClassificationEnum;
use App\Models\User;
use Thinkycz\LaravelCore\Validation\BaseValidity;
use Thinkycz\LaravelCore\Validation\Validity;

class InventoryCountValidity
{
    /**
     * Base validity.
     */
    public BaseValidity $baseValidity;

    /**
     * Constructor.
     */
    public function __construct(
        private readonly int|null $userId = null,
    ) {
        $this->baseValidity = new BaseValidity();
    }

    /**
     * Inject.
     */
    public static function inject(int|null $userId = null): self
    {
        return new self($userId ?? User::mustAuth()->getKey());
    }

    /**
     * Shared day filters for inventory and item movement history.
     *
     * @return array{from:list<string>,to:list<string>}
     */
    public static function historyDates(bool $hasStart): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($hasStart ? ['after_or_equal:from'] : [])],
        ];
    }

    /**
     * Store id validation rules (an active owned store).
     */
    public function storeId(): Validity
    {
        return $this->baseValidity->id()->exists('stores', 'id', [
            'user_id',
            (string) $this->userId,
            'status',
            'active',
        ]);
    }

    /**
     * Item id validation rules (any owned item).
     */
    public function itemId(): Validity
    {
        return $this->baseValidity->id()->exists('items', 'id', ['user_id', (string) $this->userId]);
    }

    /**
     * Inventory session id validation rules.
     */
    public function id(): Validity
    {
        return $this->baseValidity->id()->exists('inventory_sessions', 'id', ['user_id', (string) $this->userId]);
    }

    /**
     * Rows array validation rules.
     */
    public function rows(): Validity
    {
        return $this->baseValidity->make()->array(null)->min(1);
    }

    /**
     * Per-row quantity validation rules (integer, 0..999999, optional).
     *
     * A null quantity means "do not touch the existing on-hand quantity
     * for this row" and is filtered out before persistence by the
     * session service. The `nullable` presence flag is applied at the
     * controller level so this method stays purely about type and
     * range.
     */
    public function rowQuantity(): Validity
    {
        return $this->baseValidity->make()->numeric(999999999.999, 0)->decimal(0, 3);
    }

    /**
     * Per-row note validation rules (optional text).
     */
    public function rowNote(): Validity
    {
        return $this->baseValidity->make()->text();
    }

    /**
     * Per-row inventory difference classification.
     */
    public function rowClassification(): Validity
    {
        return $this->baseValidity->make()->inString(StockMovementClassificationEnum::values());
    }

    /**
     * Final inventory date validation rules.
     */
    public function countedOn(): Validity
    {
        return $this->baseValidity->date()->beforeOrEqual('today');
    }
}
