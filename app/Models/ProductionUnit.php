<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductionUnit extends Model
{
    protected $fillable = [
        'name', 'code', 'type', 'address', 'contact_person', 'phone', 'is_active',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public const TYPES = [
        'own' => 'Own',
        'subcontract' => 'Subcontract',
    ];

    public function entries(): HasMany
    {
        return $this->hasMany(ProductionEntry::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOwn(Builder $query): Builder
    {
        return $query->where('type', 'own');
    }

    public function scopeSubcontract(Builder $query): Builder
    {
        return $query->where('type', 'subcontract');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst($this->type);
    }
}
