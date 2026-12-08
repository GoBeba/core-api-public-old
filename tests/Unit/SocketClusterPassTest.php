<?php

namespace Fleetbase\Tests\Unit;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Fleetbase\Support\SocketCluster\SocketClusterPass;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

/**
 * The live-update server lets in only the holder of a pass signed with the server's key: console users may listen,
 * the backend may send.
 */
class SocketClusterPassTest extends TestCase
{
    private const KEY = '0123456789abcdef0123456789abcdef';

    private ?Container $previous = null;

    protected function setUp(): void
    {
        $this->previous = Container::getInstance();
        $container      = new Container();
        Container::setInstance($container);
        $container->instance('config', new Repository(['fleetbase' => ['socket' => ['auth_key' => self::KEY]]]));
        Facade::setFacadeApplication($container);
        Facade::clearResolvedInstances();
    }

    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        Container::setInstance($this->previous);
    }

    public function testAConsolePassNamesTheUserAndLastsAnHour(): void
    {
        $claims = JWT::decode(SocketClusterPass::console('user-1'), new Key(self::KEY, 'HS256'));

        $this->assertSame('console', $claims->role);
        $this->assertSame('user-1', $claims->sub);
        $this->assertEqualsWithDelta(time() + 3600, $claims->exp, 5);
    }

    public function testTheBackendPassLastsAMinute(): void
    {
        $claims = JWT::decode(SocketClusterPass::server(), new Key(self::KEY, 'HS256'));

        $this->assertSame('server', $claims->role);
        $this->assertEqualsWithDelta(time() + 60, $claims->exp, 5);
    }

    public function testWithoutAUsableKeyThereIsNoPass(): void
    {
        foreach ([null, '', str_repeat('a', 31)] as $key) {
            Container::getInstance()['config']->set('fleetbase.socket.auth_key', $key);

            $this->assertNull(SocketClusterPass::console('user-1'));
            $this->assertNull(SocketClusterPass::server());
        }
    }
}
