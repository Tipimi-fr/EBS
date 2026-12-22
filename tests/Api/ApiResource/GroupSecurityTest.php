<?php

/** @noinspection PhpUnhandledExceptionInspection */

declare(strict_types=1);

namespace App\Tests\Api\ApiResource;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use App\Entity\Group;
use App\Test\ContainerRepositoryTrait;
use App\Test\KernelTrait;
use App\Tests\TestReference;
use Hautelook\AliceBundle\PhpUnit\ReloadDatabaseTrait;
use Symfony\Component\HttpFoundation\Response;

/**
 * TIPIMIEB-23.
 *
 * @see Group
 * @see GroupsProvider
 * @see GroupChildServicesEnabledProcessor
 */
final class GroupSecurityTest extends ApiTestCase
{
    use ReloadDatabaseTrait;
    use KernelTrait;
    use ContainerRepositoryTrait;

    private const GROUP_PARENT = '1ed7184b-3fee-66f4-9ed6-9df6576c32d3';
    private const EXPOSED_FIELDS = ['id', 'name', 'servicesEnabled', 'parentsRecursively', 'childrenRecursively'];
    private const PATCH_OPTIONS = ['headers' => ['Content-Type' => 'application/merge-patch+json']];

    /**
     * @return iterable<string, array{?string, string, int}>
     */
    public function provideDisableChildServicesDenied(): iterable
    {
        yield 'anonymous' => [null, TestReference::GROUP_1, Response::HTTP_UNAUTHORIZED];
        yield 'simple user' => [TestReference::USER_17, TestReference::GROUP_1, Response::HTTP_FORBIDDEN];
        yield 'user with a pending invitation' => [TestReference::USER_11, TestReference::GROUP_7, Response::HTTP_FORBIDDEN];
        yield 'admin of another group' => [TestReference::USER_16, TestReference::GROUP_7, Response::HTTP_FORBIDDEN];
    }

    /**
     * @dataProvider provideDisableChildServicesDenied
     */
    public function testDisableChildServicesDenied(?string $userId, string $groupId, int $expectedStatus): void
    {
        $client = self::createClient();
        $subGroups = $this->createSubGroupsWithServices($groupId);
        if ($userId !== null) {
            $this->login($client, $userId);
        }

        $client->request('PATCH', '/api/groups/'.$groupId.'/disable_child_services', self::PATCH_OPTIONS);
        $status = $client->getResponse()?->getStatusCode();

        // a refused call must not have changed anything
        self::assertSame([true, true], $this->getServicesEnabled($subGroups), 'The services of the subgroups were modified.');
        self::assertSame($expectedStatus, $status);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public function provideDisableChildServicesAllowed(): iterable
    {
        yield 'admin of the group' => [TestReference::USER_16];
        yield 'platform admin' => [TestReference::ADMIN_LOIC];
    }

    /**
     * @dataProvider provideDisableChildServicesAllowed
     */
    public function testDisableChildServicesAllowed(string $userId): void
    {
        $client = self::createClient();
        $subGroups = $this->createSubGroupsWithServices(TestReference::GROUP_1);
        $this->login($client, $userId);

        $response = $client->request('PATCH', '/api/groups/'.TestReference::GROUP_1.'/disable_child_services', self::PATCH_OPTIONS);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        // the Stimulus controller reads the IRIs of the subgroups to update their toggles
        self::assertEqualsCanonicalizing(
            array_map(static fn (string $id) => '/api/groups/'.$id, $subGroups),
            $response->toArray()['childrenRecursively'],
        );
        self::assertSame([false, false], $this->getServicesEnabled($subGroups));
    }

    public function testReadAnonymousFailure(): void
    {
        $client = self::createClient();
        foreach (['', '?services_enabled=true', '?user='.TestReference::USER_16, '?user=', '?user=foo', '/'.TestReference::GROUP_1] as $path) {
            $client->request('GET', '/api/groups'.$path);
            self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED, $path);
        }
    }

