<x-layouts.tenant title="Kelola Katalog — {{ $tenant->display_name }}">
    <div class="mb-4 flex items-baseline justify-between">
        <h1 class="text-xl font-semibold">Kelola Katalog & Stok</h1>
        <a href="{{ route('tenant.pre-order-settings', $tenant) }}" class="text-sm underline" wire:navigate>Pre-Order →</a>
    </div>
    <livewire:catalog::catalog-manager :tenant-id="$tenant->id" />
</x-layouts.tenant>
