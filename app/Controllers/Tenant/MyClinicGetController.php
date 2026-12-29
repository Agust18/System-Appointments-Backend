<?php

namespace App\Controllers\Tenant;

use App\Services\Tenant\MyClinicFinderService;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\RESTful\ResourceController;

final class MyClinicGetController extends ResourceController
{
    private MyClinicFinderService $myClinicFinderService;

    public function __construct()
    {
        $this->myClinicFinderService = new MyClinicFinderService();
    }

    public function find(): ResponseInterface
    {
        return $this->response->setJSON($this->myClinicFinderService->findResponse());
    }
}
