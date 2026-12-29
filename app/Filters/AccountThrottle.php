<?php

namespace App\Filters;

use App\Tenancy\TenantContext;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use InvalidArgumentException;

/**
 * Limita los intentos sobre una misma cuenta (Tenant + email del body) desde una IP:
 * `throttleAccount:{capacidad},{segundos}`. Complementa a `throttle`, que cuenta solo por IP:
 * como el bucket es por email, los errores de una persona no frenan a las demás aunque todas
 * lleguen con la misma IP (proxy sin `app.trustedProxies`). Sin email en el body no limita.
 */
final class AccountThrottle implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $capacity = (int) ($arguments[0] ?? 0);
        $seconds  = (int) ($arguments[1] ?? 0);

        if ($capacity < 1 || $seconds < 1) {
            throw new InvalidArgumentException(
                "El filtro 'throttleAccount' requiere dos enteros positivos: throttleAccount:{capacidad},{segundos}."
            );
        }

        // json_decode y no getJSON(): un body mal formado tiene que llegar al controller, no explotar acá.
        $body  = json_decode((string) $request->getBody(), true);
        $email = is_array($body) && is_string($body['email'] ?? null) ? mb_strtolower(trim($body['email'])) : '';

        if ($email === '') {
            return null;
        }

        $throttler = service('throttler');
        $key = 'account_throttle_' . sha1(implode('|', [
            $request->getIPAddress(),
            TenantContext::id(),
            $email,
            $capacity,
            $seconds,
        ]));

        if ($throttler->check($key, $capacity, $seconds)) {
            return null;
        }

        return service('response')
            ->setStatusCode(429)
            ->setHeader('Retry-After', (string) $throttler->getTokenTime())
            ->setJSON(['error' => 'Demasiados intentos. Esperá un momento e intentá nuevamente.']);
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
