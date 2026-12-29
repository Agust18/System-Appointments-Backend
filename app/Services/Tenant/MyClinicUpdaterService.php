<?php

namespace App\Services\Tenant;

use App\Converter\Tenant\TenantSettingsToMyClinicResponseConverter;
use App\Dto\Request\Platform\TenantSettingsUpdateRequest;
use App\Dto\Response\Tenant\MyClinicResponse;
use App\Exception\Tenant\TenantSettingsNotFoundException;
use App\Models\Tenant\TenantSettingsModel;
use App\Services\Platform\Tenant\Validations\TenantSettingsUpdateValidatorService;
use App\Tenancy\TenantContext;

/**
 * El admin edita el perfil de su propia clínica. La fila sale del Tenant del contexto y las
 * validaciones son las mismas que usa el panel de plataforma.
 */
final class MyClinicUpdaterService
{
    private TenantSettingsModel $tenantSettingsModel;
    private MyClinicFinderService $finderService;
    private TenantSettingsUpdateValidatorService $validator;
    private TenantSettingsToMyClinicResponseConverter $converter;

    public function __construct()
    {
        $this->tenantSettingsModel = new TenantSettingsModel();
        $this->finderService = new MyClinicFinderService();
        $this->validator = new TenantSettingsUpdateValidatorService();
        $this->converter = new TenantSettingsToMyClinicResponseConverter();
    }

    public function update(TenantSettingsUpdateRequest $request): MyClinicResponse
    {
        $settings = $this->finderService->find();

        $this->validator->validate($request);

        $settings->modify($request);

        $updated = $this->tenantSettingsModel->update($settings) ?? throw new TenantSettingsNotFoundException();

        return $this->converter->convert(TenantContext::tenant(), $updated);
    }
}
