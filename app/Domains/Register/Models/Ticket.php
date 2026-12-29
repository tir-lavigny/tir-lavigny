<?php

namespace App\Domains\Register\Models;

use App\Domains\Stock\Contracts\StockMovementSource;
use App\Domains\Stock\Models\StockLocation;
use App\Domains\Stock\Models\StockMovement;
use App\LogsActivity;
use App\Models\Concerns\HasMoneyColumns;
use App\Models\Member;
use Database\Factories\Domains\Register\Models\TicketFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

/**
 * @property string $total
 * @property int $total_cents
 */
class Ticket extends Model implements StockMovementSource
{
    /** @use HasFactory<TicketFactory> */
    use HasFactory, HasMoneyColumns, LogsActivity, SoftDeletes;

    protected $fillable = [
        'total',
        'total_cents',
        'payment_method',
        'operating_day_id',
        'member_id',
        'sold_at',
        'stock_location_id',
    ];

    protected $hidden = ['total_cents'];

    protected $appends = ['total'];

    protected $casts = [
        'sold_at' => 'datetime',
        'total_cents' => 'integer',
    ];

    /** @return Attribute<string|null, array<string, int|null>> */
    protected function total(): Attribute
    {
        return $this->moneyAttribute('total');
    }

    protected static function booted(): void
    {
        static::deleting(function (Ticket $ticket) {
            if (! $ticket->isForceDeleting()) {
                return;
            }

            throw new LogicException(
                'Tickets cannot be permanently deleted.'
            );
        });

        static::deleted(function (Ticket $ticket) {
            $ticket->ticketItems()->delete();
        });

        static::restoring(function (Ticket $ticket) {
            throw new LogicException(
                'Deleted tickets cannot be restored because their stock movements are immutable.'
            );
        });
    }

    /**
     * @return BelongsTo<OperatingDay, $this>
     */
    public function operatingDay(): BelongsTo
    {
        return $this->belongsTo(OperatingDay::class);
    }

    /**
     * @return BelongsTo<Member, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class)->withTrashed();
    }

    /**
     * @return HasMany<TicketItem, $this>
     */
    public function ticketItems(): HasMany
    {
        return $this->hasMany(TicketItem::class);
    }

    /**
     * @return BelongsTo<StockLocation, $this>
     */
    public function stockLocation(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class);
    }

    public static function stockMovementLabel(int $id): string
    {
        return "Ticket #{$id}";
    }

    /**
     * @return MorphMany<StockMovement, $this>
     */
    public function stockMovements(): MorphMany
    {
        return $this->morphMany(StockMovement::class, 'reference');
    }
}
