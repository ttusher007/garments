<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesOrderItem extends Model
{
    protected $fillable = [
        'sales_order_id', 'style_id', 'color_id', 'description', 'order_qty', 'unit_price',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }

    public function style(): BelongsTo
    {
        return $this->belongsTo(Style::class);
    }

    public function color(): BelongsTo
    {
        return $this->belongsTo(Color::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(ProductionEntry::class);
    }

    public function challanItems(): HasMany
    {
        return $this->hasMany(DeliveryChallanItem::class);
    }
}
