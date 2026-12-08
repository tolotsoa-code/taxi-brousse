<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Utils\AuthService;
use App\Utils\Config;
use App\Utils\DatabaseFactory;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class AuthServiceTest extends TestCase
{
    /** @var string */
    private $dbPath;

    /** @var AuthService */
    private $auth;

    /** @var \flight\database\SimplePdo */
    private $db;

    protected function setUp(): void
    {
        $this->dbPath = sys_get_temp_dir() . '/auth_service_' . uniqid('', true) . '.sqlite';
        $config = new Config([
            'database' => [
                'driver' => 'sqlite',
                'file_path' => $this->dbPath,
            ],
        ]);
        $this->db = DatabaseFactory::create($config);
        $migration = file_get_contents(
            dirname(__DIR__, 2) . '/migrations/20261207184500_create_auth.sql'
        );
        if ($migration === false) {
            $this->fail('Authentication schema migration could not be read.');
        }
        $this->db->exec($migration);
        $this->auth = new AuthService($this->db);
    }

    protected function tearDown(): void
    {
        unset($this->db);
        if (is_file($this->dbPath)) {
            unlink($this->dbPath);
        }
    }

    public function testRegistrationHashesPasswordAndUsesTheLeastPrivilegedRole(): void
    {
        $password = str_repeat('a', 15);
        $id = $this->auth->register('Utilisateur Test', 'user@example.test', $password);
        $user = $this->auth->userByEmail('USER@example.test');

        $this->assertNotNull($user);
        $this->assertSame($id, (int) $user['id']);
        $this->assertSame('utilisateur', $user['role']);
        $this->assertNotSame($password, $user['password_hash']);
        $this->assertTrue(password_verify($password, (string) $user['password_hash']));
    }

    public function testRegistrationRejectsShortPasswordsAndDuplicateEmail(): void
    {
        try {
            $this->auth->register('Utilisateur Test', 'user@example.test', 'short');
            $this->fail('A short password should be rejected.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('15 caractères', $e->getMessage());
        }

        $this->auth->register('Utilisateur Test', 'user@example.test', str_repeat('a', 15));
        $this->expectException(InvalidArgumentException::class);
        $this->auth->register('Autre Utilisateur', 'USER@example.test', str_repeat('b', 15));
    }

    public function testProfileAndPasswordCanBeChangedWithCurrentPasswordCheck(): void
    {
        $oldPassword = str_repeat('a', 15);
        $newPassword = str_repeat('b', 15);
        $id = $this->auth->register('Utilisateur Test', 'user@example.test', $oldPassword);

        $this->auth->updateProfile($id, 'Nom Modifié', 'new@example.test');
        $this->auth->changePassword($id, $oldPassword, $newPassword);

        $user = $this->auth->userByEmail('new@example.test');
        $this->assertNotNull($user);
        $this->assertSame('Nom Modifié', $user['full_name']);
        $this->assertTrue(password_verify($newPassword, (string) $user['password_hash']));

        $this->expectException(InvalidArgumentException::class);
        $this->auth->changePassword($id, $oldPassword, str_repeat('c', 15));
    }

    public function testPasswordResetIsRateLimitedAndTokenIsSingleUse(): void
    {
        $password = str_repeat('a', 15);
        $this->auth->register('Utilisateur Test', 'user@example.test', $password);
        $reset = $this->auth->createPasswordReset('user@example.test');

        $this->assertNotNull($reset);
        $this->assertNull($this->auth->createPasswordReset('user@example.test'));
        $statement = $this->db->query('SELECT token_hash FROM password_resets');
        $this->assertNotFalse($statement);
        $this->assertSame(hash('sha256', $reset['token']), $statement->fetchColumn());

        $newPassword = str_repeat('b', 15);
        $this->auth->resetPassword($reset['token'], $newPassword);
        $user = $this->auth->userByEmail('user@example.test');
        $this->assertNotNull($user);
        $this->assertTrue(password_verify($newPassword, (string) $user['password_hash']));

        $this->expectException(InvalidArgumentException::class);
        $this->auth->resetPassword($reset['token'], str_repeat('c', 15));
    }

    public function testOnlyAdministratorsCanBeAssignedAndLastAdminIsProtected(): void
    {
        $adminId = $this->auth->register('Admin Test', 'admin@example.test', str_repeat('a', 15));
        $otherAdminId = $this->auth->register('Autre Admin', 'other@example.test', str_repeat('b', 15));
        $statement = $this->db->prepare('UPDATE users SET role = ? WHERE id IN (?, ?)');
        $this->assertNotFalse($statement);
        $statement->execute(['administrateur', $adminId, $otherAdminId]);

        $this->auth->updateUserRole($otherAdminId, 'utilisateur', true, $adminId);
        $otherAdmin = $this->auth->userById($otherAdminId);
        $this->assertNotNull($otherAdmin);
        $this->assertSame('utilisateur', $otherAdmin['role']);

        $this->expectException(InvalidArgumentException::class);
        $this->auth->updateUserRole($adminId, 'utilisateur', true, $otherAdminId);
    }
}
