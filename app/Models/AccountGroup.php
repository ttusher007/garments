<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AccountGroup extends Model
{
    protected $fillable = ['master_group_id', 'parent_id', 'name', 'code', 'party_type', 'is_system', 'sort_order'];

    protected function casts(): array
    {
        return ['is_system' => 'boolean'];
    }

    public function masterGroup(): BelongsTo
    {
        return $this->belongsTo(MasterGroup::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(AccountGroup::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(AccountGroup::class, 'parent_id');
    }

    public function ledgers(): HasMany
    {
        return $this->hasMany(Ledger::class);
    }

    public function isParty(): bool
    {
        return ! is_null($this->party_type);
    }

    public function scopeParties(Builder $query): Builder
    {
        return $query->whereNotNull('party_type');
    }

    public function getPathAttribute(): string
    {
        $segments = [$this->name];
        $node = $this->parent;
        while ($node) {
            array_unshift($segments, $node->name);
            $node = $node->parent;
        }

        return implode(' › ', $segments);
    }
}
