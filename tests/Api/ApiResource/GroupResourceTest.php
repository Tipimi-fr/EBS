<?php

/** @noinspection PhpUnhandledExceptionInspection */

declare(strict_types=1);

namespace App\Tests\Api\ApiResource;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use App\Test\KernelTrait;
use App\Tests\TestReference;
use Hautelook\AliceBundle\PhpUnit\RefreshDatabaseTrait;

final class GroupResourceTest extends ApiTestCase
{
    use RefreshDatabaseTrait;
    use KernelTrait;

    private const COUNT = TestReference::GROUP_COUNT;

    /**
     * @see GroupResource
     * @see GroupGetStatsProvider
     */
    public function testGroupResourceStats(): void
    {
        $client = self::createClient();
        $response = $client->request('GET', '/api/groups/stats');
        self::assertResponseHeaderSame('content-type', 'application/ld+json; charset=utf-8');
        self::assertJsonEquals([
            '@context' => '/api/contexts/Group',
            '@id' => '/api/groups/stats',
            '@type' => 'Group',
            'count' => self::COUNT,
        ]);
        $responseArray = $response->toArray();
        self::assertEqualsCanonicalizing(['@context', '@id', '@type', 'count'], array_keys($responseArray));
    }

    /**
     * TIPIMIEB-20 : sans le filtre services_enabled, pas d'avertissement
     * « Undefined array key ».
     *
     * @see GroupsProvider
     */
    public function testGroupCollectionWithoutServicesEnabledFilter(): void
    {
        $client = self::createClient();
        $this->loginAsUser($client);
        $client->request('GET', '/api/groups');
        self::assertResponseIsSuccessful();
    }
}
