<?php

namespace App\Modules\Catalog\Services;

use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Memeriksa apakah EO/tenant sedang buka pada instan tertentu berdasarkan jam operasional
 * (tenant_operating_hours, zona waktu tampilan Asia/Jakarta).
 */
final class TenantOpeningHours
{
    public function isOpen(Tenant $tenant, ?CarbonInterface $at = null): bool
    {
        $tz = (string) config('app.display_timezone', 'Asia/Jakarta');
        $local = CarbonImmutable::instance($at ?? now())->setTimezone($tz);

        $hours = $tenant->relationLoaded('operatingHours')
            ? $tenant->operatingHours
            : $tenant->operatingHours()->withoutGlobalScope('tenant')->get();

        if ($hours->isEmpty()) {
            return true;
        }

        $today = $hours->firstWhere('day_of_week', $local->dayOfWeek);
        if ($today === null) {
            return false;
        }

        $time = $local->format('H:i:s');
        $opens = substr((string) $today->opens_at, 0, 8);
        $closes = substr((string) $today->closes_at, 0, 8);

        return $time >= $opens && $time < $closes;
    }
}
