<?php

namespace App\Services\Tenant;

use App\Converter\Tenant\TenantSettingsToMyClinicResponseConverter;
use App\Dto\Response\Tenant\MyClinicResponse;
use App\Entity\Tenant\TenantSettings;
use App\Exception\Tenant\TenantSettingsNotFoundException;
use App\Models\Tenant\TenantSettingsModel;
use App\Tenancy\TenantContext;

/**
 * La clínica sale siempre del contexto del request, nunca de un parámetro: el filtro `auth` ya
 * verificó que el token pertenece a ese Tenant.
 */
final class MyClinicFinderService
{
    private TenantSettingsModel $tenantSettingsModel;
    private TenantSettingsToMyClinicResponseConverter $converter;

    public function __construct()
    {
        $this->tenantSettingsModel = new TenantSettingsModel();
        $this->converter = new TenantSettingsToMyClinicResponseConverter();
    }

    public function find(): TenantSettings
    {
        $settings = $this->tenantSettingsModel->find();

        if (!$settings) {
            throw new TenantSettingsNotFoundException();
        }

        return $settings;
    }

    public function findResponse(): MyClinicResponse
    {
        return $this->converter->convert(TenantContext::tenant(), $this->find());
    }
}
