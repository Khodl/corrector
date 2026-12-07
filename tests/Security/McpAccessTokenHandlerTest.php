<?php

namespace App\Tests\Security;

use App\Security\McpAccessTokenHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;

class McpAccessTokenHandlerTest extends TestCase
{
    private const TOKEN = 'a3f1c9e07b5d4e2f8a6c1b9d0e7f3a5c2b8d4e6f1a9c7b3d';

    public function testValidTokenGivesTheMcpRole(): void
    {
        $badge = (new McpAccessTokenHandler(self::TOKEN))->getUserBadgeFrom(self::TOKEN);

        self::assertSame(['ROLE_MCP'], $badge->getUser()->getRoles());
    }

    /**
     * @return iterable<string, array{?string, string}>
     */
    public static function refusedTokens(): iterable
    {
        yield 'wrong token' => [self::TOKEN, self::TOKEN.'x'];
        yield 'empty token sent' => [self::TOKEN, ''];
        yield 'MCP_TOKEN not set' => [null, ''];
        yield 'MCP_TOKEN empty' => ['', ''];
        yield 'MCP_TOKEN too short, even if matching' => ['short-secret', 'short-secret'];
    }

    #[DataProvider('refusedTokens')]
    public function testRefusedTokens(?string $expected, string $sent): void
    {
        $this->expectException(BadCredentialsException::class);

        (new McpAccessTokenHandler($expected))->getUserBadgeFrom($sent);
    }
}
