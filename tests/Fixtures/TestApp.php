<?php

namespace PHPNomad\FrankenPhp\Integration\Tests\Fixtures;

use PHPNomad\FrankenPhp\Integration\FrankenPhpInitializer;
use PHPNomad\Loader\Bootstrapper;

/**
 * Boots a container the way an app's worker entry file does.
 */
class TestApp
{
    public static function boot(bool $withLogger = true, bool $platformLast = true): TestContainer
    {
        $container = new TestContainer();
        $platform = new FrankenPhpInitializer(
            fn() => AppRequest::fromGlobals(),
            fn() => new AppResponse()
        );
        $app = new AppInitializer($withLogger);

        $initializers = $platformLast ? [$app, $platform] : [$platform, $app];
        (new Bootstrapper($container, new EventsInitializer(), ...$initializers))->load();

        return $container;
    }
}
