<?php

namespace Fleetbase\Tests\Unit;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Fleetbase\Http\Controllers\Internal\v1\SocketController;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Events\Dispatcher;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

/**
 * A pass opens live updates, so only a signed-in console user may get one. `fleetbase.protected` asks for the sign-in,
 * and fleetops adds the guard that keeps riders out of that group (ApiGuardsTest).
 */
class SocketPassRouteTest extends TestCase
{
    private const KEY = '0123456789abcdef0123456789abcdef';

    private ?Container $previous = null;

    protected function setUp(): void
    {
        $this->previous = Container::getInstance();
        $container      = new Container();
        Container::setInstance($container);
        $container->instance('config', new Repository(['fleetbase' => ['socket' => ['auth_key' => self::KEY]]]));
        $router = new Router(new Dispatcher($container), $container);
        $container->instance('router', $router);
        Facade::setFacadeApplication($container);
        Facade::clearResolvedInstances();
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

    public function testThePassRouteNeedsAConsoleSignIn(): void
    {
        $route = collect(Container::getInstance()['router']->getRoutes()->getRoutes())->first(fn ($route) => $route->uri() === 'int/v1/socket/pass');

        $this->assertNotNull($route);
        $this->assertContains('fleetbase.protected', $route->middleware());
    }

    public function testItAnswersWithAPassForTheSignedInUser(): void
    {
        $request = Request::create('/int/v1/socket/pass');
        $request->setUserResolver(fn () => (object) ['uuid' => 'user-1']);

        $token  = (new SocketController())->pass($request)->getData()->token;
        $claims = JWT::decode($token, new Key(self::KEY, 'HS256'));

        $this->assertSame(['console', 'user-1'], [$claims->role, $claims->sub]);
    }
}
