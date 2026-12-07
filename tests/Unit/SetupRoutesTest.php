<?php

namespace Fleetbase\Tests\Unit;

use Fleetbase\Expansions\Route as RouteExpansion;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Events\Dispatcher;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

/**
 * Stock core-api let anyone who could reach the server run the installer's database commands and sign up a new
 * organisation. GoBeba sets its database up with `api/deploy.sh` and invites its staff.
 */
class SetupRoutesTest extends TestCase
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
        // The console's resource routes are not what this test is about; its sign-in routes are.
        Router::macro('fleetbaseRoutes', fn () => null);
        Router::macro('fleetbaseAuthRoutes', (new RouteExpansion())->fleetbaseAuthRoutes());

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

    public function testNobodyCanRunTheInstallerOverHttp(): void
    {
        $this->assertSame([], array_values(array_intersect(
            ['int/v1/installer/createdb', 'int/v1/installer/migrate', 'int/v1/installer/seed'],
            $this->uris()
        )));
    }

    public function testThereIsNoOpenSignUp(): void
    {
        $this->assertNotContains('int/v1/auth/sign-up', $this->uris());
    }

    public function testTheConsoleCanStillBootSignInAndCreateTheFirstAccount(): void
    {
        $uris = $this->uris();

        foreach (['installer/initialize', 'onboard/should-onboard', 'onboard/create-account', 'auth/login'] as $uri) {
            $this->assertContains('int/v1/' . $uri, $uris);
        }
    }
}
