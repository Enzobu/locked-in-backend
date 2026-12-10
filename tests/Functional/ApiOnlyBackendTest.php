<?php

namespace App\Tests\Functional;

use Symfony\Component\HttpFoundation\Response;

/**
 * #109: the backend only serves APIs. The Twig back office, its form login
 * and the home page are gone.
 */
final class ApiOnlyBackendTest extends AbstractApiTestCase
{
    public function testRootPathIsNotFound(): void
    {
        self::assertSame(Response::HTTP_NOT_FOUND, $this->client->request('GET', '/')->getStatusCode());
    }

    public function testTwigBackOfficeRoutesAreGone(): void
    {
        $admin = $this->createBackOfficeUser('admin@test.com', 'password', ['ROLE_ADMIN']);
        $token = $this->tokenFor($admin);

        foreach (['/admin', '/admin/login', '/admin/logout', '/admin/users', '/admin/companies'] as $url) {
            self::assertSame(Response::HTTP_NOT_FOUND, $this->client->request('GET', $url)->getStatusCode(), $url);
            self::assertSame(Response::HTTP_NOT_FOUND, $this->authedRequest('GET', $url, $token)->getStatusCode(), $url);
        }
    }

    public function testSwaggerUiIsStillServed(): void
    {
        // symfony/twig-bundle is kept only for the Swagger UI page.
        $response = $this->client->request('GET', '/api/docs', ['headers' => ['Accept' => 'text/html']]);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringContainsString('swagger', strtolower($response->getContent()));
    }
}
