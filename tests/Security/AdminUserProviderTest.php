<?php

namespace App\Tests\Security;

use App\Security\AdminUserProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;

class AdminUserProviderTest extends TestCase
{
    private const TOKEN = 'a3f1c9e07b5d4e2f8a6c1b9d0e7f3a5c2b8d4e6f1a9c7b3d';

    public function testAdminHasTheMcpTokenAsPassword(): void
    {
        $user = (new AdminUserProvider(self::TOKEN))->loadUserByIdentifier('admin');

        self::assertSame('admin', $user->getUserIdentifier());
        self::assertSame(self::TOKEN, $user->getPassword());
        self::assertSame(['ROLE_ADMIN'], $user->getRoles());
    }

    /**
     * @return iterable<string, array{?string, string}>
     */
    public static function refusedLogins(): iterable
    {
        yield 'other username' => [self::TOKEN, 'root'];
        yield 'MCP_TOKEN not set' => [null, 'admin'];
        yield 'MCP_TOKEN empty' => ['', 'admin'];
        yield 'MCP_TOKEN too short' => ['short-secret', 'admin'];
    }

    #[DataProvider('refusedLogins')]
    public function testLoginIsRefused(?string $token, string $username): void
    {
        $this->expectException(UserNotFoundException::class);

        (new AdminUserProvider($token))->loadUserByIdentifier($username);
    }
}
