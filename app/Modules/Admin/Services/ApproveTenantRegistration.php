<?php

namespace App\Modules\Admin\Services;

use App\Models\CommissionScheme;
use App\Models\Event;
use App\Models\Tenant;
use App\Models\TenantBalance;
use App\Models\TenantBankAccount;
use App\Models\TenantRegistration;
use App\Models\User;
use App\Models\UserTenantRole;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Konfirmasi pendaftaran EO (Tenant) oleh Admin:
 * - Setujui: aktifkan Tenant dan hubungkan ke Event yang DITETAPKAN ADMIN. Pendaftaran `tenant_only`
 *   (alur baru) hanya membawa kategori; Admin memilih event yang sudah ada, atau (tanpa pilihan)
 *   sistem membuat event kosong berstatus `draft` yang tidak tampil di katalog sampai EO
 *   melengkapi detailnya dan menerbitkannya dari portal tenant. Pendaftaran lama
 *   (`new_event` / `existing_event`) tetap didukung.
 *   Selain itu dibentuk balance + komisi awal + role owner + rekening bank (jika ada).
 * - Email PIC wajib sudah terverifikasi sebelum pendaftaran boleh disetujui.
 * - Tolak: tandai pendaftaran sebagai `rejected` beserta alasan tanpa mempublikasikan ke katalog.
 */
final class ApproveTenantRegistration
{
    public function __construct(
        private AuditLogger $audit,
        private AssignTenantRole $roles,
    ) {}

    public function approve(TenantRegistration $registration, User $reviewer, float $commissionRate = 0.10, ?int $eventId = null): Tenant
    {
        return DB::transaction(function () use ($registration, $reviewer, $commissionRate, $eventId): Tenant {
            $locked = TenantRegistration::query()->lockForUpdate()->findOrFail($registration->id);

            if (! $locked->isPending()) {
                throw new DomainException('Pendaftaran EO ini sudah diproses sebelumnya.');
            }

            $pic = $locked->user_id ? User::query()->find($locked->user_id) : null;
            if (! $pic instanceof User || ! $pic->hasVerifiedEmail()) {
                throw new DomainException('Email penanggung jawab belum diverifikasi. Pendaftaran belum dapat disetujui.');
            }

            if ($eventId !== null) {
                // Alur baru: event ditetapkan Admin dari daftar event yang sudah ada.
                $event = Event::query()->findOrFail($eventId);
            } elseif ($locked->registration_type === 'new_event') {
                $event = $this->createEventFromRegistration($locked);
            } elseif ($locked->registration_type === 'existing_event') {
                $event = Event::query()->findOrFail((int) $locked->event_id);
                if (! in_array($event->status, ['active', 'published'], true)) {
                    $event->forceFill(['status' => 'published'])->save();
                }
            } else {
                // tenant_only tanpa pilihan Admin: siapkan event kosong (draft) untuk dilengkapi EO.
                $event = $this->createDraftEventFromRegistration($locked);
            }

            $code = $this->uniqueTenantCode($event->id, $locked->code);
            $slug = $this->uniqueTenantSlug($event->id, $locked->slug);

            $tenant = (new Tenant)->forceFill([
                'event_id' => $event->id,
                'code' => $code,
                'slug' => $slug,
                'display_name' => $locked->display_name,
                'status' => 'active',
            ]);
            $tenant->save();

            // Tandai event dengan tenant_id sebagai pemilik/penyelenggara agar tampil di katalog.
            if ($locked->registration_type === 'new_event' || $event->tenant_id === null) {
                $event->forceFill(['tenant_id' => $tenant->id])->save();
            }

            (new TenantBalance)->forceFill([
                'tenant_id' => $tenant->id,
                'available_amount' => 0,
                'held_amount' => 0,
            ])->save();

            $commission = (new CommissionScheme)->forceFill([
                'tenant_id' => $tenant->id,
                'commission_rate' => $commissionRate,
                'valid_from' => now(),
                'valid_to' => null,
            ]);
            $commission->save();

            $owner = $locked->user_id ? User::query()->find($locked->user_id) : null;
            if ($owner instanceof User) {
                $owner->forceFill([
                    'role' => $owner->isAdmin() ? $owner->role : 'tenant',
                    'status' => 'active',
                ])->save();

                $this->roles->assign($tenant, $owner, 'owner');
            }

            if (! empty($locked->account_number_cipher) && ! empty($locked->bank_code)) {
                $account = (new TenantBankAccount)->forceFill([
                    'tenant_id' => $tenant->id,
                    'verified_by' => $reviewer->id,
                    'bank_code' => $locked->bank_code,
                    'account_holder' => $locked->account_holder ?? $locked->pic_name,
                    'account_last4' => $locked->account_last4 ?? '0000',
                    'account_number_cipher' => $locked->account_number_cipher,
                    'status' => 'verified',
                    'is_primary' => true,
                ]);
                $account->save();
            }

            $locked->forceFill([
                'event_id' => $event->id,
                'tenant_id' => $tenant->id,
                'status' => 'approved',
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'rejection_reason' => null,
            ])->save();

            $this->markRegistrationNotificationsRead($locked->id);

            $this->audit->record(
                'tenant_registration',
                $locked->id,
                'approved',
                ['status' => 'pending'],
                ['status' => 'approved', 'tenant_id' => $tenant->id, 'event_id' => $event->id],
                $tenant->id,
                $event->id,
            );

            return $tenant;
        });
    }

