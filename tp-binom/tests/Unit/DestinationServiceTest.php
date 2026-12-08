<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Utils\Config;
use App\Utils\DatabaseFactory;
use App\Utils\DestinationService;
use PHPUnit\Framework\TestCase;

class DestinationServiceTest extends TestCase
{
    public function testCitiesAreReadFromTheCitiesTableInAlphabeticalOrder(): void
    {
        $db = DatabaseFactory::create(new Config([
            'database' => [
                'driver' => 'sqlite',
                'file_path' => ':memory:',
            ],
        ]));
        $migration = file_get_contents(
            dirname(__DIR__, 2) . '/migrations/20261208140000_create_cities.sql'
        );
        if ($migration === false) {
            $this->fail('Cities migration could not be read.');
        }
        $db->exec($migration);

        $this->assertSame(
            ['Antananarivo', 'Antsirabe', 'Mahajanga', 'Toamasina'],
            (new DestinationService($db))->cities()
        );
    }
}
