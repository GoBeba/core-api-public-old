<?php

namespace Fleetbase\Tests\Unit;

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Events\Dispatcher;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

/**
 * GoBeba's API key ships inside the rider app, so a public `v1` route is open to anyone with the APK. Stock
 * core-api served files, comments, chat channels and the organisation there; nothing of GoBeba's calls them.
 */
class PublicRoutesTest extends TestCase
{
    private ?Container $previous = null;

    protected function setUp(): void
    {
        $this->previous = Container::getInstance();
        $container      = new Container();
        Container::setInstance($container);
        $container->instance('config', new Repository());
        $router = new Router(new Dispatcher($container), $container);
        $container->instance('router', $router);
        Facade::setFacadeApplication($container);
        Facade::clearResolvedInstances();
        // The console's resource and sign-in routes come from macros; they are not what this test is about.
        Router::macro('fleetbaseRoutes', fn () => null);
        Router::macro('fleetbaseAuthRoutes', fn () => null);

        require __DIR__ . '/../../src/routes.php';
    }

    protected function tearDown(): void
    {
        Router::flushMacros();
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        Container::setInstance($this->previous);
    }

    /** @return string[] */
    private function uris(): array
    {
        return array_map(fn ($route) => $route->uri(), Container::getInstance()['router']->getRoutes()->getRoutes());
    }

    public function testNothingIsServedOnThePublicApi(): void
    {
        $this->assertSame([], array_values(array_filter($this->uris(), fn ($uri) => str_starts_with($uri, 'v1/'))));
    }

    public function testTheConsoleRoutesAreStillThere(): void
    {
        $this->assertContains('int/v1/onboard/should-onboard', $this->uris());
    }
}
