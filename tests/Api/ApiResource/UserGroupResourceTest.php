<?php

/** @noinspection PhpUnhandledExceptionInspection */

declare(strict_types=1);

namespace App\Tests\Api\ApiResource;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use App\Test\KernelTrait;
use App\Tests\TestReference;
use Hautelook\AliceBundle\PhpUnit\RefreshDatabaseTrait;
use Symfony\Component\HttpFoundation\Response;

/**
 * @see UserGroup
 */
final class UserGroupResourceTest extends ApiTestCase
{
    use RefreshDatabaseTrait;
    use KernelTrait;

    private const API_URL = '/api/user_groups/'.TestReference::USER_GROUP_LOIC_GROUP_7;

    /**
     * TIPIMIEB-20 : un visiteur anonyme ne doit ni lire ni modifier une adhésion.
     */
    public function testUserGroupGetAnonymousFailure(): void
    {
        $client = self::createClient();
        $client->request('GET', self::API_URL);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $client->request('GET', '/api/user_groups');
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        // Read-only resource: no write operation is exposed anymore.
        $client->request('DELETE', self::API_URL);
        self::assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
    }

    public function testUserGroupGetNonAdminFailure(): void
    {
        $client = self::createClient();
        $this->loginAsUser($client);
        $client->request('GET', self::API_URL);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    /**
     * TIPIMIEB-20 : la sérialisation ne doit plus parcourir tout le graphe
     * (User, Group, Category…) et lever une CircularReferenceException.
     */
    public function testUserGroupGetAdminSuccess(): void
    {
        $client = self::createClient();
        $this->loginAsAdmin($client);
        $response = $client->request('GET', self::API_URL);
        self::assertResponseIsSuccessful();
        self::assertJsonContains([
            '@id' => self::API_URL,
            '@type' => 'UserGroup',
            'id' => TestReference::USER_GROUP_LOIC_GROUP_7,
            'userId' => TestReference::ADMIN_LOIC,
            'group' => '/api/groups/'.TestReference::GROUP_7,
            'membership' => 'member',
            'mainAdminAccount' => false,
        ]);
        self::assertArrayNotHasKey('user', $response->toArray());

        $client->request('GET', '/api/user_groups');
        self::assertResponseIsSuccessful();
    }
}
