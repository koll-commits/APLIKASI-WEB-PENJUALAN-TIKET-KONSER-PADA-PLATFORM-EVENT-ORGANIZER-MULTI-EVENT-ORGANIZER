<x-layouts.tenant title="Kelola Modifier — {{ $tenant->display_name }}">
    <div class="mb-4 flex items-baseline justify-between">
        <h1 class="text-xl font-semibold">Kelola Modifier</h1>
        <a href="{{ route('tenant.catalog-manager', $tenant) }}" class="text-sm underline" wire:navigate>← Kelola Katalog</a>
    </div>
    <livewire:catalog::modifier-manager :tenant-id="$tenant->id" />
</x-layouts.tenant>