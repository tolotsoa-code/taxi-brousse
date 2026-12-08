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
    public function cities(): array
    {
        $statement = $this->db->query('SELECT name FROM cities ORDER BY name');
        if ($statement === false) {
            throw new RuntimeException('Impossible de récupérer les villes.');
        }

        return array_map(
            static function ($city): string {
                return (string) $city;
            },
            $statement->fetchAll(PDO::FETCH_COLUMN)
        );
    }
}
