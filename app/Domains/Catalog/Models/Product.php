<?php

namespace App\Domains\Catalog\Models;

use App\Domains\Register\Models\TicketItem;
use App\Domains\Register\Models\Voucher;
use App\Domains\Stock\Models\StockCountLine;
use App\Domains\Stock\Models\StockMovement;
use App\Domains\Stock\Models\StockTransferLine;
use App\LogsActivity;
use App\Models\Concerns\HasMoneyColumns;
use Database\Factories\Domains\Catalog\Models\ProductFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property-read ProductProduct|null $pivot
 * @property string $unit_price
 * @property int $unit_price_cents
 */
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, HasMoneyColumns, LogsActivity, SoftDeletes;

    protected $fillable = [
        'name',
        'picture',
        'unit_price',
        'unit_price_cents',
        'allows_custom_price',
        'category_id',
        'is_stockable',
    ];

    protected $hidden = ['unit_price_cents'];

    protected $appends = ['unit_price'];

    protected $casts = [
        'allows_custom_price' => 'boolean',
        'is_stockable' => 'boolean',
        'unit_price_cents' => 'integer',
    ];

    /** @return Attribute<string|null, array<string, int|null>> */
    protected function unitPrice(): Attribute
    {
        return $this->moneyAttribute('unit_price');
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsToMany<Product, $this, ProductProduct, 'pivot'>
     */
    public function childProducts(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_product', 'product_id', 'child_product_id')
            ->using(ProductProduct::class)
            ->withPivot('quantity');
    }

    /**
     * @return BelongsToMany<Product, $this, ProductProduct, 'pivot'>
     */
    public function parentProducts(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_product', 'child_product_id', 'product_id')
            ->using(ProductProduct::class)
            ->withPivot('quantity');
    }

    /**
     * @return HasMany<TicketItem, $this>
     */
    public function ticketItems(): HasMany
    {
        return $this->hasMany(TicketItem::class);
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
     * @return HasMany<StockCountLine, $this>
     */
    public function stockCountLines(): HasMany
    {
        return $this->hasMany(StockCountLine::class);
    }

    /**
     * @return HasMany<StockTransferLine, $this>
     */
    public function stockTransferLines(): HasMany
    {
        return $this->hasMany(StockTransferLine::class);
    }

    /**
     * @return HasMany<PriceListItem, $this>
     */
    public function priceListItems(): HasMany
    {
        return $this->hasMany(PriceListItem::class);
    }

    public function isCorrection(): bool
    {
        return $this->name === 'Correction';
    }

    protected static function booted(): void
    {
        static::updating(function (Product $product) {
            if ($product->getOriginal('name') === 'Correction' && $product->isDirty(['name', 'category_id', 'unit_price_cents', 'allows_custom_price', 'is_stockable'])) {
                abort(422, 'Le produit Correction est protégé.');
            }
        });

        static::deleting(function (Product $product) {
            if ($product->isCorrection()) {
                abort(422, 'Le produit Correction est protégé.');
            }
        });
    }
}
