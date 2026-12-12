<?php

namespace App\Notifications;

use App\Models\Event;
use App\Models\TenantRegistration;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class EoRegistrationSubmitted extends Notification
{
    use Queueable;

    public function __construct(public readonly TenantRegistration $registration) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        $eventTitle = match ($this->registration->registration_type) {
            'new_event' => $this->registration->event_name ?? 'Event Baru',
            'existing_event' => $this->registration->event?->name ?? 'Event Terpilih',
            default => 'Kategori '.Event::categoryLabel($this->registration->event_category),
        };

        return [
            'registration_id' => $this->registration->id,
            'display_name' => $this->registration->display_name,
            'code' => $this->registration->code,
            'pic_name' => $this->registration->pic_name,
            'pic_email' => $this->registration->pic_email,
            'registration_type' => $this->registration->registration_type,
            'event_name' => $eventTitle,
            'message' => "Pendaftaran EO baru: {$this->registration->display_name} ({$eventTitle})",
            'url' => route('admin.registrations.index'),
        ];
    }
}

