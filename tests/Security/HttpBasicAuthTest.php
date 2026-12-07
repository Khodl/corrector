<?php

namespace App\Tests\Security;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The web app is behind HTTP basic auth: user "admin", password MCP_TOKEN (see .env.test).
 */
class HttpBasicAuthTest extends WebTestCase
{
    private const PASSWORD = 'test-token-0123456789abcdef0123456789abcdef';

    public function testAnonymousRequestIsChallenged(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertResponseStatusCodeSame(401);
        self::assertResponseHeaderSame('WWW-Authenticate', 'Basic realm="Corrector"');
    }

    public function testWrongPasswordIsRefused(): void
    {
        $client = static::createClient([], ['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => 'wrong']);
        $client->request('GET', '/');

        self::assertResponseStatusCodeSame(401);
    }

    public function testAdminWithMcpTokenGetsIn(): void
    {
        $client = static::createClient([], ['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => self::PASSWORD]);
        $client->request('GET', '/');

        self::assertResponseRedirects();
    }

    public function testMcpEndpointStillUsesTheBearerToken(): void
    {
        $client = static::createClient([], ['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => self::PASSWORD]);
        $client->request('POST', '/mcp');

        self::assertResponseStatusCodeSame(401);
    }
}
