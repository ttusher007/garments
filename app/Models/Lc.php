<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Lc extends Model
{
    protected $fillable = [
        'lc_no', 'buyer_id', 'lc_date', 'expiry_date', 'last_shipment_date',
        'amount_usd', 'bank', 'status', 'remarks',
    ];

    protected function casts(): array
    {
        return [
            'lc_date' => 'date',
            'expiry_date' => 'date',
            'last_shipment_date' => 'date',
        ];
    }

    public const STATUSES = [
        'open' => 'Open',
        'amended' => 'Amended',
        'closed' => 'Closed',
        'cancelled' => 'Cancelled',
    ];

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Buyer::class);
    }

    public function salesOrders(): HasMany
    {
        return $this->hasMany(SalesOrder::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(CommercialInvoice::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', ['open', 'amended']);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }
}
