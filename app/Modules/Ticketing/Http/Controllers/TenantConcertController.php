<?php

namespace App\Modules\Ticketing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Catalog;
use App\Models\Event;
use App\Models\Tenant;
use App\Modules\Ticketing\Http\Requests\ConcertRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class TenantConcertController extends Controller
{
    use AuthorizesRequests;

    public function index(Tenant $tenant): View
    {
        $this->authorize('viewAny', Event::class);
        $concerts = Event::query()->where('tenant_id', $tenant->id)->orderByDesc('starts_at')->get();

        return view('ticketing::concerts.index', compact('tenant', 'concerts'));
    }

    public function create(Tenant $tenant): View
    {
        $this->authorize('create', Event::class);

        return view('ticketing::concerts.create', compact('tenant'));
    }

    public function store(ConcertRequest $request, Tenant $tenant): RedirectResponse
    {
        $this->authorize('create', Event::class);

        $data = $request->safe()->except(['poster', 'remove_poster']);
        $data['tenant_id'] = $tenant->id;
        $data['code'] = strtoupper(Str::random(8));
        $data['slug'] = $this->uniqueSlug($request->validated('name'));

        if ($request->file('poster') instanceof UploadedFile) {
            $data['poster_path'] = $request->file('poster')->store('posters', 'public');
        }

        $concert = Event::create($data);

        return redirect()->route('tenant.concerts.index', ['tenant' => $tenant->slug])
            ->with('status', "Event {$concert->name} dibuat.");
    }

    public function edit(Tenant $tenant, Event $concert): View
    {
        $this->authorize('update', $concert);

        return view('ticketing::concerts.edit', compact('tenant', 'concert'));
    }

    public function update(ConcertRequest $request, Tenant $tenant, Event $concert): RedirectResponse
    {
        $this->authorize('update', $concert);

        $data = $request->safe()->except(['poster', 'remove_poster']);

        if ($request->file('poster') instanceof UploadedFile) {
            $this->deletePoster($concert);
            $data['poster_path'] = $request->file('poster')->store('posters', 'public');
        } elseif ($request->boolean('remove_poster')) {
            $this->deletePoster($concert);
            $data['poster_path'] = null;
        }

        $concert->update($data);

        return redirect()->route('tenant.concerts.index', ['tenant' => $tenant->slug])
            ->with('status', "Event {$concert->name} diperbarui.");
    }

    public function destroy(Tenant $tenant, Event $concert): RedirectResponse
    {
        $this->authorize('delete', $concert);

        // Event yang sudah terbit/dibatalkan tidak dihapus agar riwayat tetap utuh.
        if ($concert->status !== 'draft') {
            return back()->withErrors(['concert' => 'Hanya event berstatus Draf yang bisa dihapus. Ubah status menjadi Dibatalkan bila perlu.']);
        }

        if (Catalog::query()->where('event_id', $concert->id)->exists()) {
            return back()->withErrors(['concert' => 'Event ini masih punya tiket/item katalog. Hapus atau pindahkan item tersebut terlebih dahulu.']);
        }

        $this->deletePoster($concert);
        $concert->delete();

        return redirect()->route('tenant.concerts.index', ['tenant' => $tenant->slug])
            ->with('status', 'Event dihapus.');
    }

    private function deletePoster(Event $event): void
    {
        if ($event->poster_path) {
            Storage::disk('public')->delete($event->poster_path);
        }
    }

    /** Slug unik per EO (scope tenant aktif), mis. "rock-fest", "rock-fest-2". */
    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'event';
        $slug = $base;
        $i = 2;
        while (Event::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}