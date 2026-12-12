<?php

namespace App\Modules\Catalog\Services;

use App\Models\Catalog;
use App\Models\CatalogCategory;
use App\Models\Event;
use App\Models\Tenant;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;

final class PublicCatalogQuery
{
    /** @param  Builder<Tenant>  $query */
    private function applyEventTenantScope(Builder $query, Event $event): void
    {
        $query->where('status', 'active')
            ->where(function (Builder $t) use ($event): void {
                $t->where('event_id', $event->id);
                if ($event->tenant_id !== null) {
                    $t->orWhere('id', $event->tenant_id);
                }
            });
    }

    /**
     * Item yang sudah dipilihkan event hanya tampil di event itu; item lama (event_id null)
     * tetap mengikuti aturan tenant seperti sebelumnya.
     */
    private function catalogEventScope(Event $event): \Closure
    {
        return function (Builder $c) use ($event): void {
            $c->whereNull('event_id')->orWhere('event_id', $event->id);
        };
    }

    /** @return Collection<int, Catalog> */
    public function forEvent(Event $event): Collection
    {
        return Catalog::query()
            ->withoutGlobalScope('tenant')
            ->where('is_available', true)
            ->where($this->catalogEventScope($event))
            ->whereHas('tenant', fn (Builder $q) => $this->applyEventTenantScope($q, $event))
            ->orderBy('name')
            ->get();
    }

    /** @return LengthAwarePaginator<int, Catalog> */
    public function browse(Event $event, string $search = '', ?int $tenantId = null): LengthAwarePaginator
    {
        return Catalog::query()
            ->withoutGlobalScope('tenant')
            ->sellable()
            ->where($this->catalogEventScope($event))
            ->whereHas('tenant', fn (Builder $q) => $this->applyEventTenantScope($q, $event))
            ->when($tenantId !== null, fn (Builder $q) => $q->where('tenant_id', $tenantId))
            ->when($search !== '', fn (Builder $q) => $q->where('name', 'like', '%'.$search.'%'))
            ->with(['tenant:id,display_name', 'category:id,name'])
            ->orderBy('name')
            ->paginate(16)
            ->withQueryString();
    }

    /** @return Collection<int, Catalog> */
    public function browseAll(Event $event, string $search = '', ?int $tenantId = null, ?string $category = null): Collection
    {
        return Catalog::query()
            ->withoutGlobalScope('tenant')
            ->where($this->catalogEventScope($event))
            ->whereHas('tenant', fn (Builder $q) => $this->applyEventTenantScope($q, $event))
            ->when($tenantId !== null, fn (Builder $q) => $q->where('tenant_id', $tenantId))
            ->when($category !== null && $category !== '', fn (Builder $q) => $q->whereHas('category',
                fn (Builder $c) => $c->withoutGlobalScope('tenant')->where('name', $category)))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.$search.'%';
                $query->where(function (Builder $q) use ($like): void {
                    $q->where('name', 'like', $like)
                        ->orWhereHas('tenant', fn (Builder $t) => $t->where('display_name', 'like', $like))
                        ->orWhereHas('category', fn (Builder $c) => $c->withoutGlobalScope('tenant')->where('name', $like));
                });
            })
            ->with(['tenant:id,display_name,slug', 'category' => fn ($q) => $q->withoutGlobalScope('tenant')->select('id', 'name')])
            ->orderBy('tenant_id')->orderBy('name')
            ->get();
    }

    /** @return SupportCollection<int, string> */
    public function categoryNames(Event $event): SupportCollection
    {
        return CatalogCategory::query()->withoutGlobalScope('tenant')
            ->whereHas('tenant', fn (Builder $q) => $this->applyEventTenantScope($q, $event))
            ->orderBy('name')->distinct()->pluck('name');
    }

    /** @return SupportCollection<int, Tenant> */
    public function activeTenants(Event $event): SupportCollection
    {
        return Tenant::query()
            ->where('status', 'active')
            ->where(function (Builder $t) use ($event): void {
                $t->where('event_id', $event->id);
                if ($event->tenant_id !== null) {
                    $t->orWhere('id', $event->tenant_id);
                }
            })
            ->orderBy('display_name')
            ->get(['id', 'display_name']);
    }
}
