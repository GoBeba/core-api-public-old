<?php

namespace Fleetbase\Tests\Unit;

use Fleetbase\Models\ApiCredential;
use Fleetbase\Observers\ApiCredentialObserver;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Hashing\BcryptHasher;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

/**
 * An API key is the only thing that stands between a caller and the API, so it has to be unguessable. Keys used to be
 * an encoding of the second they were created: knowing roughly when one was made was enough to rebuild it.
 */
class ApiKeyRandomnessTest extends TestCase
{
    private const CREATED = '2026-12-07 10:00:00';

    private ?Container $previous = null;

    protected function setUp(): void
    {
        $this->previous = Container::getInstance();
        $container      = new Container();
        Container::setInstance($container);
        $container->instance('config', new Repository());
        $container->instance('hash', new BcryptHasher(['rounds' => 4]));
        Facade::setFacadeApplication($container);
        Facade::clearResolvedInstances();
    }

    protected function tearDown(): void
    {
        Model::clearBootedModels();
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        Container::setInstance($this->previous);
    }

    /** A credential as the observer sees it right after the insert, with nothing written anywhere. */
    private function issue(bool $testMode = false): ApiCredential
    {
        $credential = new class extends ApiCredential {
            protected $dateFormat = 'Y-m-d H:i:s';

            public function save(array $options = [])
            {
                return true;
            }
        };
        $credential->setRawAttributes(['created_at' => self::CREATED, 'test_mode' => (int) $testMode]);

        (new ApiCredentialObserver())->created($credential);

        return $credential;
    }

    public function testTwoKeysMadeInTheSameSecondAreDifferent(): void
    {
        $this->assertNotSame($this->issue()->key, $this->issue()->key);
    }

    public function testAKeyCannotBeRebuiltFromItsCreationTime(): void
    {
        $digits  = array_map('intval', str_split((string) strtotime(self::CREATED)));
        $rebuilt = 'flb_live_' . (new \Sqids\Sqids())->encode($digits);

        $this->assertNotSame($rebuilt, $this->issue()->key);
    }

    public function testLiveAndTestKeysKeepTheirPrefixAndMatchingSecret(): void
    {
        foreach (['flb_live_' => false, 'flb_test_' => true] as $prefix => $testMode) {
            $credential = $this->issue($testMode);

            $this->assertMatchesRegularExpression('/^' . $prefix . '[A-Za-z0-9]{32}$/', $credential->key);
            $this->assertTrue(password_verify(substr($credential->key, strlen($prefix)), $credential->secret));
        }
    }
}
