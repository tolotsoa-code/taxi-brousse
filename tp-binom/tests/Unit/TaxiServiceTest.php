<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Utils\Config;
use App\Utils\DatabaseFactory;
use App\Utils\TaxiService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class TaxiServiceTest extends TestCase
{
    /** @var string */
    private $dbPath;

    /** @var TaxiService */
    private $taxi;

    /** @var \flight\database\SimplePdo */
    private $db;

    protected function setUp(): void
    {
        $this->dbPath = sys_get_temp_dir() . '/taxi_service_' . uniqid('', true) . '.sqlite';
        $config = new Config([
            'database' => [
                'driver' => 'sqlite',
                'file_path' => $this->dbPath,
            ],
        ]);
        $this->db = DatabaseFactory::create($config);
        $migration = file_get_contents(
            dirname(__DIR__, 2) . '/migrations/20261207150000_create_taxi_brousse.sql'
        );
        if ($migration === false) {
            $this->fail('Taxi-brousse schema migration could not be read.');
        }
        $this->db->exec($migration);
        $this->taxi = new TaxiService($this->db);
    }

    protected function tearDown(): void
    {
        unset($this->db);
        if (is_file($this->dbPath)) {
            unlink($this->dbPath);
        }
    }

    public function testRegistrationHashesPasswordAndAssignsLeastPrivilegeRole(): void
    {
        $id = $this->taxi->register('Employé Test', 'agent@example.test', str_repeat('a', 15));
        $user = $this->taxi->userByEmail('agent@example.test');
        $this->assertNotNull($user);

        $this->assertSame($id, (int) $user['id']);
        $this->assertSame('utilisateur', $user['role']);
        $this->assertNotSame(str_repeat('a', 15), $user['password_hash']);
        $this->assertTrue(password_verify(str_repeat('a', 15), (string) $user['password_hash']));
    }

    public function testSqliteForeignKeyConstraintsAreEnabled(): void
    {
        $statement = $this->db->query('PRAGMA foreign_keys');
        $this->assertNotFalse($statement);
        $this->assertSame(1, (int) $statement->fetchColumn());
    }

    public function testRegistrationRejectsShortPasswords(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->taxi->register('Employé Test', 'agent@example.test', 'short');
    }

    public function testRegistrationRejectsDuplicateEmail(): void
    {
        $this->taxi->register('Employé Test', 'agent@example.test', str_repeat('a', 15));
        $this->expectException(InvalidArgumentException::class);
        $this->taxi->register('Autre Employé', 'agent@example.test', str_repeat('b', 15));
    }

    public function testReservationCannotExceedVehicleSeatCapacity(): void
    {
        $userId = $this->taxi->register('Agent Réservation', 'agent@example.test', str_repeat('b', 15));
        $this->taxi->saveResource('reservations', [
            'customer_id' => 1,
            'trip_id' => 1,
            'quantity' => 15,
            'status' => 'confirmee',
        ], $userId);

        $this->expectException(InvalidArgumentException::class);
        $this->taxi->saveResource('reservations', [
            'customer_id' => 2,
            'trip_id' => 1,
            'quantity' => 1,
            'status' => 'confirmee',
        ], $userId);
    }

    public function testSearchUsesServerSideFilteringAndSoftDeleteCanBeRestored(): void
    {
        $userId = $this->taxi->register('Gestionnaire Test', 'manager@example.test', str_repeat('c', 15));
        $listing = $this->taxi->listResource('passagers', ['q' => 'Mamy']);
        $this->assertSame(1, $listing['total']);
        $this->assertSame('Mamy', $listing['rows'][0]['first_name']);

        $this->taxi->deleteResource('passagers', 1, $userId);
        $this->assertSame(1, $this->taxi->listResource('passagers')['total']);
        $this->assertSame(1, $this->taxi->listResource('passagers', [], true)['total']);
        $this->taxi->restoreResource('passagers', 1, $userId);
        $this->assertSame(2, $this->taxi->listResource('passagers')['total']);
    }

    public function testPaginationBoundsResultsAndFallsBackFromInvalidSort(): void
    {
        $statement = $this->db->prepare(
            'INSERT INTO customers (first_name, last_name, phone) VALUES (?, ?, ?)'
        );
        $this->assertNotFalse($statement);
        for ($index = 1; $index <= 16; $index++) {
            $statement->execute(['Passager', 'Test ' . $index, '034000' . str_pad((string) $index, 4, '0', STR_PAD_LEFT)]);
        }

        $firstPage = $this->taxi->listResource('passagers', ['page' => 1]);
        $secondPage = $this->taxi->listResource('passagers', [
            'page' => 2,
            'sort' => 'last_name; DROP TABLE customers',
        ]);

        $this->assertSame(18, $firstPage['total']);
        $this->assertCount(15, $firstPage['rows']);
        $this->assertCount(3, $secondPage['rows']);
        $this->assertSame(2, $secondPage['page']);
        $this->assertSame(2, $secondPage['pages']);
        $this->assertSame('created', $secondPage['sort']);
    }

    public function testEmployeesCanOnlySeeTheirOwnReservations(): void
    {
        $ownerId = $this->taxi->register('Agent Réservation', 'owner@example.test', str_repeat('a', 15));
        $otherId = $this->taxi->register('Autre Agent', 'other@example.test', str_repeat('b', 15));
        $reservationId = $this->taxi->saveResource('reservations', [
            'customer_id' => 1,
            'trip_id' => 1,
            'quantity' => 1,
            'status' => 'confirmee',
        ], $ownerId);

        $this->assertNotNull($this->taxi->resource('reservations', $reservationId, false, $ownerId));
        $this->assertNull($this->taxi->resource('reservations', $reservationId, false, $otherId));
        $this->assertSame(0, $this->taxi->listResource('reservations', [], false, $otherId)['total']);
    }

    public function testPasswordResetTokenIsSingleUseAndStoredAsHash(): void
    {
        $this->taxi->register('Agent Test', 'agent@example.test', str_repeat('d', 15));
        $reset = $this->taxi->createPasswordReset('agent@example.test');
        $this->assertNotNull($reset);
        $this->assertNull($this->taxi->createPasswordReset('agent@example.test'));
        $statement = $this->db->query('SELECT token_hash FROM password_resets');
        $this->assertNotFalse($statement);
        $stored = $statement->fetchColumn();
        $this->assertSame(hash('sha256', $reset['token']), $stored);
        $countStatement = $this->db->query('SELECT COUNT(*) FROM password_resets');
        $this->assertNotFalse($countStatement);
        $this->assertSame(1, (int) $countStatement->fetchColumn());

        $this->taxi->resetPassword($reset['token'], str_repeat('e', 15));
        $user = $this->taxi->userByEmail('agent@example.test');
        $this->assertNotNull($user);
        $this->assertTrue(password_verify(str_repeat('e', 15), (string) $user['password_hash']));

        $this->expectException(InvalidArgumentException::class);
        $this->taxi->resetPassword($reset['token'], str_repeat('f', 15));
    }
}
