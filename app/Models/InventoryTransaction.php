<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryTransaction extends Model
{
    protected $fillable = [
        'date', 'type', 'item_id', 'qty', 'rate', 'purchase_order_item_id',
        'sales_order_id', 'production_unit_id', 'remarks', 'created_by',
    ];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    public const TYPES = [
        'receipt' => 'Receipt (In)',
        'issue' => 'Issue (Out)',
        'adjustment' => 'Adjustment',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ProductionUnit::class, 'production_unit_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Signed effect on stock: receipts and adjustments add, issues subtract. */
    public function signedQty(): float
    {
        return $this->type === 'issue' ? -(float) $this->qty : (float) $this->qty;
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst($this->type);
    }

    public function scopeBetween(Builder $query, ?string $from, ?string $to): Builder
    {
        return $query
            ->when($from, fn ($q) => $q->whereDate('date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('date', '<=', $to));
    }
}
