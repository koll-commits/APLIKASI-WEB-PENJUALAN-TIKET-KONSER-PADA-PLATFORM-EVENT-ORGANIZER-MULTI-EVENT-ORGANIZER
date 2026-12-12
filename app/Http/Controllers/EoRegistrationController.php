<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Tenant;
use App\Models\TenantRegistration;
use App\Models\User;
use App\Models\UserPlatformRole;
use App\Models\UserTenantRole;
use App\Notifications\EoRegistrationSubmitted;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Pendaftaran Organizer (EO / tenant). Pendaftar hanya mengisi data tenant + memilih KATEGORI event;
 * event yang sebenarnya ditetapkan Admin saat menyetujui (ApproveTenantRegistration), lalu EO
 * melengkapi detail event lewat portal tenant. Data tertahan di `tenant_registrations` (pending).
 */
class EoRegistrationController extends Controller
{
    public function create(): View
    {
        return view('eo.register', ['categories' => Event::CATEGORIES]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $isGuest = $user === null;

        $rules = [
            'display_name' => ['required', 'string', 'max:120'],
            'code' => ['nullable', 'alpha_dash', 'max:30'],
            'event_category' => ['required', Rule::in(array_keys(Event::CATEGORIES))],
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
            'display_name' => 'nama organisasi / EO',
            'code' => 'kode EO',
            'event_category' => 'kategori event',
            'event_description' => 'keterangan',
            'pic_name' => 'nama lengkap',
            'pic_email' => 'email',
            'password' => 'kata sandi',
            'account_number' => 'nomor rekening',
        ]);

        $registration = DB::transaction(function () use ($data, $user, $isGuest): TenantRegistration {
            if ($isGuest) {
                // Email belum terverifikasi: PIC wajib verifikasi lewat link yang dikirim (event Registered).
                $user = (new User)->forceFill([
                    'name' => $data['pic_name'],
                    'email' => $data['pic_email'],
                    'password' => Hash::make($data['password']),
                    'role' => 'tenant',
                    'status' => 'active',
                ]);
                $user->save();
            }

            $code = strtoupper($data['code'] ?? '') ?: $this->generateCode($data['display_name']);
            $slug = Str::slug($data['display_name']) ?: Str::slug($code);

            $accountNumber = $data['account_number'] ?? null;

            $registration = TenantRegistration::create([
                'user_id' => $user->id,
                'event_id' => null,
                'display_name' => $data['display_name'],
                'code' => $code,
                'slug' => $slug,
                'pic_name' => $isGuest ? $data['pic_name'] : $user->name,
                'pic_email' => $isGuest ? $data['pic_email'] : $user->email,
                'bank_code' => $data['bank_code'] ?? null,
                'account_holder' => $data['account_holder'] ?? null,
                'account_number_cipher' => $accountNumber,
                'account_last4' => $accountNumber ? Str::substr((string) $accountNumber, -4) : null,
                'registration_type' => 'tenant_only',
                'event_category' => $data['event_category'],
                'event_description' => $data['event_description'] ?? null,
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
            event(new Registered($registration->user)); // memicu email verifikasi (Mailtrap)
            Auth::login($registration->user);
            $request->session()->regenerate();
        }

        // Belum verifikasi email -> arahkan ke halaman verifikasi (route `verified` akan menahan eo.status).
        if ($registration->user && ! $registration->user->hasVerifiedEmail()) {
            return redirect()->route('verification.notice')->with('eo_submitted', true);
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

    /** Kode EO otomatis dari nama organisasi (alfanumerik, maks. 12 huruf kapital). */
    private function generateCode(string $name): string
    {
        $base = strtoupper(Str::substr((string) preg_replace('/[^A-Za-z0-9]/', '', $name), 0, 12));

        return $base !== '' ? $base : 'EO'.strtoupper(Str::random(4));
    }
}
