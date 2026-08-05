<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesOrder extends Model
{
    protected $fillable = [
        'order_no', 'order_type', 'buyer_id', 'lc_id', 'modality', 'production_unit_id', 'subcontract_rate',
        'order_date', 'ship_date', 'status', 'currency', 'usd_rate', 'remarks', 'created_by', 'updated_by',
    ];

    protected $attributes = [
        'order_type' => 'buyer',
    ];

    protected function casts(): array
    {
        return [
            'order_date' => 'date',
            'ship_date' => 'date',
        ];
    }

    public const MODALITIES = [
        'own' => 'Own Production',
        'sewing_sub' => 'Sewing Subcontract',
        'complete_sub' => 'Complete Subcontract',
    ];

    public const STATUSES = [
        'open' => 'Open',
        'in_production' => 'In Production',
        'shipped' => 'Shipped',
        'closed' => 'Closed',
        'cancelled' => 'Cancelled',
    ];

    public const ORDER_TYPES = [
        'buyer' => 'Buyer Order',
        'stock' => 'Own Brand (Stock)',
    ];

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Buyer::class);
    }

    public function lc(): BelongsTo
    {
        return $this->belongsTo(Lc::class);
    }

    public function isStockOrder(): bool
    {
        return $this->order_type === 'stock';
    }

    /** Buyer display for lists — stock orders have none until the challan sells them. */
    public function buyerLabel(): string
    {
        return $this->buyer?->name ?? 'Own Brand';
    }

    public function productionUnit(): BelongsTo
    {
        return $this->belongsTo(ProductionUnit::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SalesOrderItem::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function challans(): HasMany
    {
        return $this->hasMany(DeliveryChallan::class);
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function totalQty(): int
    {
        return (int) $this->items->sum('order_qty');
    }

    public function totalValue(): float
    {
        return (float) $this->items->sum(fn ($i) => $i->order_qty * $i->unit_price);
    }

    public function modalityLabel(): string
    {
        return self::MODALITIES[$this->modality] ?? ucfirst($this->modality);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    /** Orders still accepting production entries. */
    public function scopeInProgress(Builder $query): Builder
    {
        return $query->whereIn('status', ['open', 'in_production']);
    }
}
