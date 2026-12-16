<?php

namespace App\Modules\Admin\Http\Requests\API;

use App\Models\Tenant;
use App\Modules\Admin\Services\ChangeTenantStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTenantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var Tenant $tenant */
        $tenant = $this->route('tenant');

        return [
            'display_name' => ['sometimes', 'required', 'string', 'max:120'],
            'code' => [
                'sometimes',
                'required',
                'alpha_dash',
                'max:30',
                Rule::unique('tenants', 'code')
                    ->where(fn ($q) => $q->where('event_id', $tenant->event_id))
                    ->ignore($tenant->id),
            ],
            'slug' => [
                'sometimes',
                'required',
                'alpha_dash',
                'max:100',
                Rule::unique('tenants', 'slug')
                    ->where(fn ($q) => $q->where('event_id', $tenant->event_id))
                    ->ignore($tenant->id),
            ],
            'status' => ['sometimes', 'required', Rule::in(ChangeTenantStatus::ALLOWED)],
        ];
    }
}
