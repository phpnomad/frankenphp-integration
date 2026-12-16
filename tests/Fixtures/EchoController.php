<?php

namespace PHPNomad\FrankenPhp\Integration\Tests\Fixtures;

use PHPNomad\Http\Interfaces\Request;
use PHPNomad\Http\Interfaces\Response;

/**
 * A controller the container builds once, like any PHPNomad controller. It
 * keeps the injected Request and Response in properties for its whole life.
 */
class EchoController
{
    public function __construct(protected Request $request, protected Response $response)
    {
    }

    public function handle(): Response
    {
        $name = (string) $this->request->getParam('name');

        // Only some requests set this header. A leak would show it on others.
        if ($this->request->getHeader('origin') !== null) {
            $this->response->setHeader('X-Echo-Origin', (string) $this->request->getHeader('origin'));
        }

        if ($name === 'missing') {
            return $this->response->setError('Not found.', 404);
        }

        // Leaves status untouched, so a leaked status from an earlier request would show.
        return $this->response->setBody('hello ' . $name);
    }
}
