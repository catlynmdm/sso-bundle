<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Tests\Unit;

use Catlyn\SsoBundle\Oidc\FlowStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

final class FlowStoreTest extends TestCase
{
    public function testFlowCanBeConsumedOnlyOnce(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $store = new FlowStore();
        $flow = $store->start($session, 'microsoft', '/pim', false);

        self::assertSame('microsoft', $store->consume($session, $flow['state'])['provider']);
        self::assertNull($store->consume($session, $flow['state']));
    }

    public function testUnknownStateIsRejected(): void
    {
        $session = new Session(new MockArraySessionStorage());
        (new FlowStore())->start($session, 'okta', '/', false);

        self::assertNull((new FlowStore())->consume($session, 'forged'));
        self::assertNull((new FlowStore())->consume($session, ''));
    }

    public function testKeepsOnlyRecentFlows(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $store = new FlowStore();
        $first = $store->start($session, 'a', '/', false);
        for ($i = 0; $i < 6; $i++) {
            $store->start($session, 'a', '/', false);
        }

        self::assertNull($store->consume($session, $first['state']));
    }

    public function testPkceChallengeMatchesRfc7636Example(): void
    {
        self::assertSame(
            'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM',
            FlowStore::codeChallenge('dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk')
        );
    }
}
