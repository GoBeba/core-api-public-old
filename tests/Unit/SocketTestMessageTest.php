<?php

namespace Fleetbase\Tests\Unit;

use Fleetbase\Http\Controllers\Internal\v1\SettingController;
use Fleetbase\Http\Requests\AdminRequest;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The admin's socket test is how a refused or misaddressed live update gets diagnosed: a failed send has to say why.
 */
class SocketTestMessageTest extends TestCase
{
    private ?Container $previous = null;

    protected function setUp(): void
    {
        $this->previous = Container::getInstance();
        $container      = new Container();
        Container::setInstance($container);
        // nothing listens on this port
        $container->instance('config', new Repository([
            'broadcasting' => ['connections' => ['socketcluster' => ['options' => ['host' => '127.0.0.1', 'port' => 9]]]],
        ]));
        $container->instance('log', $this->createMock(LoggerInterface::class));
        $container->instance(ResponseFactory::class, new class {
            public function json($data)
            {
                return new JsonResponse($data);
            }
        });
        Facade::setFacadeApplication($container);
        Facade::clearResolvedInstances();
    }

    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        Container::setInstance($this->previous);
    }

    public function testAFailedSendSaysWhy(): void
    {
        $answer = (new SettingController())->testSocketcluster(new AdminRequest())->getData();

        $this->assertSame('error', $answer->status);
        $this->assertStringNotContainsString('successfully', $answer->message);
        $this->assertNotSame('', $answer->message);
    }
}
