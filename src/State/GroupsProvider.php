<?php

declare(strict_types=1);

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Entity\Group;
use App\Entity\User;
use App\Repository\GroupRepository;
use App\Repository\UserRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * @implements ProviderInterface<Group>
 */
class GroupsProvider implements ProviderInterface
{
    public function __construct(
        private readonly GroupRepository $groupRepository,
        private readonly UserRepository $userRepository,
        private readonly Security $security,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        $servicesEnabled = ($context['filters']['services_enabled'] ?? null) === 'true'; // @phpstan-ignore-line

        if (isset($context['filters']['user'])) { // @phpstan-ignore-line
            // Only platform admins can list the groups of another user (product edit screen).
            // Checked before the query: the operation security is evaluated after the provider.
            $currentUser = $this->security->getUser();
            $isCurrentUser = $currentUser instanceof User && (string) $currentUser->getId() === $context['filters']['user'];
            if (!$isCurrentUser && !$this->security->isGranted(User::ROLE_ADMIN)) {
                throw new AccessDeniedException();
            }

            $user = $this->userRepository->find($context['filters']['user']);

            $admin = (bool) ($context['filters']['admin'] ?? true); // @phpstan-ignore-line

            return $this->groupRepository->getGroupsByEnabledServices($servicesEnabled, $user, $admin);
        }

        return $this->groupRepository->getGroupsByEnabledServices($servicesEnabled);
    }
}
