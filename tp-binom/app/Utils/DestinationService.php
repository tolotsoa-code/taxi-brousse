<?php

declare(strict_types=1);

namespace App\Utils;

use flight\database\SimplePdo;
use PDO;
use RuntimeException;

final class DestinationService
{
    /** @var SimplePdo */
    private $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /**
     * @return array<int,string>
     */
    public function departures(): array
    {
        return $this->fetchNames(
            'SELECT DISTINCT departure.name '
            . 'FROM city_routes AS route '
            . 'INNER JOIN cities AS departure ON departure.id = route.departure_city_id '
            . 'ORDER BY departure.name'
        );
    }

    /**
     * @return array<int,array{destination_id:int,destination:string,price_ariary:int|null,duration_minutes:int|null,duration_label:string,distance_km:int|null,service_type:string,next_departure:string|null}>
     */
    public function routesFor(string $departure): array
    {
        $statement = $this->db->prepare(
            'SELECT arrival.id AS destination_id, arrival.name AS destination, route.price_ariary, route.duration_minutes, '
            . 'route.distance_km, route.service_type '
            . 'FROM city_routes AS route '
            . 'INNER JOIN cities AS departure ON departure.id = route.departure_city_id '
            . 'INNER JOIN cities AS arrival ON arrival.id = route.arrival_city_id '
            . 'WHERE LOWER(departure.name) = LOWER(?) '
            . 'ORDER BY arrival.name'
        );
        if ($statement === false) {
            throw new RuntimeException('Impossible de préparer la récupération des trajets.');
        }
        $statement->execute([$departure]);
        $routes = $statement->fetchAll(PDO::FETCH_ASSOC);
        $nextDepartures = $this->nextDeparturesAvailable() ? $this->nextDeparturesFor($departure) : [];

        foreach ($routes as &$route) {
            $route['destination_id'] = (int) $route['destination_id'];
            $destination = strtolower((string) $route['destination']);
            $route['price_ariary'] = $route['price_ariary'] === null
                ? null
                : (int) $route['price_ariary'];
            $route['duration_minutes'] = $route['duration_minutes'] === null
                ? null
                : (int) $route['duration_minutes'];
            $duration = $route['duration_minutes'];
            $route['duration_label'] = $duration === null
                ? ''
                : intdiv($duration, 60) . ' h'
                    . ($duration % 60 > 0 ? ' ' . ($duration % 60) . ' min' : '');
            $route['distance_km'] = $route['distance_km'] === null
                ? null
                : (int) $route['distance_km'];
            $route['service_type'] = (string) $route['service_type'];
            $route['next_departure'] = $nextDepartures[$destination] ?? null;
        }
        unset($route);

        return $routes;
    }

    /**
     * @return array{destination_id:int,destination:string,price_ariary:int|null,duration_minutes:int|null,duration_label:string,distance_km:int|null,service_type:string,next_departure:string|null}|null
     */
    public function routeFor(string $departure, int $destinationId): ?array
    {
        foreach ($this->routesFor($departure) as $route) {
            if ($route['destination_id'] === $destinationId) {
                return $route;
            }
        }

        return null;
    }

    /**
     * @return array<string,string>
     */
    private function nextDeparturesFor(string $departure): array
    {
        $statement = $this->db->prepare(
            'SELECT LOWER(TRIM(product.destination_city)) AS destination, '
            . 'MIN(trip.departure_at) AS next_departure '
            . 'FROM products AS product '
            . 'INNER JOIN trips AS trip ON trip.product_id = product.id '
            . 'WHERE LOWER(TRIM(product.origin_city)) = LOWER(?) '
            . "AND product.active = 1 AND product.deleted_at IS NULL "
            . "AND trip.status = 'programme' AND trip.deleted_at IS NULL "
            . 'AND trip.departure_at >= CURRENT_TIMESTAMP '
            . 'GROUP BY LOWER(TRIM(product.destination_city))'
        );
        if ($statement === false) {
            throw new RuntimeException('Impossible de préparer la récupération des horaires.');
        }
        $statement->execute([$departure]);
        $departures = $statement->fetchAll(PDO::FETCH_KEY_PAIR);

        $result = [];
        foreach ($departures as $destination => $date) {
            if (is_string($destination) && is_string($date)) {
                $result[$destination] = $date;
            }
        }

        return $result;
    }

    private function nextDeparturesAvailable(): bool
    {
        $driver = (string) $this->db->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $statement = $this->db->prepare(
                "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name IN ('products', 'trips')"
            );
        } elseif ($driver === 'mysql') {
            $statement = $this->db->prepare(
                'SELECT COUNT(*) FROM information_schema.tables '
                . 'WHERE table_schema = DATABASE() AND table_name IN (?, ?)'
            );
        } else {
            return false;
        }
        if ($statement === false) {
            throw new RuntimeException('Impossible de vérifier les tables des horaires.');
        }
        if ($driver === 'mysql') {
            $statement->execute(['products', 'trips']);
        } else {
            $statement->execute();
        }

        return (int) $statement->fetchColumn() === 2;
    }

    /**
     * @param array<int,mixed> $params
     * @return array<int,string>
     */
    private function fetchNames(string $sql, array $params = []): array
    {
        $statement = $this->db->prepare($sql);
        if ($statement === false) {
            throw new RuntimeException('Impossible de préparer la récupération des villes.');
        }
        $statement->execute($params);

        return array_map(
            static function ($city): string {
                return (string) $city;
            },
            $statement->fetchAll(PDO::FETCH_COLUMN)
        );
    }
}
