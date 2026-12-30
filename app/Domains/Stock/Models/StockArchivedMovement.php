<?php

namespace App\Domains\Stock\Models;

use App\Domains\Catalog\Models\Product;
use Database\Factories\Domains\Stock\Models\StockArchivedMovementFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

class StockArchivedMovement extends Model
{
    /** @use HasFactory<StockArchivedMovementFactory> */
    use HasFactory;

    protected $fillable = [
        'stock_location_id',
        'product_id',
        'season_id',
        'quantity',
        'type',
        'reference_type',
        'reference_id',
        'reason',
        'original_created_at',
        'original_updated_at',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'original_created_at' => 'datetime',
        'original_updated_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<StockLocation, $this>
     */
    public function stockLocation(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    protected static function booted(): void
    {
        static::deleting(function (StockArchivedMovement $movement) {
            throw new LogicException('Archived stock movements cannot be deleted.');
        });
    }
}
