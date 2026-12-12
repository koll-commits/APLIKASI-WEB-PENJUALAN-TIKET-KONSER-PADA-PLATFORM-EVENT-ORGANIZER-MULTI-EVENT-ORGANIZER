<?php

namespace App\Modules\Ordering\Data;

/**
 * Baris keranjang HASIL REVALIDASI. Harga selalu dihitung ulang dari basis data.
 *
 * @phpstan-type ModifierShape array{id: int, group_id: int, group_name: string, name: string, price_delta: int}
 */
final readonly class CartLine
{
    /**
     * @param list<ModifierShape> $modifiers
     * @param list<string> $issues catalog_unavailable|insufficient_stock|price_changed|modifier_unavailable
     */
    public function __construct(
        public string $lineKey,
        public int $catalogId,
        public int $tenantId,
        public string $tenantName,
        public string $name,
        public int $quantity,
        public int $unitPrice,
        public int $priceAtAdd,
        public int $prepMinutes,
        public array $modifiers,
        public int $modifierTotal,
        public int $lineTotal,
        public bool $available,
        public array $issues,
        public ?string $note = null,
    ) {}

    public function priceChanged(): bool
    {
        return in_array('price_changed', $this->issues, true);
    }
}