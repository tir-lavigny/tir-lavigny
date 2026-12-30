<?php

namespace App\Domains\Stock\Models;

use App\Domains\Catalog\Models\Product;
use App\Domains\Stock\Enums\StockMovementType;
use App\LogsActivity;
use Database\Factories\Domains\Stock\Models\StockMovementFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\DB;
use LogicException;

class StockMovement extends Model
{
    /** @use HasFactory<StockMovementFactory> */
    use HasFactory, LogsActivity;

    protected $fillable = [
        'stock_location_id',
        'product_id',
        'season_id',
        'quantity',
        'type',
        'reference_type',
        'reference_id',
        'reason',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'type' => StockMovementType::class,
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

    /**
     * Includes the movements archived by a compaction, with a negative id: both tables number their rows from 1.
     *
     * @param  Builder<StockMovement>  $query
     */
    public function scopeWithArchived(Builder $query): void
    {
        $columns = ['stock_location_id', 'product_id', 'season_id', 'quantity', 'type', 'reference_type', 'reference_id', 'reason'];

        $archived = DB::table('stock_archived_movements')
            ->select($columns)
            ->selectRaw('-id as id, original_created_at as created_at, original_updated_at as updated_at');

        $query->fromSub(
            DB::table('stock_movements')->select([...$columns, 'id', 'created_at', 'updated_at'])->unionAll($archived),
            'stock_movements',
        );
    }

    protected static function booted(): void
    {
        static::deleting(function (StockMovement $movement) {
            throw new LogicException('Stock movements cannot be deleted.');
        });
    }
}
