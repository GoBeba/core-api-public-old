<?php

namespace Fleetbase\Tests\Unit;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Fleetbase\Support\SocketCluster\SocketClusterHandshake;
use Fleetbase\Support\SocketCluster\SocketClusterService;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use WebSocket\Client;

/**
 * The backend has to show the live-update server its pass, and a send that does not arrive must not stay silent:
 * a wrong address on dev dropped every update without a line in any log.
 */
class SocketClusterSendTest extends TestCase
{
    private const KEY = '0123456789abcdef0123456789abcdef';

    private ?Container $previous = null;

    private $client;

    private $log;

    private SocketClusterService $service;

    protected function setUp(): void
    {
        $this->previous = Container::getInstance();
        $container      = new Container();
        Container::setInstance($container);
        $container->instance('config', new Repository([
            'fleetbase'    => ['socket' => ['auth_key' => self::KEY]],
            'broadcasting' => ['connections' => ['socketcluster' => ['options' => ['host' => 'socket', 'port' => 8000]]]],
        ]));
        $this->log = $this->createMock(LoggerInterface::class);
        $container->instance('log', $this->log);
        Facade::setFacadeApplication($container);
        Facade::clearResolvedInstances();

        $this->client  = $this->createMock(Client::class);
        $this->service = new SocketClusterService();
        (new \ReflectionProperty($this->service, 'client'))->setValue($this->service, $this->client);
    }

    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        Container::setInstance($this->previous);
    }

    public function testTheHandshakeCarriesThePass(): void
    {
        $sent = json_decode((new SocketClusterHandshake(7, 'abc'))->getContent(), true);

        $this->assertSame(['event' => '#handshake', 'data' => ['authToken' => 'abc'], 'cid' => 7], $sent);
    }

    public function testASendOpensWithTheBackendPass(): void
    {
        $sent = [];
        $this->client->method('send')->willReturnCallback(function ($message) use (&$sent) {
            $sent[] = json_decode($message->getContent(), true);
        });
        $this->client->method('receive')->willReturn('{"rid":1}');

        $this->service->send('order.x', ['a' => 1]);

        $this->assertSame('#handshake', $sent[0]['event']);
        $this->assertSame('server', JWT::decode($sent[0]['data']['authToken'], new Key(self::KEY, 'HS256'))->role);
    }

    public function testARefusedSendIsFalseAndLogged(): void
    {
        $this->serverAnswers(['message' => 'Sign in to use live updates']);
        $this->log->expects($this->once())->method('warning')->with('Live update not delivered', $this->callback(fn ($context) => $context['channel'] === 'order.x'));

        $this->assertFalse($this->service->send('order.x', ['a' => 1]));
        $this->assertStringContainsString('Sign in', $this->service->error());
    }

    public function testARefusalIsSeenPastOtherServerMessages(): void
    {
        $this->serverAnswers(['message' => 'Sign in to use live updates'], ['{"event":"#removeAuthToken"}']);

        $this->assertFalse($this->service->send('order.x', ['a' => 1]));
        $this->assertStringContainsString('Sign in', $this->service->error());
    }

    public function testAnUnreachableServerIsLogged(): void
    {
        $this->client->method('send')->willThrowException(new \RuntimeException('Could not open socket'));
        $this->log->expects($this->once())->method('warning');

        $this->assertFalse($this->service->send('order.x', ['a' => 1]));
    }

    public function testADeliveredSendIsNotLogged(): void
    {
        $this->serverAnswers();
        $this->log->expects($this->never())->method('warning');

        $this->assertTrue($this->service->send('order.x', ['a' => 1]));
    }

    /** Answers like the server: each reply carries the number of the message it answers. */
    private function serverAnswers(?array $publishError = null, array $queue = []): void
    {
        $this->client->method('send')->willReturnCallback(function ($message) use (&$queue, $publishError) {
            $sent    = json_decode($message->getContent(), true);
            $refused = $sent['event'] === '#publish' && $publishError;
            $queue[] = json_encode(['rid' => $sent['cid']] + ($refused ? ['error' => $publishError] : []));
        });
        $this->client->method('receive')->willReturnCallback(function () use (&$queue) {
            return array_shift($queue);
        });
    }
}
