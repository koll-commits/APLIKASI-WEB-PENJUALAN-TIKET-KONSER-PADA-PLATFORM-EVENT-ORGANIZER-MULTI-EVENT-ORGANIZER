<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Tenant;
use App\Models\TenantRegistration;
use App\Models\User;
use App\Models\UserPlatformRole;
use App\Models\UserTenantRole;
use App\Notifications\EoRegistrationSubmitted;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class EoRegistrationController extends Controller
{
    public function create(): View
    {
        $events = Event::query()
            ->whereIn('status', ['active', 'published'])
            ->orderBy('name')
            ->get(['id', 'name', 'venue', 'city', 'starts_at']);

        return view('eo.register', compact('events'));
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $isGuest = $user === null;

        $rules = [
            'display_name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'alpha_dash', 'max:30'],
            'registration_type' => ['required', Rule::in(['new_event', 'existing_event'])],
            'event_id' => ['required_if:registration_type,existing_event', 'nullable', 'integer', 'exists:events,id'],
            'event_name' => ['required_if:registration_type,new_event', 'nullable', 'string', 'max:150'],
            'event_venue' => ['required_if:registration_type,new_event', 'nullable', 'string', 'max:150'],
            'event_city' => ['required_if:registration_type,new_event', 'nullable', 'string', 'max:80'],
            'event_starts_at' => ['required_if:registration_type,new_event', 'nullable', 'date'],
            'event_ends_at' => ['nullable', 'date', 'after_or_equal:event_starts_at'],
            'event_description' => ['nullable', 'string', 'max:2000'],
            'bank_code' => ['nullable', 'string', 'max:20'],
            'account_holder' => ['nullable', 'string', 'max:120'],
            'account_number' => ['nullable', 'digits_between:6,20'],
        ];

        if ($isGuest) {
            $rules['pic_name'] = ['required', 'string', 'max:120'];
            $rules['pic_email'] = ['required', 'email', 'max:255', Rule::unique('users', 'email')];
            $rules['password'] = ['required', 'string', 'min:8', 'confirmed'];
        }

        $data = $request->validate($rules, [], [
            'display_name' => 'nama EO / tenant',
            'code' => 'kode EO',
            'event_id' => 'event pilihan',
            'event_name' => 'nama event',
            'event_venue' => 'lokasi / venue event',
            'event_city' => 'kota event',
            'event_starts_at' => 'waktu mulai event',
            'event_ends_at' => 'waktu selesai event',
            'pic_name' => 'nama penanggung jawab',
            'pic_email' => 'email penanggung jawab',
            'password' => 'kata sandi',
            'account_number' => 'nomor rekening',
        ]);

        $registration = DB::transaction(function () use ($data, $user, $isGuest): TenantRegistration {
            if ($isGuest) {
                $user = (new User)->forceFill([
                    'name' => $data['pic_name'],
                    'email' => $data['pic_email'],
                    'password' => Hash::make($data['password']),
                    'role' => 'tenant',
                    'status' => 'active',
                    'email_verified_at' => now(),
                ]);
                $user->save();
            }

            $slug = Str::slug($data['display_name']) ?: Str::slug($data['code']);
            $accountNumber = $data['account_number'] ?? null;

            $registration = TenantRegistration::create([
                'user_id' => $user->id,
                'event_id' => $data['registration_type'] === 'existing_event' ? (int) $data['event_id'] : null,
                'display_name' => $data['display_name'],
                'code' => strtoupper($data['code']),
                'slug' => $slug,
                'pic_name' => $isGuest ? $data['pic_name'] : $user->name,
                'pic_email' => $isGuest ? $data['pic_email'] : $user->email,
                'bank_code' => $data['bank_code'] ?? null,
                'account_holder' => $data['account_holder'] ?? null,
                'account_number_cipher' => $accountNumber,
                'account_last4' => $accountNumber ? Str::substr((string) $accountNumber, -4) : null,
                'registration_type' => $data['registration_type'],
                'event_name' => $data['registration_type'] === 'new_event' ? $data['event_name'] : null,
                'event_venue' => $data['registration_type'] === 'new_event' ? $data['event_venue'] : null,
                'event_city' => $data['registration_type'] === 'new_event' ? $data['event_city'] : null,
                'event_starts_at' => $data['registration_type'] === 'new_event' ? $data['event_starts_at'] : null,
                'event_ends_at' => $data['registration_type'] === 'new_event' ? ($data['event_ends_at'] ?? null) : null,
                'event_description' => $data['registration_type'] === 'new_event' ? ($data['event_description'] ?? null) : null,
                'status' => 'pending',
            ]);

            $registration->load('event');

            $adminIds = UserPlatformRole::query()
                ->whereIn('role', ['owner', 'manager', 'admin'])
                ->pluck('user_id');

            $admins = User::query()
                ->where('status', 'active')
                ->where(function ($q) use ($adminIds): void {
                    $q->where('role', 'admin')->orWhereIn('id', $adminIds);
                })
                ->get();

            if ($admins->isNotEmpty()) {
                Notification::send($admins, new EoRegistrationSubmitted($registration));
            }

            return $registration;
        });

        if ($isGuest && $registration->user) {
            Auth::login($registration->user);
            $request->session()->regenerate();
        }

        return redirect()->route('eo.status')
            ->with('status', 'Pendaftaran EO berhasil dikirim! Menunggu konfirmasi dari Admin.');
    }

    public function status(Request $request): View
    {
        $user = $request->user();

        $registrations = TenantRegistration::query()
            ->where('user_id', $user->id)
            ->with(['event', 'tenant'])
            ->latest('id')
            ->get();

        $activeTenant = Tenant::query()
            ->whereIn('id', UserTenantRole::query()->where('user_id', $user->id)->select('tenant_id'))
            ->where('status', 'active')
            ->first();

        return view('eo.status', compact('registrations', 'activeTenant'));
    }
}

