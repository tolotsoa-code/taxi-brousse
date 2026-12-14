<?php

declare(strict_types=1);

namespace App\Utils;

use flight\database\SimplePdo;
use InvalidArgumentException;
use PDO;
use RuntimeException;

final class ReservationService
{
    /** @var SimplePdo */
    private $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    public function create(int $userId, string $departure, string $destination): void
    {
        $statement = $this->db->prepare(
            'SELECT departure.id AS departure_id, arrival.id AS arrival_id '
            . 'FROM city_routes AS route '
            . 'INNER JOIN cities AS departure ON departure.id = route.departure_city_id '
            . 'INNER JOIN cities AS arrival ON arrival.id = route.arrival_city_id '
            . 'WHERE departure.name = ? AND arrival.name = ?'
        );
        if ($statement === false) {
            throw new RuntimeException('Impossible de vérifier ce trajet.');
        }
        $statement->execute([trim($departure), trim($destination)]);
        $route = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($route)) {
            throw new InvalidArgumentException('Ce trajet n’est pas disponible.');
        }

        $insert = $this->db->prepare(
            'INSERT INTO reservations (user_id, departure_city_id, arrival_city_id) VALUES (?, ?, ?)'
        );
        if ($insert === false) {
            throw new RuntimeException('Impossible de préparer la réservation.');
        }
        $insert->execute([$userId, (int) $route['departure_id'], (int) $route['arrival_id']]);
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function all(): array
    {
        $statement = $this->db->prepare(
            'SELECT reservation.id, reservation.created_at, reservation.status, customer.full_name, customer.email, '
            . 'departure.name AS departure, arrival.name AS destination '
            . 'FROM reservations AS reservation '
            . 'INNER JOIN users AS customer ON customer.id = reservation.user_id '
            . 'INNER JOIN cities AS departure ON departure.id = reservation.departure_city_id '
            . 'INNER JOIN cities AS arrival ON arrival.id = reservation.arrival_city_id '
            . 'ORDER BY reservation.created_at DESC, reservation.id DESC'
        );
        if ($statement === false) {
            throw new RuntimeException('Impossible de préparer la liste des réservations.');
        }
        $statement->execute();
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        return is_array($rows) ? $rows : [];
    }

    public function validate(int $id): bool
    {
        $this->db->beginTransaction();
        try {
            $statement = $this->db->prepare(
                "UPDATE reservations SET status = 'validee' WHERE id = ? AND status = 'en_attente'"
            );
            if ($statement === false) {
                throw new RuntimeException('Impossible de préparer la validation de la réservation.');
            }
            $statement->execute([$id]);

            if ($statement->rowCount() > 0) {
                $details = $this->db->prepare(
                    'SELECT reservation.user_id, departure.name AS departure, arrival.name AS destination '
                    . 'FROM reservations AS reservation '
                    . 'INNER JOIN cities AS departure ON departure.id = reservation.departure_city_id '
                    . 'INNER JOIN cities AS arrival ON arrival.id = reservation.arrival_city_id '
                    . 'WHERE reservation.id = ?'
                );
                if ($details === false) {
                    throw new RuntimeException('Impossible de préparer la notification de réservation.');
                }
                $details->execute([$id]);
                $reservation = $details->fetch(PDO::FETCH_ASSOC);
                if (is_array($reservation)) {
                    $notification = $this->db->prepare(
                        'INSERT INTO notifications (user_id, reservation_id, message) VALUES (?, ?, ?)'
                    );
                    if ($notification === false) {
                        throw new RuntimeException('Impossible de préparer la notification de réservation.');
                    }
                    $message = 'Votre réservation du trajet ' . $reservation['departure'] . ' → '
                        . $reservation['destination'] . ' a été validée par l’administrateur.';
                    $notification->execute([(int) $reservation['user_id'], $id, $message]);
                }
                $this->db->commit();
                return true;
            }

            $lookup = $this->db->prepare('SELECT status FROM reservations WHERE id = ?');
            if ($lookup === false) {
                throw new RuntimeException('Impossible de vérifier la réservation.');
            }
            $lookup->execute([$id]);
            $alreadyValidated = $lookup->fetchColumn() === 'validee';
            $this->db->commit();

            return $alreadyValidated;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return array<int,array{id:int,message:string,created_at:string}>
     */
    public function notificationsForUser(int $userId): array
    {
        $statement = $this->db->prepare(
            'SELECT id, message, created_at FROM notifications WHERE user_id = ? '
            . 'ORDER BY created_at DESC, id DESC LIMIT 20'
        );
        if ($statement === false) {
            throw new RuntimeException('Impossible de préparer la liste des notifications.');
        }
        $statement->execute([$userId]);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static function (array $row): array {
            return [
                'id' => (int) $row['id'],
                'message' => (string) $row['message'],
                'created_at' => (string) $row['created_at'],
            ];
        }, is_array($rows) ? $rows : []);
    }

    public function delete(int $id): bool
    {
        $statement = $this->db->prepare('DELETE FROM reservations WHERE id = ?');
        if ($statement === false) {
            throw new RuntimeException('Impossible de préparer la suppression.');
        }
        $statement->execute([$id]);

        return $statement->rowCount() > 0;
    }
}