    public function testReadExposesOnlyExpectedFields(): void
    {
        $client = self::createClient();
        $this->loginAsUser($client);

        $group = $client->request('GET', '/api/groups/'.TestReference::GROUP_1)->toArray();
        self::assertEqualsCanonicalizing(['@context', '@id', '@type', ...self::EXPOSED_FIELDS], array_keys($group));

        $groups = $client->request('GET', '/api/groups')->toArray()['hydra:member'];
        self::assertCount(TestReference::GROUP_COUNT, $groups);
        foreach ($groups as $item) {
            self::assertEqualsCanonicalizing(['@id', '@type', ...self::EXPOSED_FIELDS], array_keys($item));
        }
    }

    /**
     * The Stimulus controllers fetch the parents and children by IRI.
     */
    public function testParentsAndChildrenAreExposedAsIris(): void
    {
        $client = self::createClient();
        $this->loginAsUser($client);

        $children = $client->request('GET', '/api/groups/'.self::GROUP_PARENT)->toArray()['childrenRecursively'];
        self::assertCount(1, $children);
        self::assertIsString($children[0]);
        self::assertStringStartsWith('/api/groups/', $children[0]);

        $child = $client->request('GET', $children[0])->toArray();
        self::assertSame(['/api/groups/'.self::GROUP_PARENT], $child['parentsRecursively']);
    }

    /**
     * @return iterable<string, array{string, string, int}>
     */
    public function provideUserFilter(): iterable
    {
        yield 'user, own groups' => [TestReference::USER_17, 'user='.TestReference::USER_17, Response::HTTP_OK];
        yield 'user, groups of someone else' => [TestReference::USER_17, 'user='.TestReference::USER_16, Response::HTTP_FORBIDDEN];
        yield 'user, unknown user' => [TestReference::USER_17, 'user='.TestReference::UUID_404, Response::HTTP_FORBIDDEN];
        yield 'user, empty filter' => [TestReference::USER_17, 'user=', Response::HTTP_FORBIDDEN];
        yield 'user, invalid uuid' => [TestReference::USER_17, 'user=foo', Response::HTTP_FORBIDDEN];
        yield 'user, array' => [TestReference::USER_17, 'user[]='.TestReference::USER_16, Response::HTTP_FORBIDDEN];
        // any account that created a group is a group admin
        yield 'group admin, groups of someone else' => [TestReference::USER_16, 'user='.TestReference::USER_17, Response::HTTP_FORBIDDEN];
    }

    /**
     * @dataProvider provideUserFilter
     */
    public function testUserFilterAccess(string $userId, string $query, int $expectedStatus): void
    {
        $client = self::createClient();
        $this->login($client, $userId);
        $client->request('GET', '/api/groups?services_enabled=false&'.$query);
        self::assertResponseStatusCodeSame($expectedStatus);
    }

    public function testUserFilterResults(): void
    {
        $client = self::createClient();
        $url = '/api/groups?services_enabled=false&user=';

        $this->loginAsUser16($client);
        $groups = $client->request('GET', $url.TestReference::USER_16)->toArray()['hydra:member'];
        self::assertSame([TestReference::GROUP_1], array_column($groups, 'id'));

        // product edit screen of the back office
        $this->loginAsAdmin($client);
        $groups = $client->request('GET', $url.TestReference::USER_16.'&admin=0')->toArray()['hydra:member'];
        self::assertSame([TestReference::GROUP_1], array_column($groups, 'id'));
    }

    /**
     * Adds a child and a grandchild, both with their services enabled.
     *
     * @return list<string>
     */
    private function createSubGroupsWithServices(string $groupId): array
    {
        $manager = self::getContainer()->get('doctrine')->getManager();
        $parent = $this->getGroupRepository()->get($groupId);
        $ids = [];
        foreach (['child', 'grandchild'] as $name) {
            $group = (new Group())->setName('TIPIMIEB-23 '.$name)->setParent($parent);
            $group->setServicesEnabled(true);
            $manager->persist($group);
            $ids[] = (string) $group->getId();
            $parent = $group;
        }
        $manager->flush();
        $manager->clear();

        return $ids;
    }

    /**
     * @param list<string> $groupIds
     *
     * @return list<bool>
     */
    private function getServicesEnabled(array $groupIds): array
    {
        $this->fixDoctrine();

        return array_map(fn (string $id) => $this->getGroupRepository()->get($id)->getServicesEnabled(), $groupIds);
    }
}
