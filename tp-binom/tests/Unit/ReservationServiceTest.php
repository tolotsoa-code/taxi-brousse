<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Utils\Config;
use App\Utils\DatabaseFactory;
use App\Utils\ReservationService;
use PHPUnit\Framework\TestCase;

class ReservationServiceTest extends TestCase
{
    public function testNewReservationsWaitForAdminValidation(): void
    {
        $db = DatabaseFactory::create(new Config([
            'database' => [
                'driver' => 'sqlite',
                'file_path' => ':memory:',
            ],
        ]));
        $schema = file_get_contents(dirname(__DIR__, 2) . '/schema.sql');
        $seed = file_get_contents(dirname(__DIR__, 2) . '/seed.sql');
        if ($schema === false || $seed === false) {
            $this->fail('SQLite schema or seed could not be read.');
        }
        $db->exec($schema);
        $db->exec($seed);

        $user = $db->prepare(
            'INSERT INTO users (full_name, email, password_hash) VALUES (?, ?, ?)'
        );
        $this->assertNotFalse($user);
        $user->execute(['Client Test', 'client@example.test', password_hash('long-test-password', PASSWORD_DEFAULT)]);
        $userId = (int) $db->lastInsertId();

        $service = new ReservationService($db);
        $service->create($userId, 'Antananarivo', 'Antsirabe');
        $reservations = $service->all();
        $this->assertCount(1, $reservations);
        $this->assertSame('en_attente', $reservations[0]['status']);

        $reservationId = (int) $reservations[0]['id'];
        $this->assertTrue($service->validate($reservationId));
        $this->assertTrue($service->validate($reservationId));
        $this->assertFalse($service->validate($reservationId + 100));
        $this->assertSame('validee', $service->all()[0]['status']);
        $notifications = $service->notificationsForUser($userId);
        $this->assertCount(1, $notifications);
        $this->assertSame(
            'Votre réservation du trajet Antananarivo → Antsirabe a été validée par l’administrateur.',
            $notifications[0]['message']
        );
    }
}
