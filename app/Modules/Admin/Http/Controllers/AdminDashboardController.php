<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Tenant;
use App\Models\TenantRegistration;
use Illuminate\Contracts\View\View;

final class AdminDashboardController extends Controller
{
    public function __invoke(): View
    {
        $pendingRegistrations = TenantRegistration::query()
            ->where('status', 'pending')
            ->with('event:id,name')
            ->latest('id')
            ->get();

        $tenants = Tenant::query()
            ->with([
                'event:id,name',
                'tenantRoles' => fn ($q) => $q->where('role', 'owner')->with('user:id,name,email'),
            ])
            ->latest('id')
            ->limit(10)
            ->get();

        $stats = [
            'pending_registrations' => $pendingRegistrations->count(),
            'active_tenants' => Tenant::query()->where('status', 'active')->count(),
            'active_events' => Event::query()->whereIn('status', ['active', 'published'])->count(),
        ];

        return view('admin.dashboard', compact('pendingRegistrations', 'tenants', 'stats'));
    }
}
