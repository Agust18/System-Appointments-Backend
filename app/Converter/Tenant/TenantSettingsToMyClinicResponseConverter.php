<?php

namespace App\Converter\Tenant;

use App\Dto\Response\Tenant\MyClinicResponse;
use App\Entity\Tenant\Tenant;
use App\Entity\Tenant\TenantSettings;

final class TenantSettingsToMyClinicResponseConverter
{
    public function convert(Tenant $tenant, TenantSettings $settings): MyClinicResponse
    {
        return new MyClinicResponse(
            $tenant->getSlug(),
            $settings->getName(),
            $settings->getReplyToEmail(),
            $settings->getReceptionEmail(),
            $settings->isReceptionEmailEnabled(),
            $settings->getContactPhone(),
            $settings->getContactWhatsapp(),
            $settings->getContactEmail(),
            $settings->getAddress(),
            $settings->getOpeningHours(),
            $settings->getUpdatedAt()?->format('Y-m-d H:i:s')
        );
    }
}