    public function reject(TenantRegistration $registration, User $reviewer, ?string $reason = null): TenantRegistration
    {
        return DB::transaction(function () use ($registration, $reviewer, $reason): TenantRegistration {
            $locked = TenantRegistration::query()->lockForUpdate()->findOrFail($registration->id);

            if (! $locked->isPending()) {
                throw new DomainException('Pendaftaran EO ini sudah diproses sebelumnya.');
            }

            $locked->forceFill([
                'status' => 'rejected',
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'rejection_reason' => $reason ?: 'Pendaftaran ditolak oleh Admin.',
            ])->save();

            $this->markRegistrationNotificationsRead($locked->id);

            $this->audit->record(
                'tenant_registration',
                $locked->id,
                'rejected',
                ['status' => 'pending'],
                ['status' => 'rejected', 'reason' => $locked->rejection_reason],
                null,
                $locked->event_id,
            );

            return $locked;
        });
    }

    private function createEventFromRegistration(TenantRegistration $registration): Event
    {
        $name = $registration->event_name ?: $registration->display_name.' Event';
        $baseSlug = Str::slug($name) ?: 'event';
        $slug = $baseSlug;
        $i = 2;
        while (Event::query()->where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.$i++;
        }

        do {
            $code = 'EVT-'.strtoupper(Str::random(6));
        } while (Event::query()->where('code', $code)->exists());

        $event = (new Event)->forceFill([
            'code' => $code,
            'slug' => $slug,
            'name' => $name,
            'venue' => $registration->event_venue,
            'city' => $registration->event_city,
            'starts_at' => $registration->event_starts_at,
            'ends_at' => $registration->event_ends_at,
            'description' => $registration->event_description,
            'tax_rate' => 0.1000,
            'service_fee_rate' => 0.0200,
            'status' => 'published',
        ]);
        $event->save();

        return $event;
    }

    /**
     * Event kosong berstatus `draft` untuk pendaftaran tenant_only. Tidak tampil di katalog
     * (katalog hanya memuat `active`/`published`); EO mengisi venue, tanggal, dsb. lalu menerbitkannya.
     */
    private function createDraftEventFromRegistration(TenantRegistration $registration): Event
    {
        $name = Str::limit($registration->display_name.' — '.Event::categoryLabel($registration->event_category), 120, '');
        $baseSlug = Str::slug($name) ?: 'event';
        $slug = $baseSlug;
        $i = 2;
        while (Event::query()->where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.$i++;
        }

        do {
            $code = 'EVT-'.strtoupper(Str::random(6));
        } while (Event::query()->where('code', $code)->exists());

        $event = (new Event)->forceFill([
            'code' => $code,
            'slug' => $slug,
            'name' => $name,
            'category' => $registration->event_category,
            'description' => $registration->event_description,
            'tax_rate' => 0.1000,
            'service_fee_rate' => 0.0200,
            'status' => 'draft',
        ]);
        $event->save();

        return $event;
    }

    private function uniqueTenantCode(int $eventId, string $baseCode): string
    {
        $clean = strtoupper(Str::substr(preg_replace('/[^A-Za-z0-9_-]/', '', $baseCode) ?: 'EO', 0, 24));
        $code = $clean;
        $i = 2;
        while (Tenant::query()->where('event_id', $eventId)->where('code', $code)->exists()) {
            $code = Str::substr($clean, 0, 24).'-'.$i++;
        }

        return $code;
    }

    private function uniqueTenantSlug(int $eventId, string $baseSlug): string
    {
        $clean = Str::slug($baseSlug) ?: 'tenant';
        $slug = $clean;
        $i = 2;
        while (Tenant::query()->where('event_id', $eventId)->where('slug', $slug)->exists()) {
            $slug = $clean.'-'.$i++;
        }

        return $slug;
    }

    private function markRegistrationNotificationsRead(int $registrationId): void
    {
        DB::table('notifications')
            ->whereNull('read_at')
            ->where('data', 'like', '%"registration_id":'.$registrationId.'%')
            ->update(['read_at' => now()]);
    }
}

