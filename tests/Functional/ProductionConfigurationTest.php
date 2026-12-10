<?php

namespace App\Tests\Functional;

use App\Kernel;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;

/**
 * #86: the production kernel exposes no API documentation (Swagger UI,
 * ReDoc, OpenAPI, Hydra entrypoint), while dev and test keep it.
 *
 * Sends requests to the real prod kernel (APP_ENV=prod, no debug); none of
 * them touches the database. The kernel compiles into a fresh temporary
 * cache directory: a non-debug kernel never rebuilds its cache, so reusing
 * var/cache/prod could test stale code. Each test runs in its own PHP
 * process: a second kernel would stay in the memory of the main test process.
 */
#[RunTestsInSeparateProcesses]
final class ProductionConfigurationTest extends TestCase
{
    private ?Kernel $kernel = null;
    private string $cacheDir;

    protected function setUp(): void
    {
        $this->cacheDir = sys_get_temp_dir().'/locked-in-kernel-'.bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
        $this->kernel = null;
        (new Filesystem())->remove($this->cacheDir);
    }

    public function testTheApiDocumentationIsNotServedInProduction(): void
    {
        $this->kernel = $this->kernel('prod');

        $requests = [
            ['/api/docs', 'text/html'],
            ['/api/docs.jsonopenapi', 'application/vnd.openapi+json'],
            ['/api/docs.jsonld', 'application/ld+json'],
            ['/api/docs.json', 'application/json'],
            ['/api', 'application/ld+json'],
            ['/api/index.jsonld', 'application/ld+json'],
        ];
        foreach ($requests as [$url, $accept]) {
            $request = Request::create($url, server: ['HTTP_ACCEPT' => $accept]);
            $response = $this->kernel->handle($request);

            self::assertSame(404, $response->getStatusCode(), $url);
            self::assertStringNotContainsStringIgnoringCase('swagger', (string) $response->getContent(), $url);
            self::assertStringNotContainsString('/api/reservations', (string) $response->getContent(), $url);
            $this->kernel->terminate($request, $response);
        }
    }

    public function testTheApiDocumentationIsServedInTest(): void
    {
        $this->kernel = $this->kernel('test');

        $response = $this->kernel->handle(Request::create('/api/docs.jsonopenapi', server: ['HTTP_ACCEPT' => 'application/vnd.openapi+json']));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('Locked In API', json_decode((string) $response->getContent(), true)['info']['title'] ?? null);
    }

    private function kernel(string $environment): Kernel
    {
        return new class ($environment, $this->cacheDir) extends Kernel {
            public function __construct(string $environment, private readonly string $testCacheDir)
            {
                parent::__construct($environment, false);
            }

            public function getCacheDir(): string
            {
                return $this->testCacheDir.'/cache';
            }

            public function getBuildDir(): string
            {
                return $this->testCacheDir.'/build';
            }
        };
    }
}
