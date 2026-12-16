<?php

namespace Smoke;

use PHPNomad\Di\Interfaces\InstanceProvider;
use PHPNomad\Http\Interfaces\Request;
use PHPNomad\Http\Interfaces\Response;
use RuntimeException;

/** Stands in for a REST strategy: picks a cached controller by path. */
class Router
{
    public function __construct(private InstanceProvider $container)
    {
    }

    public function dispatch(Request $request, Response $response): Response
    {
        $path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

        if ($path === '/boom') {
            $response->setHeader('X-Half', 'written');
            throw new RuntimeException('smoke boom');
        }

        if (preg_match('#^/items/(\d+)$#', $path, $m)) {
            return $this->container->get(CloningController::class)->handle($m[1]);
        }

        if ($path === '/tenant') {
            return $this->container->get(TenantController::class)->handle();
        }

        return $this->container->get(EchoController::class)->handle();
    }
}
