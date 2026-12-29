<?php

namespace App\Domains\Catalog\Models;

use App\LogsActivity;
use Database\Factories\Domains\Catalog\Models\PriceListFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PriceList extends Model
{
    /** @use HasFactory<PriceListFactory> */
    use HasFactory, LogsActivity;

    protected $fillable = [
        'name',
        'notes',
        'is_active',
        'last_applied_at',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'last_applied_at' => 'datetime',
    ];

    /**
     * @return HasMany<PriceListItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PriceListItem::class);
    }

    /**
     * @return Collection<int, PriceListItem>
     */
    public function itemsWithDeletedProducts(): Collection
    {
        return $this->items()->with(['product' => fn ($query) => $query->withTrashed()])->get();
    }
}
