<?php

namespace App\Modules\Admin\Http\Controllers\API\V1;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Tenant;
use App\Modules\Admin\Http\Requests\API\StoreTenantRequest;
use App\Modules\Admin\Http\Requests\API\UpdateTenantRequest;
use App\Modules\Admin\Http\Resources\TenantResource;
use App\Modules\Admin\Services\AuditLogger;
use App\Modules\Admin\Services\ChangeTenantStatus;
use App\Modules\Admin\Services\CreateTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class TenantController extends Controller
{
    public function __construct(
        private CreateTenant $createTenant,
        private ChangeTenantStatus $changeTenantStatus,
        private AuditLogger $audit,
    ) {}

    private function defaultEvent(): Event
    {
        $event = Event::query()->first();
        abort_if($event === null, 404, 'Belum ada Event yang terdaftar.');

        return $event;
    }

    public function index(): AnonymousResourceCollection
    {
        $tenants = Tenant::query()
            ->with('concerts:id,tenant_id,name,slug,status')
            ->orderBy('display_name')
            ->get();

        return TenantResource::collection($tenants);
    }

    public function store(StoreTenantRequest $request): JsonResponse
    {
        $event = $this->defaultEvent();
        $data = $request->validated();

        $tenant = $this->createTenant->handle($event, [
            'code' => $data['code'],
            'slug' => $data['slug'],
            'display_name' => $data['display_name'],
            'commission_rate' => (float) $data['commission_rate'] / 100,
            'pic_name' => $data['pic_name'],
            'pic_email' => $data['pic_email'],
            'bank_code' => $data['bank_code'],
            'account_holder' => $data['account_holder'],
            'account_number' => $data['account_number'],
        ]);

        return (new TenantResource($tenant->load('concerts:id,tenant_id,name,slug,status')))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Tenant $tenant): TenantResource
    {
        return new TenantResource($tenant->load('concerts:id,tenant_id,name,slug,status'));
    }

    public function update(UpdateTenantRequest $request, Tenant $tenant): TenantResource
    {
        $data = $request->validated();

        DB::transaction(function () use ($tenant, $data): void {
            $attributes = collect($data)->only(['display_name', 'code', 'slug'])->all();

            if ($attributes !== []) {
                $before = $tenant->only(array_keys($attributes));
                $tenant->fill($attributes)->save();

                $this->audit->record(
                    'tenant',
                    $tenant->id,
                    'updated',
                    $before,
                    $tenant->only(array_keys($attributes)),
                    $tenant->id,
                    $tenant->event_id,
                );
            }

            if (isset($data['status'])) {
                $this->changeTenantStatus->handle($tenant, $data['status']);
            }
        });

        return new TenantResource($tenant->fresh('concerts:id,tenant_id,name,slug,status'));
    }

    public function destroy(Tenant $tenant): JsonResponse
    {
        $tenant->delete();

        return response()->json([
            'message' => 'Tenant berhasil dihapus.',
        ]);
    }
}
