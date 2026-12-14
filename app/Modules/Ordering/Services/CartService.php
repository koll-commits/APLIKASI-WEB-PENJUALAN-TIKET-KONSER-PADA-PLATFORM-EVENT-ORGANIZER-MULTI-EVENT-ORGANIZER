<?php

namespace App\Modules\Ordering\Services;

use App\Models\Catalog;
use App\Models\CustomerSession;
use App\Models\Event;
use App\Models\ModifierGroup;
use App\Models\ModifierOption;
use App\Modules\Ordering\Data\CartLine;
use App\Modules\Ordering\Data\CartView;
use App\Modules\Ordering\Exceptions\CartException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;

final class CartService
{
    private const KEY_PREFIX = 'cart:';
    private const MAX_QTY_PER_LINE = 20;
    private const MAX_LINES = 50;
    private const FALLBACK_TTL_SECONDS = 14400; // 4 jam
    public const NOTE_MAX_LENGTH = 200;

    /** @param list<int> $modifierOptionIds */
    public function add(CustomerSession $session, int $catalogId, int $quantity = 1, array $modifierOptionIds = [], ?string $note = null): void
    {
        if ($quantity < 1) {
            throw CartException::invalidQuantity();
        }

        $catalog = $this->orderableCatalog($session, $catalogId);
        if ($catalog === null) {
            throw $this->catalogExistsInEvent($session, $catalogId)
                ? CartException::soldOut()
                : CartException::catalogNotOrderable();
        }

        $modifierIds = $this->normalizeModifierIds($modifierOptionIds);
        $options = $this->validModifierOptions($catalog, $modifierIds);
        $this->assertSelectionRules($catalog, $options);
        $note = $this->sanitizeNote($note);

        $lineKey = $this->lineKey($catalogId, $modifierIds, $note);
        $modifierTotal = (int) $options->sum('price_delta');

        $this->withLock($session, function () use ($session, $catalog, $lineKey, $quantity, $modifierIds, $note, $modifierTotal): void {
            $items = $this->load($session);
            $existingQty = isset($items[$lineKey]) ? (int) $items[$lineKey]['quantity'] : 0;
            $newQty = min($existingQty + $quantity, self::MAX_QTY_PER_LINE);

            if (! isset($items[$lineKey]) && count($items) >= self::MAX_LINES) {
                throw CartException::tooManyLines();
            }

            $items[$lineKey] = [
                'line_key' => $lineKey,
                'catalog_id' => $catalog->id,
                'tenant_id' => $catalog->tenant_id,
                'quantity' => $newQty,
                'modifier_option_ids' => $modifierIds,
                'note' => $note,
                'price_at_add' => (int) $catalog->base_price + $modifierTotal,
                'name_at_add' => (string) $catalog->name,
                'tenant_name_at_add' => (string) $catalog->tenant->display_name,
            ];

            $this->persist($session, $items);
        });
    }

    /** @return Collection<int, ModifierGroup> */
    public function modifierGroupsFor(CustomerSession $session, int $catalogId): Collection
    {
        $catalog = $this->orderableCatalog($session, $catalogId);

        /** @var Collection<int, ModifierGroup> $groups */
        $groups = $catalog === null
            ? ModifierGroup::query()->whereRaw('1 = 0')->get()
            : $catalog->modifierGroups()
                ->withoutGlobalScope('tenant')
                ->where('modifier_groups.tenant_id', $catalog->tenant_id)
                ->where('modifier_groups.is_active', true)
                ->with(['options' => fn ($q) => $q->withoutGlobalScope('tenant')->orderBy('price_delta')->orderBy('id')])
                ->get();

        return $groups;
    }

    public function setQuantity(CustomerSession $session, string $lineKey, int $quantity): void
    {
        $this->withLock($session, function () use ($session, $lineKey, $quantity): void {
            $items = $this->load($session);
            if (! isset($items[$lineKey])) {
                return;
            }

            if ($quantity < 1) {
                unset($items[$lineKey]);
            } else {
                $items[$lineKey]['quantity'] = min($quantity, self::MAX_QTY_PER_LINE);
            }

            $this->persist($session, $items);
        });
    }

    public function remove(CustomerSession $session, string $lineKey): void
    {
        $this->withLock($session, function () use ($session, $lineKey): void {
            $items = $this->load($session);
            if (! isset($items[$lineKey])) {
                return;
            }
            unset($items[$lineKey]);
            $this->persist($session, $items);
        });
    }

    public function clear(CustomerSession $session): void
    {
        Redis::del($this->key($session));
    }

    public function view(CustomerSession $session): CartView
    {
        $items = $this->load($session);
        if ($items === []) {
            return new CartView([], 0, 0, false);
        }

        $event = Event::query()->find($session->event_id);
        $catalogs = Catalog::query()
            ->withoutGlobalScope('tenant')
            ->with('tenant:id,display_name,status,event_id')
            ->whereIn('id', array_column($items, 'catalog_id'))
            ->get()
            ->keyBy('id');

        $lines = [];
        $subtotal = 0;
        $totalQuantity = 0;
        $blocking = false;

        foreach ($items as $item) {
            $line = $this->revalidateLine($session, $item, $catalogs->get($item['catalog_id']), $event);
            $lines[] = $line;
            $totalQuantity += $line->quantity;

            if ($line->available) {
                $subtotal += $line->lineTotal;
            } else {
                $blocking = true;
            }
        }

        [$taxAmount, $serviceFeeAmount] = $this->chargesFor($lines, $event);

        return new CartView($lines, $subtotal, $totalQuantity, $blocking, $taxAmount, $serviceFeeAmount);
    }

