<?php

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * The test database is built by the migrations only (see AbstractApiTestCase):
 * it must match the Doctrine mapping exactly. Fails when an entity changes
 * without its migration (#79).
 */
final class DatabaseSchemaTest extends AbstractApiTestCase
{
    public function testMigrationsReproduceTheMappedSchema(): void
    {
        $application = new Application(static::$kernel);
        $application->setAutoExit(false);
        $output = new BufferedOutput();

        $exitCode = $application->run(new ArrayInput(['command' => 'doctrine:schema:validate']), $output);

        self::assertSame(
            0,
            $exitCode,
            "The schema built by the migrations differs from the mapping: generate a migration with doctrine:migrations:diff.\n".$output->fetch(),
        );
    }
}
