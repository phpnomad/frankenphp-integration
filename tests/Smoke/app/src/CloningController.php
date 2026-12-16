<?php

namespace Smoke;

use PHPNomad\Http\Interfaces\Response;

/** Clones its injected Response before writing, like GetByIdController. */
class CloningController
{
    public function __construct(private Response $response)
    {
    }

    public function handle(string $id): Response
    {
        $response = clone $this->response;

        return $response->setStatus(201)->setHeader('X-Id', $id)->setBody('item ' . $id);
    }
}
