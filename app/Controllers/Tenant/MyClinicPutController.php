<?php

namespace App\Controllers\Tenant;

use App\Dto\Request\Platform\TenantSettingsUpdateRequest;
use App\Services\Tenant\MyClinicUpdaterService;
use App\Validation\RequestValidator;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\RESTful\ResourceController;

final class MyClinicPutController extends ResourceController
{
    private MyClinicUpdaterService $myClinicUpdaterService;

    public function __construct()
    {
        $this->myClinicUpdaterService = new MyClinicUpdaterService();
    }

    public function do(): ResponseInterface
    {
        return $this->response->setJSON($this->myClinicUpdaterService->update($this->getRequest()));
    }

    private function getRequest(): TenantSettingsUpdateRequest
    {
        $parameters = TenantSettingsUpdateRequest::sanitize(
            TenantSettingsUpdateRequest::onlyOwnerFields($this->request->getJSON(true) ?? [])
        );

        RequestValidator::validate($parameters, TenantSettingsUpdateRequest::rules(), TenantSettingsUpdateRequest::messages());

        return TenantSettingsUpdateRequest::fromArray($parameters);
    }
}