    /** @param list<CartLine> $lines @return array{0: int, 1: int} */
    private function chargesFor(array $lines, ?Event $event): array
    {
        if ($event === null) {
            return [0, 0];
        }

        $subtotals = [];
        foreach ($lines as $line) {
            if ($line->available) {
                $subtotals[$line->tenantId] = ($subtotals[$line->tenantId] ?? 0) + $line->lineTotal;
            }
        }

        $tax = 0;
        $fee = 0;
        foreach ($subtotals as $tenantSubtotal) {
            $tax += (int) round($tenantSubtotal * (float) $event->tax_rate);
            $fee += (int) round($tenantSubtotal * (float) $event->service_fee_rate);
        }

        return [$tax, $fee];
    }

    /** @param array<string, mixed> $item */
    private function revalidateLine(CustomerSession $session, array $item, ?Catalog $catalog, ?Event $event): CartLine
    {
        $quantity = (int) $item['quantity'];
        $issues = [];
        $available = true;

        $tenantActive = $catalog !== null
            && $catalog->tenant !== null
            && $catalog->tenant->status === 'active'
            && ($catalog->tenant->event_id === $session->event_id
                || ($event?->tenant_id !== null && $catalog->tenant->id === $event->tenant_id))
            && ($catalog->event_id === null || $catalog->event_id === $session->event_id);

        if ($catalog === null || ! $tenantActive || ! $catalog->is_available) {
            $issues[] = 'catalog_unavailable';
            $available = false;
        }

        $storedModifierIds = is_array($item['modifier_option_ids'] ?? null) ? $item['modifier_option_ids'] : [];
        $modifierIds = $this->normalizeModifierIds($storedModifierIds);
        $options = $modifierIds === [] || $catalog === null
            ? collect()
            : ModifierOption::query()
                ->withoutGlobalScope('tenant')
                ->with('group:id,name')
                ->where('tenant_id', $catalog->tenant_id)
                ->whereIn('id', $modifierIds)
                ->get();

        if (count($options) !== count($modifierIds) || $options->contains(fn (ModifierOption $o): bool => ! $o->is_available)) {
            if ($modifierIds !== []) {
                $issues[] = 'modifier_unavailable';
                $available = false;
            }
        }

        $unitPrice = (int) ($catalog->base_price ?? 0);
        $modifierTotal = (int) $options->sum('price_delta');

        if ($available && (int) $catalog->stock_qty < $quantity) {
            $issues[] = 'insufficient_stock';
            $available = false;
        }

        if ($catalog !== null && (int) $item['price_at_add'] !== $unitPrice + $modifierTotal) {
            $issues[] = 'price_changed';
        }

        $lineTotal = $available ? ($unitPrice + $modifierTotal) * $quantity : 0;

        return new CartLine(
            lineKey: (string) $item['line_key'],
            catalogId: (int) $item['catalog_id'],
            tenantId: (int) $item['tenant_id'],
            tenantName: $catalog?->tenant->display_name ?? (string) $item['tenant_name_at_add'],
            name: $catalog->name ?? (string) $item['name_at_add'],
            quantity: $quantity,
            prepMinutes: (int) ($catalog->prep_minutes ?? 0),
            unitPrice: $unitPrice,
            priceAtAdd: (int) $item['price_at_add'],
            modifiers: array_values($options->map(fn (ModifierOption $o): array => [
            'id' => $o->id,
            'group_id' => (int) $o->group_id,
            'group_name' => (string) ($o->group?->name ?? ''),
            'name' => (string) $o->name,
            'price_delta' => (int) $o->price_delta,
            ])->all()),
            modifierTotal: $modifierTotal,
            lineTotal: $lineTotal,
            available: $available,
            issues: $issues,
            note: isset($item['note']) && is_string($item['note']) ? $item['note'] : null,
        );
    }

    private function orderableCatalog(CustomerSession $session, int $catalogId): ?Catalog
    {
        return Catalog::query()
            ->withoutGlobalScope('tenant')
            ->with('tenant:id,display_name,status,event_id')
            ->where('id', $catalogId)
            ->where('is_available', true)
            ->where('stock_qty', '>', 0)
            ->where($this->catalogEventScope($session))
            ->whereHas('tenant', fn (Builder $q) => $this->tenantEventScope($q, $session))
            ->first();
    }

    private function catalogExistsInEvent(CustomerSession $session, int $catalogId): bool
    {
        return Catalog::query()
            ->withoutGlobalScope('tenant')
            ->where('id', $catalogId)
            ->where($this->catalogEventScope($session))
            ->whereHas('tenant', fn (Builder $q) => $this->tenantEventScope($q, $session))
            ->exists();
    }

