<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductionStage extends Model
{
    protected $fillable = [
        'name', 'sort_order', 'applies_to_own', 'applies_to_sewing_sub', 'applies_to_complete_sub', 'is_finished_goods', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'applies_to_own' => 'boolean',
            'applies_to_sewing_sub' => 'boolean',
            'applies_to_complete_sub' => 'boolean',
            'is_finished_goods' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** Maps a sales-order modality to the boolean column that enables a stage for it. */
    public const MODALITY_COLUMNS = [
        'own' => 'applies_to_own',
        'sewing_sub' => 'applies_to_sewing_sub',
        'complete_sub' => 'applies_to_complete_sub',
    ];

    public function entries(): HasMany
    {
        return $this->hasMany(ProductionEntry::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order');
    }

    public function scopeFinishedGoods(Builder $query): Builder
    {
        return $query->where('is_finished_goods', true);
    }

    public function scopeForModality(Builder $query, string $modality): Builder
    {
        return $query->where(self::MODALITY_COLUMNS[$modality] ?? 'applies_to_own', true);
    }

    public function appliesTo(string $modality): bool
    {
        $column = self::MODALITY_COLUMNS[$modality] ?? 'applies_to_own';

        return (bool) $this->{$column};
    }
}
