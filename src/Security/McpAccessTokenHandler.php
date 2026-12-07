<?php

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

/**
 * Checks the "Authorization: Bearer <token>" header of the MCP endpoint against the MCP_TOKEN env var.
 *
 * Fails closed: while MCP_TOKEN is empty or too short, every request is refused.
 */
final class McpAccessTokenHandler implements AccessTokenHandlerInterface
{
    public const ROLE = 'ROLE_MCP';
    public const MIN_TOKEN_LENGTH = 32;

    public function __construct(
        #[Autowire('%env(default::MCP_TOKEN)%')]
        #[\SensitiveParameter]
        private readonly ?string $expectedToken,
    ) {
    }

    public function getUserBadgeFrom(#[\SensitiveParameter] string $accessToken): UserBadge
    {
        $expected = (string) $this->expectedToken;
        if (\strlen($expected) < self::MIN_TOKEN_LENGTH || !hash_equals($expected, $accessToken)) {
            throw new BadCredentialsException('Invalid MCP token.');
        }

        return new UserBadge('mcp', fn (string $identifier) => new InMemoryUser($identifier, null, [self::ROLE]));
    }
}