    /**
     * Aturan yang sama dengan halaman publik (PublicCatalogQuery): EO aktif milik event ini,
     * baik lewat tenants.event_id maupun lewat events.tenant_id (event buatan EO).
     *
     * @param  Builder<\App\Models\Tenant>  $query
     */
    private function tenantEventScope(Builder $query, CustomerSession $session): void
    {
        $eventTenantId = Event::query()->whereKey($session->event_id)->value('tenant_id');

        $query->where('status', 'active')
            ->where(function (Builder $t) use ($session, $eventTenantId): void {
                $t->where('event_id', $session->event_id);
                if ($eventTenantId !== null) {
                    $t->orWhere('id', $eventTenantId);
                }
            });
    }

    /** Item yang sudah dipilihkan event hanya boleh dipesan di event itu; item lama (null) bebas. */
    private function catalogEventScope(CustomerSession $session): \Closure
    {
        return function (Builder $c) use ($session): void {
            $c->whereNull('event_id')->orWhere('event_id', $session->event_id);
        };
    }

    /** @param Collection<int, ModifierOption> $options */
    private function assertSelectionRules(Catalog $catalog, Collection $options): void
    {
        $groups = $catalog->modifierGroups()
            ->withoutGlobalScope('tenant')
            ->where('modifier_groups.tenant_id', $catalog->tenant_id)
            ->where('modifier_groups.is_active', true)
            ->get()
            ->keyBy('id');

        foreach ($options as $option) {
            if (! $groups->has($option->group_id)) {
                throw CartException::modifierNotOrderable();
            }
        }

        $counts = $options->countBy('group_id');
        foreach ($groups as $group) {
            $count = (int) $counts->get($group->id, 0);
            if ($count < $group->min_select) {
                throw CartException::modifierRequired($group->name, $group->min_select);
            }
            if ($count > $group->max_select) {
                throw CartException::modifierTooMany($group->name, $group->max_select);
            }
        }
    }

    private function sanitizeNote(?string $note): ?string
    {
        if ($note === null) {
            return null;
        }
        $clean = trim((string) preg_replace('/\s+/u', ' ', strip_tags($note)));
        if (mb_strlen($clean) > self::NOTE_MAX_LENGTH) {
            throw CartException::noteTooLong(self::NOTE_MAX_LENGTH);
        }

        return $clean === '' ? null : $clean;
    }

    /** @param list<int> $modifierIds @return Collection<int, ModifierOption> */
    private function validModifierOptions(Catalog $catalog, array $modifierIds): Collection
    {
        if ($modifierIds === []) {
            /** @var Collection<int, ModifierOption> $empty */
            $empty = ModifierOption::query()->whereRaw('1 = 0')->get();
            return $empty;
        }

        $options = ModifierOption::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $catalog->tenant_id)
            ->where('is_available', true)
            ->whereIn('id', $modifierIds)
            ->get();

        if (count($options) !== count($modifierIds)) {
            throw CartException::modifierNotOrderable();
        }

        return $options;
    }

    /** @param list<int> $modifierIds */
    private function lineKey(int $catalogId, array $modifierIds, ?string $note = null): string
    {
        return substr(hash('sha256', $catalogId.'|'.implode(',', $modifierIds).'|'.($note ?? '')), 0, 24);
    }

    /** @param array<int, mixed> $ids @return list<int> */
    private function normalizeModifierIds(array $ids): array
    {
        $normalized = array_values(array_unique(array_map('intval', $ids)));
        sort($normalized);

        return $normalized;
    }

    private function withLock(CustomerSession $session, callable $callback): void
    {
        Cache::store('redis')->lock('lock:'.$this->key($session), 5)->block(3, $callback);
    }

    /** @return array<string, array<string, mixed>> */
    private function load(CustomerSession $session): array
    {
        $raw = Redis::get($this->key($session));
        if (! is_string($raw) || $raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded) || ! isset($decoded['items']) || ! is_array($decoded['items'])) {
            return [];
        }

        $items = [];
        foreach ($decoded['items'] as $item) {
            if (is_array($item) && isset($item['line_key'])) {
                $items[(string) $item['line_key']] = $item;
            }
        }

        return $items;
    }

    /** @param array<string, array<string, mixed>> $items */
    private function persist(CustomerSession $session, array $items): void
    {
        if ($items === []) {
            Redis::del($this->key($session));
            return;
        }

        $payload = json_encode(['items' => array_values($items)], JSON_THROW_ON_ERROR);
        Redis::setex($this->key($session), $this->ttlSeconds($session), $payload);
    }

    private function ttlSeconds(CustomerSession $session): int
    {
        if ($session->expires_at !== null) {
            $remaining = now()->diffInSeconds($session->expires_at, false);
            if ($remaining > 0) {
                return (int) $remaining;
            }
        }

        return self::FALLBACK_TTL_SECONDS;
    }

    private function key(CustomerSession $session): string
    {
        return self::KEY_PREFIX.$session->getKey();
    }
}