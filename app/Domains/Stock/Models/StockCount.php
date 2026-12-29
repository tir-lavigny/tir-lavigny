<?php

namespace App\Domains\Stock\Models;

use App\Domains\Register\Models\Season;
use App\Domains\Stock\Enums\StockCountType;
use App\LogsActivity;
use Database\Factories\Domains\Stock\Models\StockCountFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use LogicException;

class StockCount extends Model
{
    /** @use HasFactory<StockCountFactory> */
    use HasFactory, LogsActivity;

    protected $fillable = [
        'season_id',
        'stock_location_id',
        'type',
        'status',
        'completed_at',
    ];

    protected $casts = [
        'type' => StockCountType::class,
        'completed_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Season, $this>
     */
    public function season(): BelongsTo
    {
        return $this->belongsTo(Season::class);
    }

    /**
     * @return BelongsTo<StockLocation, $this>
     */
    public function stockLocation(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class);
    }

    /**
     * @return HasMany<StockCountLine, $this>
     */
    public function stockCountLines(): HasMany
    {
        return $this->hasMany(StockCountLine::class);
    }

    /**
     * @return MorphMany<StockMovement, $this>
     */
    public function stockMovements(): MorphMany
    {
        return $this->morphMany(StockMovement::class, 'reference');
    }

    protected static function booted(): void
    {
        static::deleting(function (StockCount $count) {
            throw new LogicException('Stock counts cannot be deleted.');
        });
    }
}
