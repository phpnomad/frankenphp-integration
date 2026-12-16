<?php

namespace Smoke;

use PHPNomad\Http\Interfaces\Request;
use PHPNomad\Http\Interfaces\Response;

class TenantController
{
    public function __construct(private Request $request, private Response $response, private TenantHolder $holder)
    {
    }

    public function handle(): Response
    {
        $previous = $this->holder->tenant ?? 'none';
        $this->holder->tenant = (string) $this->request->getParam('t');

        return $this->response->setBody('prev=' . $previous . ' now=' . $this->holder->tenant);
    }
}
