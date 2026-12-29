<?php

namespace App\Domains\Register\Models;

use App\Domains\Register\Services\SeasonCashLedger;
use App\Domains\Stock\Models\StockCount;
use App\Domains\Stock\Models\StockMovement;
use App\Domains\Stock\Models\StockTransfer;
use App\LogsActivity;
use App\Models\Concerns\HasMoneyColumns;
use Carbon\Carbon;
use Database\Factories\Domains\Register\Models\SeasonFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property string $initial_balance
 * @property int $initial_balance_cents
 * @property-read float|null $end_balance
 */
class Season extends Model
{
    /** @use HasFactory<SeasonFactory> */
    use HasFactory, HasMoneyColumns, LogsActivity, SoftDeletes;

    protected $fillable = [
        'name',
        'start_date',
        'end_date',
        'initial_balance',
        'initial_balance_cents',
    ];

    protected $hidden = ['initial_balance_cents', 'end_balance_cents'];

    protected $appends = ['initial_balance', 'end_balance'];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'initial_balance_cents' => 'integer',
    ];

    /** @return Attribute<string|null, array<string, int|null>> */
    protected function initialBalance(): Attribute
    {
        return $this->moneyAttribute('initial_balance');
    }

    /**
     * @param  Builder<Season>  $query
     */
    public function scopeCurrent(Builder $query): void
    {
        $today = Carbon::today('Europe/Zurich')->toDateString();

        $query->whereDate('start_date', '<=', $today)
            ->whereDate('end_date', '>=', $today)
            ->orderByDesc('start_date');
    }

    /**
     * @return HasMany<OperatingDay, $this>
     */
    public function operatingDays(): HasMany
    {
        return $this->hasMany(OperatingDay::class);
    }

    /**
     * @return HasMany<Voucher, $this>
     */
    public function vouchers(): HasMany
    {
        return $this->hasMany(Voucher::class);
    }

    /**
     * @return HasMany<StockMovement, $this>
     */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * @return HasMany<StockCount, $this>
     */
    public function stockCounts(): HasMany
    {
        return $this->hasMany(StockCount::class);
    }

    /**
     * @return HasMany<StockTransfer, $this>
     */
    public function stockTransfers(): HasMany
    {
        return $this->hasMany(StockTransfer::class);
    }

    /**
     * @return HasMany<CashMovement, $this>
     */
    public function cashMovements(): HasMany
    {
        return $this->hasMany(CashMovement::class);
    }

    public function getEndBalanceAttribute(): ?float
    {
        return app(SeasonCashLedger::class)->endBalance($this);
    }

    protected static function booted(): void
    {
        static::deleting(function (Season $season) {
            if ($season->operatingDays()->exists()) {
                abort(422, 'Impossible de supprimer cette saison car elle contient des journées.');
            }
            if ($season->vouchers()->exists()) {
                abort(422, 'Impossible de supprimer cette saison car elle contient des bons.');
            }
        });
    }
}
