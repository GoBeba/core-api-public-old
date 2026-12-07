<?php

namespace Fleetbase\Tests\Unit;

use Fleetbase\Http\Requests\OnboardRequest;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Events\Dispatcher;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

/**
 * `onboard/create-account` answers without sign-in because a fresh install has nobody to sign in as. It must stop
 * answering as soon as an organisation exists.
 */
class FirstAccountOnlyTest extends TestCase
{
    private ?Container $previous = null;

    private Capsule $db;

    protected function setUp(): void
    {
        $this->previous = Container::getInstance();
        $container      = new Container();
        Container::setInstance($container);
        $container->instance('config', new Repository());
        Facade::setFacadeApplication($container);
        Facade::clearResolvedInstances();

        // `mysql` and `sandbox` as in the app, both in memory.
        $this->db = new Capsule($container);
        foreach (['mysql', 'sandbox'] as $name) {
            $this->db->addConnection(['driver' => 'sqlite', 'database' => ':memory:'], $name);
            $this->db->getConnection($name)->statement('create table companies (uuid varchar, deleted_at datetime)');
        }
        $this->db->setEventDispatcher(new Dispatcher($container));
        $this->db->bootEloquent();
        $container->instance('db', $this->db->getDatabaseManager());
        $this->useConnection('mysql');
    }

    protected function tearDown(): void
    {
        Model::unsetConnectionResolver();
        Model::unsetEventDispatcher();
        Model::clearBootedModels();
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        Container::setInstance($this->previous);
    }

    private function useConnection(string $name): void
    {
        $config                            = Container::getInstance()['config'];
        $config['database.default']        = $name;
        $config['fleetbase.connection.db'] = $name;
    }

    private function addCompany(?string $deletedAt = null): void
    {
        $this->db->getConnection('mysql')->table('companies')->insert(['uuid' => 'a', 'deleted_at' => $deletedAt]);
    }

    public function testAFreshInstallCanCreateItsFirstAccount(): void
    {
        $this->assertTrue((new OnboardRequest())->authorize());
    }

    public function testItClosesOnceAnOrganisationExists(): void
    {
        $this->addCompany();

        $this->assertFalse((new OnboardRequest())->authorize());
    }

    public function testADeletedOrganisationStillCounts(): void
    {
        $this->addCompany('2026-01-01 00:00:00');

        $this->assertFalse((new OnboardRequest())->authorize());
    }

    /** The console's sandbox header moves the default connection, and the sandbox holds no organisations. */
    public function testTheSandboxHeaderDoesNotReopenIt(): void
    {
        $this->addCompany();
        $this->useConnection('sandbox');

        $this->assertFalse((new OnboardRequest())->authorize());
    }

    public function testTheRefusalIsA403TheConsoleCanShow(): void
    {
        $this->addCompany();

        $request = (new OnboardRequest())->setContainer(Container::getInstance());

        try {
            // Before the rules run, so a stranger cannot learn which emails and phones already have accounts.
            $request->validateResolved();
            $this->fail('The request was accepted');
        } catch (HttpResponseException $e) {
            $this->assertSame(403, $e->getResponse()->getStatusCode());
            $this->assertNotEmpty($e->getResponse()->getData(true)['errors'][0]);
        }
    }
}
