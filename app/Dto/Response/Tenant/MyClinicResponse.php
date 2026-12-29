<?php

namespace App\Dto\Response\Tenant;

/**
 * Perfil de la clínica tal como lo ve su admin (GET /my-clinic). No incluye lo que administra la
 * plataforma (URL del frontend, landing y hero).
 */
final readonly class MyClinicResponse
{
    public function __construct(
        public string $slug,
        public string $name,
        public ?string $replyToEmail,
        public ?string $receptionEmail,
        public bool $receptionEmailEnabled,
        public ?string $contactPhone,
        public ?string $contactWhatsapp,
        public ?string $contactEmail,
        public ?string $address,
        public ?string $openingHours,
        public ?string $updatedAt,
    ) {}
}
