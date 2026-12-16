<?php

namespace App\Modules\Admin\Http\Requests\API;

use App\Models\Event;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTenantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function eventId(): ?int
    {
        $id = Event::query()->value('id');

        return $id !== null ? (int) $id : null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $eventId = $this->eventId();

        return [
            'code' => [
                'required',
                'alpha_dash',
                'max:30',
                Rule::unique('tenants', 'code')->where(fn ($q) => $q->where('event_id', $eventId)),
            ],
            'slug' => [
                'required',
                'alpha_dash',
                'max:100',
                Rule::unique('tenants', 'slug')->where(fn ($q) => $q->where('event_id', $eventId)),
            ],
            'display_name' => ['required', 'string', 'max:120'],
            'commission_rate' => ['required', 'numeric', 'between:0,100'],
            'pic_name' => ['required', 'string', 'max:120'],
            'pic_email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'bank_code' => ['required', 'string', 'max:20'],
            'account_holder' => ['required', 'string', 'max:120'],
            'account_number' => ['required', 'digits_between:6,20'],
        ];
    }
}
