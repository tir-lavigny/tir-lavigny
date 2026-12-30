<?php

namespace App\Domains\Stock\Models;

use App\Domains\Catalog\Models\Product;
use Database\Factories\Domains\Stock\Models\StockSnapshotLineFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class StockSnapshotLine extends Model
{
    /** @use HasFactory<StockSnapshotLineFactory> */
    use HasFactory;

    protected $fillable = [
        'stock_snapshot_id',
        'product_id',
        'quantity',
    ];

    protected $casts = [
        'quantity' => 'integer',
    ];

    /**
     * @return BelongsTo<StockSnapshot, $this>
     */
    public function stockSnapshot(): BelongsTo
    {
        return $this->belongsTo(StockSnapshot::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    protected static function booted(): void
    {
        static::deleting(function (StockSnapshotLine $line) {
            throw new LogicException('Stock snapshot lines cannot be deleted.');
        });
    }
}
