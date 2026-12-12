<?php

namespace App\Models;

use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory;

    public const STATUSES = [
        'draft' => 'Draf',
        'published' => 'Terbit',
        'cancelled' => 'Dibatalkan',
        'active' => 'Aktif',
        'inactive' => 'Nonaktif',
    ];

    /**
     * Kategori event yang dipilih EO saat mendaftar (ditinjau & ditetapkan Admin).
     * Deskripsi ditampilkan di form pendaftaran Organizer sebagai penjelasan tiap pilihan.
     */
    public const CATEGORIES = [
        'musik' => [
            'label' => 'Musik',
            'description' => 'Konser, festival musik, showcase band/solois, DJ set.',
        ],
        'seni' => [
            'label' => 'Seni & Budaya',
            'description' => 'Pameran seni, teater, tari, pertunjukan budaya, bazar kreatif.',
        ],
        'film' => [
            'label' => 'Film',
            'description' => 'Pemutaran film, festival film, nonton bareng, diskusi sineas.',
        ],
        'lainnya' => [
            'label' => 'Lainnya',
            'description' => 'Jenis acara lain. Jelaskan rencanamu pada kolom keterangan.',
        ],
    ];

    public static function categoryLabel(?string $key): string
    {
        return $key !== null && isset(self::CATEGORIES[$key])
            ? self::CATEGORIES[$key]['label']
            : '—';
    }

    protected $fillable = [
        'tenant_id',
        'category',
        'code',
        'slug',
        'name',
        'venue',
        'city',
        'starts_at',
        'ends_at',
        'description',
        'poster_path',
        'tax_rate',
        'service_fee_rate',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'tax_rate' => 'decimal:4',
            'service_fee_rate' => 'decimal:4',
        ];
    }

    /** URL publik poster (null bila belum diunggah). Butuh `php artisan storage:link`. */
    public function posterUrl(): ?string
    {
        return $this->poster_path ? asset('storage/'.$this->poster_path) : null;
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return HasMany<Tenant, $this> */
    public function tenants(): HasMany
    {
        return $this->hasMany(Tenant::class);
    }

    /** @return HasMany<EventSeat, $this> */
    public function eventSeats(): HasMany
    {
        return $this->hasMany(EventSeat::class);
    }
}   