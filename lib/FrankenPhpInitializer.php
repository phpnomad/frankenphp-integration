<?php

namespace PHPNomad\FrankenPhp\Integration;

use PHPNomad\Di\Interfaces\CanSetContainer;
use PHPNomad\Di\Interfaces\HasBindings;
use PHPNomad\Di\Interfaces\Resetter;
use PHPNomad\Di\Traits\HasSettableContainer;
use PHPNomad\Events\Interfaces\HasListeners;
use PHPNomad\FrankenPhp\Integration\Events\RequestStarted;
use PHPNomad\FrankenPhp\Integration\Exceptions\WorkerConfigurationException;
use PHPNomad\FrankenPhp\Integration\Factories\CallbackRequestResponseFactory;
use PHPNomad\FrankenPhp\Integration\Http\PassThroughRequest;
use PHPNomad\FrankenPhp\Integration\Http\PassThroughResponse;
use PHPNomad\FrankenPhp\Integration\Interfaces\CurrentRequestStore;
use PHPNomad\FrankenPhp\Integration\Interfaces\RequestResponseFactory;
use PHPNomad\FrankenPhp\Integration\Listeners\ResetOnRequestStart;
use PHPNomad\FrankenPhp\Integration\Stores\SingleSlotRequestStore;
use PHPNomad\Http\Interfaces\Request;
use PHPNomad\Http\Interfaces\Response;
use PHPNomad\Loader\Interfaces\HasClassDefinitions;
use PHPNomad\Loader\Interfaces\Loadable;

/**
 * Binds the FrankenPHP platform layer. Load it after every other initializer,
 * so its Request and Response bindings replace the app's.
 *
 * ```php
 * new FrankenPhpInitializer(
 *     fn() => MyRequest::fromGlobals(),
 *     fn() => new MyResponse()
 * );
 * ```
 */
class FrankenPhpInitializer implements HasClassDefinitions, HasListeners, CanSetContainer, Loadable
{
    use HasSettableContainer;

    protected RequestResponseFactory $factory;

    /**
     * @param callable(): Request $createRequest Builds the app's own Request for
     *        the request that just started.
     * @param callable(): Response $createResponse Builds an empty app Response.
     * @param list<class-string> $requestAbstracts Extra types to bind to the
     *        pass-through Request, such as an app interface that extends
     *        PHPNomad's Request. The pass-through class must be one of them.
     * @param list<class-string> $responseAbstracts Extra types to bind to the
     *        pass-through Response, with the same rule.
     * @param class-string<PassThroughRequest> $passThroughRequest The
     *        pass-through Request class. Give a subclass when an extra type
     *        needs methods PassThroughRequest does not have.
     * @param class-string<PassThroughResponse> $passThroughResponse The
     *        pass-through Response class, with the same rule.
     * @throws WorkerConfigurationException When a class or extra type cannot
     *         hold the pass-through object.
     */
    public function __construct(
        callable $createRequest,
        callable $createResponse,
        protected array $requestAbstracts = [],
        protected array $responseAbstracts = [],
        protected string $passThroughRequest = PassThroughRequest::class,
        protected string $passThroughResponse = PassThroughResponse::class
    ) {
        $this->factory = new CallbackRequestResponseFactory($createRequest, $createResponse);
        $this->assertAssignable($passThroughRequest, [PassThroughRequest::class]);
        $this->assertAssignable($passThroughResponse, [PassThroughResponse::class]);
        $this->assertAssignable($passThroughRequest, $requestAbstracts);
        $this->assertAssignable($passThroughResponse, $responseAbstracts);
    }

    /** @inheritDoc */
    public function getClassDefinitions(): array
    {
        return [
            SingleSlotRequestStore::class => CurrentRequestStore::class,
            $this->passThroughRequest => array_merge([Request::class], $this->requestAbstracts),
            $this->passThroughResponse => array_merge([Response::class], $this->responseAbstracts),
        ];
    }

    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle<RequestStarted>>>
     */
    public function getListeners(): array
    {
        return [
            RequestStarted::class => ResetOnRequestStart::class,
        ];
    }

    /**
     * Binds the app's factory and, when the container can reset its own
     * objects, binds the container as the Resetter.
     *
     * @throws WorkerConfigurationException
     */
    public function load(): void
    {
        $container = $this->container;

        if (!$container instanceof HasBindings) {
            throw new WorkerConfigurationException(
                'FrankenPhpInitializer needs a container that implements PHPNomad\Di\Interfaces\HasBindings.'
            );
        }

        $factory = $this->factory;
        $container->bindFactory(RequestResponseFactory::class, fn() => $factory);

        if ($container instanceof Resetter) {
            $container->bindFactory(Resetter::class, fn() => $container);
        }
    }

    /**
     * @param string $passThrough
     * @param array<mixed> $abstracts
     * @throws WorkerConfigurationException
     */
    protected function assertAssignable(string $passThrough, array $abstracts): void
    {
        foreach ($abstracts as $abstract) {
            if (!is_string($abstract) || !is_a($passThrough, $abstract, true)) {
                throw new WorkerConfigurationException(sprintf(
                    'Cannot bind %s to %s, because %s is not a %s. Type consumers against an interface, '
                    . 'and give FrankenPhpInitializer a pass-through subclass that implements it.',
                    $passThrough,
                    is_string($abstract) ? $abstract : get_debug_type($abstract),
                    $passThrough,
                    is_string($abstract) ? $abstract : get_debug_type($abstract)
                ));
            }
        }
    }
}
