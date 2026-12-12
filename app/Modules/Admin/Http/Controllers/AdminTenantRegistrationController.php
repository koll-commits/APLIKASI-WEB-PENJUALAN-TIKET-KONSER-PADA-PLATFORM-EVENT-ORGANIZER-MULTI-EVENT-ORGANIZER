<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\TenantRegistration;
use App\Models\UserPlatformRole;
use App\Modules\Admin\Services\ApproveTenantRegistration;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class AdminTenantRegistrationController extends Controller
{
    public function __construct(private ApproveTenantRegistration $service) {}

    private function ensureAdminAccess(Request $request): void
    {
        $user = $request->user();
        $hasPlatformRole = $user !== null && UserPlatformRole::query()
            ->where('user_id', $user->id)
            ->whereIn('role', ['owner', 'manager', 'admin'])
            ->exists();

        abort_unless($user !== null && ($user->isAdmin() || $hasPlatformRole), 403);
    }

    public function index(Request $request): View
    {
        $this->ensureAdminAccess($request);

        $pending = TenantRegistration::query()
            ->where('status', 'pending')
            ->with(['event', 'user'])
            ->latest('id')
            ->get();

        $history = TenantRegistration::query()
            ->whereIn('status', ['approved', 'rejected'])
            ->with(['event', 'tenant', 'reviewer'])
            ->latest('reviewed_at')
            ->limit(25)
            ->get();

        $unreadNotifications = $request->user()?->unreadNotifications()->latest()->limit(10)->get() ?? collect();

        // Daftar event untuk dropdown "Event untuk tenant ini" saat Admin menyetujui.
        $events = Event::query()
            ->orderBy('name')
            ->get(['id', 'name', 'city', 'category', 'status', 'tenant_id']);

        return view('admin::registrations.index', compact('pending', 'history', 'unreadNotifications', 'events'));
    }

    public function approve(Request $request, TenantRegistration $registration): RedirectResponse
    {
        $this->ensureAdminAccess($request);

        $data = $request->validate([
            'commission_rate' => ['nullable', 'numeric', 'between:0,100'],
            'event_id' => ['nullable', 'integer', 'exists:events,id'],
        ]);

        $rate = isset($data['commission_rate']) ? ((float) $data['commission_rate'] / 100) : 0.10;

        try {
            $tenant = $this->service->approve(
                $registration,
                $request->user(),
                $rate,
                isset($data['event_id']) ? (int) $data['event_id'] : null,
            );
        } catch (DomainException $e) {
            return back()->withErrors(['registration' => $e->getMessage()]);
        }

        return redirect()
            ->route('admin.registrations.index')
            ->with('status', "Pendaftaran EO \"{$tenant->display_name}\" disetujui! Tenant kini aktif. Event yang berstatus Draf baru tampil di katalog setelah EO melengkapi dan menerbitkannya.");
    }

    public function reject(Request $request, TenantRegistration $registration): RedirectResponse
    {
        $this->ensureAdminAccess($request);

        $data = $request->validate([
            'rejection_reason' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $rejected = $this->service->reject($registration, $request->user(), $data['rejection_reason'] ?? null);
        } catch (DomainException $e) {
            return back()->withErrors(['registration' => $e->getMessage()]);
        }

        return redirect()
            ->route('admin.registrations.index')
            ->with('status', "Pendaftaran EO \"{$rejected->display_name}\" ditolak.");
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        $this->ensureAdminAccess($request);
        $request->user()?->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('status', 'Semua notifikasi ditandai sudah dibaca.');
    }
}

