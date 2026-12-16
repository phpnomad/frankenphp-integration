<?php

namespace Smoke;

use PHPNomad\Http\Interfaces\Request;
use PHPNomad\Http\Interfaces\Response;

/** Built once by the container and kept for the worker's life. */
class EchoController
{
    public function __construct(private Request $request, private Response $response)
    {
    }

    public function handle(): Response
    {
        $name = (string) $this->request->getParam('name');
        $this->response->setHeader('X-Request-Name', $name);

        $origin = $this->request->getHeader('origin');
        if ($origin !== null) {
            $this->response->setHeader('X-Echo-Origin', (string) $origin);
        }

        if ($name === 'missing') {
            return $this->response->setError('Not found.', 404);
        }

        // No setStatus() here on purpose: a leaked status would show.
        return $this->response->setBody('hello ' . $name);
    }
}
