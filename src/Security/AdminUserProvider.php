<?php

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * The single user of the web app, "admin", whose password is the MCP_TOKEN env var (checked by HTTP basic auth).
 *
 * Fails closed: while MCP_TOKEN is empty or too short, the user does not exist and every login is refused.
 *
 * @implements UserProviderInterface<InMemoryUser>
 */
final class AdminUserProvider implements UserProviderInterface
{
    public const USERNAME = 'admin';
    public const ROLE = 'ROLE_ADMIN';

    public function __construct(
        #[Autowire('%env(default::MCP_TOKEN)%')]
        #[\SensitiveParameter]
        private readonly ?string $password,
    ) {
    }

    public function loadUserByIdentifier(string $identifier): UserInterface
    {
        $password = (string) $this->password;
        if (self::USERNAME !== $identifier || \strlen($password) < McpAccessTokenHandler::MIN_TOKEN_LENGTH) {
            throw new UserNotFoundException();
        }

        return new InMemoryUser(self::USERNAME, $password, [self::ROLE]);
    }

    public function refreshUser(UserInterface $user): UserInterface
    {
        if (!$user instanceof InMemoryUser) {
            throw new UnsupportedUserException();
        }

        return $this->loadUserByIdentifier($user->getUserIdentifier());
    }

    public function supportsClass(string $class): bool
    {
        return InMemoryUser::class === $class;
    }
}
