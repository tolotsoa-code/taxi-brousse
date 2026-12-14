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
        $verificationMigration = file_get_contents(
            dirname(__DIR__, 2) . '/migrations/20261211160000_add_email_verification.sql'
        );
        if ($verificationMigration === false) {
            $this->fail('Email verification migration could not be read.');
        }
        foreach (explode(';', $verificationMigration) as $statement) {
            if (trim($statement) !== '') {
                $this->db->exec($statement);
            }
        }
        $this->auth = new AuthService($this->db);
    }

    protected function tearDown(): void
    {
        unset($this->db);
        if (is_file($this->dbPath)) {
            unlink($this->dbPath);
        }
    }

    public function testRegistrationCreatesVerifiedAccountAndHashesPassword(): void
    {
        $password = str_repeat('a', 15);
        $id = $this->auth->register('Utilisateur Test', 'user@example.test', $password);
        $user = $this->auth->userByEmail('USER@example.test');

        $this->assertNotNull($user);
        $this->assertSame($id, (int) $user['id']);
        $this->assertSame('utilisateur', $user['role']);
        $this->assertNotNull($user['email_verified_at']);
        $this->assertNull($user['pending_email']);
        $this->assertNotSame($password, $user['password_hash']);
        $this->assertTrue(password_verify($password, (string) $user['password_hash']));
    }

    public function testEmailChangeVerificationTokenIsSingleUse(): void
    {
        $id = $this->auth->register('Utilisateur Test', 'user@example.test', str_repeat('a', 15));
        $verification = $this->auth->updateProfile($id, 'Utilisateur Test', 'new@example.test');

        $this->assertNotNull($verification);
        $this->assertSame('new@example.test', $verification['email']);
        $this->assertTrue($this->auth->isEmailVerificationTokenValid($verification['token']));
        $this->assertNull($this->auth->createEmailVerificationForEmail('user@example.test'));
        $statement = $this->db->query('SELECT token_hash FROM email_verifications WHERE user_id = ' . $id);
        $this->assertNotFalse($statement);
        $this->assertSame(hash('sha256', $verification['token']), $statement->fetchColumn());

        $this->auth->verifyEmail($verification['token']);
        $user = $this->auth->userById($id);
        $this->assertNotNull($user);
        $this->assertSame('new@example.test', $user['email']);
        $this->assertNotNull($user['email_verified_at']);
        $this->assertNull($user['pending_email']);
        $this->assertFalse($this->auth->isEmailVerificationTokenValid($verification['token']));

        $this->expectException(InvalidArgumentException::class);
        $this->auth->verifyEmail($verification['token']);
    }

    public function testMigrationActivatesExistingUnverifiedRegistrations(): void
    {
        $this->db->exec(
            "INSERT INTO users (full_name, email, pending_email, password_hash) "
            . "VALUES ('Ancien compte', 'old@example.test', 'old@example.test', 'hash')"
        );
        $migration = file_get_contents(
            dirname(__DIR__, 2) . '/migrations/20261214120000_allow_immediate_login.sql'
        );
        if ($migration === false) {
            $this->fail('Immediate login migration could not be read.');
        }
        $this->db->exec($migration);

        $user = $this->auth->userByEmail('old@example.test');
        $this->assertNotNull($user);
        $this->assertNotNull($user['email_verified_at']);
        $this->assertNull($user['pending_email']);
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

        $verification = $this->auth->updateProfile($id, 'Nom Modifié', 'new@example.test');
        $this->assertNotNull($verification);
        $oldAddress = $this->auth->userByEmail('user@example.test');
        $this->assertNotNull($oldAddress);
        $this->assertSame('new@example.test', $oldAddress['pending_email']);
        $this->assertNull($this->auth->userByEmail('new@example.test'));
        $this->auth->verifyEmail($verification['token']);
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

    public function testClientsCanBeListedInPagesWithoutPasswordHashes(): void
    {
        $this->auth->register('Alice Client', 'alice@example.test', str_repeat('a', 15));
        $this->auth->register('Bob Client', 'bob@example.test', str_repeat('b', 15));
        $this->auth->register('Charlie Client', 'charlie@example.test', str_repeat('c', 15));
        $managerId = $this->auth->register('Gestionnaire', 'manager@example.test', str_repeat('d', 15));
        $this->auth->updateUserRole($managerId, 'gestionnaire', true);

        $firstPage = $this->auth->clientsPaginated(1, 2);
        $secondPage = $this->auth->clientsPaginated(2, 2);
        $lastPage = $this->auth->clientsPaginated(99, 2);

        $this->assertSame(3, $firstPage['total']);
        $this->assertSame(2, $firstPage['total_pages']);
        $this->assertSame(1, $firstPage['page']);
        $this->assertSame('Alice Client', $firstPage['items'][0]['full_name']);
        $this->assertCount(2, $firstPage['items']);
        $this->assertSame(2, $secondPage['page']);
        $this->assertCount(1, $secondPage['items']);
        $this->assertSame(2, $lastPage['page']);
        $this->assertArrayNotHasKey('password_hash', $firstPage['items'][0]);
        $this->assertNull($this->auth->clientById($managerId));
    }

    public function testClientCanBeCreatedUpdatedAndDeletedWithValidation(): void
    {
        $password = str_repeat('a', 15);
        $clientId = $this->auth->createClient('Client Test', 'client@example.test', $password);
        $client = $this->auth->clientById($clientId);

        $this->assertNotNull($client);
        $this->assertSame('utilisateur', $client['role']);
        $this->assertArrayNotHasKey('password_hash', $client);
        $this->assertTrue(password_verify($password, $this->fetchPasswordHash($clientId)));

        $this->auth->createClient('Autre Client', 'other@example.test', $password);
        $verification = $this->auth->updateClient($clientId, 'Nom Client Modifié', 'updated@example.test');
        $this->assertNotNull($verification);
        $clientBeforeVerification = $this->auth->clientById($clientId);
        $this->assertNotNull($clientBeforeVerification);
        $this->assertSame('client@example.test', $clientBeforeVerification['email']);
        $this->auth->verifyEmail($verification['token']);
        $updated = $this->auth->clientById($clientId);
        $this->assertNotNull($updated);
        $this->assertSame('Nom Client Modifié', $updated['full_name']);
        $this->assertSame('updated@example.test', $updated['email']);

        try {
            $this->auth->updateClient($clientId, 'Nom Valide', 'other@example.test');
            $this->fail('A duplicate email address should be rejected.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('déjà utilisée', $e->getMessage());
        }

        $this->assertTrue($this->auth->deleteClient($clientId));
        $this->assertNull($this->auth->clientById($clientId));
        $this->assertFalse($this->auth->deleteClient($clientId));
    }

    private function fetchPasswordHash(int $id): string
    {
        $statement = $this->db->prepare('SELECT password_hash FROM users WHERE id = ?');
        $this->assertNotFalse($statement);
        $statement->execute([$id]);

        return (string) $statement->fetchColumn();
    }
}
