<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\CatalogFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Catalog extends Model
{
    use BelongsToTenant;
    use SoftDeletes;

    /** @use HasFactory<CatalogFactory> */
    use HasFactory;

    /** Kategori tiket bawaan (EO tidak bisa menambah). Dipetakan ke catalog_categories per tenant. */
    public const TICKET_CATEGORIES = [
        'vip' => 'VIP',
        'reguler' => 'Reguler',
    ];

    // tenant_id, category_id & event_id di-set eksplisit oleh sistem domain
    protected $fillable = ['name', 'base_price', 'stock_qty', 'is_available', 'prep_minutes'];

    protected function casts(): array
    {
        return [
            'base_price' => 'integer',
            'stock_qty' => 'integer',
            'is_available' => 'boolean',
            'prep_minutes' => 'integer',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<CatalogCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(CatalogCategory::class, 'category_id');
    }

    /** Event tujuan tiket/item ini (null = data lama tanpa event). @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'event_id');
    }

    public function modifierGroups(): BelongsToMany
    {
    return $this->belongsToMany(
        ModifierGroup::class,
        'catalog_modifier_groups',
        'catalog_id',
        'modifier_group_id'
    )->withPivot(['tenant_id', 'sort_order'])
     ->orderBy('catalog_modifier_groups.sort_order');
    }
    public function scopeSellable(Builder $query): void
    {
    $query->where('is_available', true)->where('stock_qty', '>', 0);
    }
}
