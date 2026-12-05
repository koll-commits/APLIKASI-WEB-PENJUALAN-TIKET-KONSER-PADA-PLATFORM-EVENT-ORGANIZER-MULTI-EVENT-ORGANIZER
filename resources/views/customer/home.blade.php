<x-layouts.customer :title="'Katalog Event'">
    <div class="space-y-6">
        <livewire:catalog::catalog-browser :event-slug="$event" />
        <div id="keranjang">
            <livewire:ordering::cart :event-slug="$event" />
        </div>
    </div>
    <livewire:ordering::item-customizer />
</x-layouts.customer>