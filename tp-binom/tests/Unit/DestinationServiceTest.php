<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Utils\Config;
use App\Utils\DatabaseFactory;
use App\Utils\DestinationService;
use PHPUnit\Framework\TestCase;

class DestinationServiceTest extends TestCase
{
    public function testDeparturesAndArrivalsComeFromRelationalCityRoutes(): void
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
        $routesMigration = file_get_contents(
            dirname(__DIR__, 2) . '/migrations/20261209100000_create_city_routes.sql'
        );
        if ($routesMigration === false) {
            $this->fail('City routes migration could not be read.');
        }
        $db->exec($routesMigration);
        $detailsMigration = file_get_contents(
            dirname(__DIR__, 2) . '/migrations/20261209110000_add_city_route_details.sql'
        );
        if ($detailsMigration === false) {
            $this->fail('City route details migration could not be read.');
        }
        $db->exec($detailsMigration);
        $catalogMigration = file_get_contents(
            dirname(__DIR__, 2) . '/migrations/20261209120000_complete_antananarivo_route_catalog.sql'
        );
        if ($catalogMigration === false) {
            $this->fail('Route catalog migration could not be read.');
        }
        $db->exec($catalogMigration);
        $statement = $db->prepare(
            'INSERT INTO city_routes (departure_city_id, arrival_city_id) '
            . 'SELECT departure.id, arrival.id FROM cities AS departure '
            . 'JOIN cities AS arrival ON departure.name = ? AND arrival.name = ?'
        );
        $this->assertNotFalse($statement);
        foreach ([
            ['Antsirabe', 'Mahajanga'],
        ] as $route) {
            $statement->execute($route);
        }

        $service = new DestinationService($db);
        $this->assertSame(['Antananarivo', 'Antsirabe'], $service->departures());

        $routes = $service->routesFor('Antananarivo');
        $this->assertSame(
            ['Ambatolampy', 'Ambohimandroso', 'Ambositra', 'Antanifotsy', 'Antsirabe', 'Mahajanga', 'Toamasina'],
            array_column($routes, 'destination')
        );
        $antsirabe = array_values(array_filter($routes, static function (array $route): bool {
            return $route['destination'] === 'Antsirabe';
        }))[0];
        $this->assertGreaterThan(0, $antsirabe['destination_id']);
        $this->assertSame(25000, $antsirabe['price_ariary']);
        $this->assertSame(240, $antsirabe['duration_minutes']);
        $this->assertSame('4 h', $antsirabe['duration_label']);
        $this->assertSame(169, $antsirabe['distance_km']);
        $this->assertSame('Liaison régionale', $antsirabe['service_type']);
        $this->assertNull($antsirabe['next_departure']);
        $this->assertSame(
            $antsirabe,
            $service->routeFor('Antananarivo', $antsirabe['destination_id'])
        );
        $this->assertNull($service->routeFor('Fianarantsoa', $antsirabe['destination_id']));
        $this->assertSame(
            ['Mahajanga'],
            array_column($service->routesFor('Antsirabe'), 'destination')
        );
        $this->assertSame([], $service->routesFor('Fianarantsoa'));
    }
}
