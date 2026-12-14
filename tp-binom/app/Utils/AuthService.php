<?php

declare(strict_types=1);

namespace App\Utils;

use DateTimeImmutable;
use flight\database\SimplePdo;
use InvalidArgumentException;
use PDO;
use PDOStatement;
use RuntimeException;

final class AuthService
{
    /** @var SimplePdo */
    private $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function userByEmail(string $email): ?array
    {
        return $this->one(
            'SELECT id, full_name, email, email_verified_at, pending_email, password_hash, role, is_active '
            . 'FROM users WHERE email = ?',
            [strtolower(trim($email))]
        );
    }

    /**
     * @return array<string,mixed>|null
     */
    public function userById(int $id): ?array
    {
        return $this->one(
            'SELECT id, full_name, email, email_verified_at, pending_email, role, is_active FROM users WHERE id = ?',
            [$id]
        );
    }

    public function register(string $name, string $email, string $password): int
    {
        $name = trim($name);
        $email = strtolower(trim($email));

        if (mb_strlen($name) < 2 || mb_strlen($name) > 160) {
            throw new InvalidArgumentException('Le nom doit contenir entre 2 et 160 caractères.');
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Adresse e-mail invalide.');
        }
        $this->validatePassword($password);
        if ($this->one('SELECT id FROM users WHERE email = ? OR pending_email = ?', [$email, $email]) !== null) {
            throw new InvalidArgumentException('Cette adresse e-mail est déjà utilisée.');
        }

        $this->run(
            'INSERT INTO users (full_name, email, password_hash, role, email_verified_at) '
            . "VALUES (?, ?, ?, 'utilisateur', CURRENT_TIMESTAMP)",
            [$name, $email, password_hash($password, PASSWORD_DEFAULT)]
        );
        return (int) $this->db->lastInsertId();
    }

    /**
     * @return array{email:string,token:string}|null Verification mail data when an address is pending
     */
    public function updateProfile(int $id, string $name, string $email): ?array
    {
        $name = trim($name);
        $email = strtolower(trim($email));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 160) {
            throw new InvalidArgumentException('Le nom doit contenir entre 2 et 160 caractères.');
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Adresse e-mail invalide.');
        }
        $user = $this->one('SELECT email, pending_email FROM users WHERE id = ?', [$id]);
        if ($user === null) {
            throw new InvalidArgumentException('Compte introuvable.');
        }

        $currentEmail = (string) $user['email'];
        $pendingEmail = $user['pending_email'] === null ? null : (string) $user['pending_email'];
        if ($email !== $currentEmail && $email !== $pendingEmail
            && $this->one(
                'SELECT id FROM users WHERE id != ? AND (email = ? OR pending_email = ?)',
                [$id, $email, $email]
            ) !== null) {
            throw new InvalidArgumentException('Cette adresse e-mail est déjà utilisée.');
        }

        if ($email === $currentEmail && $pendingEmail !== null) {
            $this->run(
                'UPDATE users SET full_name = ?, pending_email = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ?',
                [$name, $id]
            );
            $this->run(
                'UPDATE email_verifications SET used_at = CURRENT_TIMESTAMP '
                . 'WHERE user_id = ? AND used_at IS NULL',
                [$id]
            );
            return null;
        }

        if ($email !== $currentEmail && $email !== $pendingEmail) {
            $this->run(
                'UPDATE users SET full_name = ?, pending_email = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?',
                [$name, $email, $id]
            );
            $this->run(
                'UPDATE email_verifications SET used_at = CURRENT_TIMESTAMP '
                . 'WHERE user_id = ? AND used_at IS NULL',
                [$id]
            );
        } else {
            $this->run(
                'UPDATE users SET full_name = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?',
                [$name, $id]
            );
        }

        return $email !== $currentEmail || $pendingEmail !== null
            ? $this->createEmailVerification($id)
            : null;
    }

    /**
     * @return array{email:string,token:string}|null
     */
    public function createEmailVerification(int $userId): ?array
    {
        $user = $this->one(
            'SELECT id, email, email_verified_at, pending_email, is_active FROM users WHERE id = ?',
            [$userId]
        );
        if ($user === null || (int) $user['is_active'] !== 1) {
            return null;
        }

        $targetEmail = $user['pending_email'] !== null
            ? (string) $user['pending_email']
            : ((($user['email_verified_at'] ?? null) === null) ? (string) $user['email'] : '');
        if ($targetEmail === '') {
            return null;
        }

        $driver = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME);
        $recentSql = $driver === 'mysql'
            ? 'SELECT id FROM email_verifications '
                . 'WHERE user_id = ? AND created_at >= DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 1 MINUTE)'
            : "SELECT id FROM email_verifications WHERE user_id = ? AND created_at >= datetime('now', '-1 minute')";
        if ($this->one($recentSql, [$userId]) !== null) {
            return null;
        }

        $token = bin2hex(random_bytes(32));
        $expiresExpression = $driver === 'mysql'
            ? 'DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 60 MINUTE)'
            : "datetime('now', '+60 minutes')";
        $this->run('DELETE FROM email_verifications WHERE user_id = ?', [$userId]);
        $this->run(
            'INSERT INTO email_verifications (user_id, token_hash, expires_at) '
            . 'VALUES (?, ?, ' . $expiresExpression . ')',
            [$userId, hash('sha256', $token)]
        );

        return ['email' => $targetEmail, 'token' => $token];
    }

    /**
     * @return array{email:string,token:string}|null
     */
    public function createEmailVerificationForEmail(string $email): ?array
    {
        $user = $this->one(
            'SELECT id FROM users WHERE email = ? AND is_active = 1 '
            . 'AND (email_verified_at IS NULL OR pending_email IS NOT NULL)',
            [strtolower(trim($email))]
        );

        return $user === null ? null : $this->createEmailVerification((int) $user['id']);
    }

    public function isEmailVerificationTokenValid(string $token): bool
    {
        return $this->one(
            'SELECT email_verifications.id FROM email_verifications '
            . 'JOIN users ON users.id = email_verifications.user_id '
            . 'WHERE email_verifications.token_hash = ? AND email_verifications.used_at IS NULL '
            . 'AND email_verifications.expires_at > CURRENT_TIMESTAMP '
            . 'AND users.pending_email IS NOT NULL AND users.is_active = 1',
            [hash('sha256', $token)]
        ) !== null;
    }

    public function verifyEmail(string $token): void
    {
        $this->db->beginTransaction();
        try {
            $verificationSql = 'SELECT email_verifications.id, email_verifications.user_id, users.pending_email '
                . 'FROM email_verifications JOIN users ON users.id = email_verifications.user_id '
                . 'WHERE email_verifications.token_hash = ? AND email_verifications.used_at IS NULL '
                . 'AND email_verifications.expires_at > CURRENT_TIMESTAMP '
                . 'AND users.pending_email IS NOT NULL AND users.is_active = 1';
            if ($this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
                $verificationSql .= ' FOR UPDATE';
            }
            $verification = $this->one($verificationSql, [hash('sha256', $token)]);
            if ($verification === null) {
                throw new InvalidArgumentException('Ce lien de vérification est invalide ou expiré.');
            }

            $this->run(
                'UPDATE users SET email = pending_email, pending_email = NULL, '
                . 'email_verified_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = ?',
                [(int) $verification['user_id']]
            );
            $this->run(
                'UPDATE email_verifications SET used_at = CURRENT_TIMESTAMP '
                . 'WHERE user_id = ? AND used_at IS NULL',
                [(int) $verification['user_id']]
            );
            $this->db->commit();
        } catch (\PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw new InvalidArgumentException('Cette adresse e-mail ne peut plus être confirmée.', 0, $e);
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function changePassword(int $id, string $current, string $new): void
    {
        $row = $this->one('SELECT password_hash FROM users WHERE id = ?', [$id]);
        if ($row === null || !password_verify($current, (string) $row['password_hash'])) {
            throw new InvalidArgumentException('Le mot de passe actuel est incorrect.');
        }
        $this->validatePassword($new);
        $this->run(
            'UPDATE users SET password_hash = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?',
            [password_hash($new, PASSWORD_DEFAULT), $id]
        );
        $this->run('DELETE FROM password_resets WHERE user_id = ?', [$id]);
    }

    /**
     * @return array{email:string,token:string}|null
     */
    public function createPasswordReset(string $email): ?array
    {
        $user = $this->one('SELECT id, email FROM users WHERE email = ? AND is_active = 1', [
            strtolower(trim($email)),
        ]);
        if ($user === null) {
            return null;
        }
        $recentResetSql = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? 'SELECT id FROM password_resets '
                . 'WHERE user_id = ? AND created_at >= DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 1 MINUTE)'
            : "SELECT id FROM password_resets WHERE user_id = ? AND created_at >= datetime('now', '-1 minute')";
        if ($this->one($recentResetSql, [(int) $user['id']]) !== null) {
            return null;
        }

        $token = bin2hex(random_bytes(32));
        $expires = (new DateTimeImmutable('+60 minutes'))->format('Y-m-d H:i:s');
        $this->run('DELETE FROM password_resets WHERE user_id = ?', [(int) $user['id']]);
        $this->run(
            'INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, ?)',
            [(int) $user['id'], hash('sha256', $token), $expires]
        );

        return ['email' => (string) $user['email'], 'token' => $token];
    }

    public function resetPassword(string $token, string $password): void
    {
        $this->validatePassword($password);
        $this->db->beginTransaction();
        try {
            $resetSql = 'SELECT id, user_id FROM password_resets '
                . 'WHERE token_hash = ? AND used_at IS NULL AND expires_at > CURRENT_TIMESTAMP';
            if ($this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
                $resetSql .= ' FOR UPDATE';
            }
            $reset = $this->one($resetSql, [hash('sha256', $token)]);
            if ($reset === null) {
                throw new InvalidArgumentException('Ce lien de réinitialisation est invalide ou expiré.');
            }
            $this->run(
                'UPDATE users SET password_hash = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?',
                [password_hash($password, PASSWORD_DEFAULT), (int) $reset['user_id']]
            );
            $this->run(
                'UPDATE password_resets SET used_at = CURRENT_TIMESTAMP WHERE id = ? AND used_at IS NULL',
                [(int) $reset['id']]
            );
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function users(): array
    {
        return $this->all(
            'SELECT id, full_name, email, role, is_active, created_at FROM users ORDER BY full_name'
        );
    }

    /**
     * Return one page of accounts, without exposing password fields.
     *
     * @return array{items:array<int,array<string,mixed>>,page:int,per_page:int,total:int,total_pages:int}
     */
    public function clientsPaginated(int $page, int $perPage = 10): array
    {
        $perPage = max(1, min(100, $perPage));
        $countStatement = $this->db->query("SELECT COUNT(*) FROM users WHERE role = 'utilisateur'");
        if ($countStatement === false) {
            throw new RuntimeException('Impossible de compter les clients.');
        }
        $total = (int) $countStatement->fetchColumn();
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $totalPages);
        $offset = ($page - 1) * $perPage;

        $statement = $this->db->prepare(
            'SELECT id, full_name, email, email_verified_at, pending_email, role, is_active, created_at '
            . "FROM users WHERE role = 'utilisateur' ORDER BY full_name, id LIMIT ? OFFSET ?"
        );
        if ($statement === false) {
            throw new RuntimeException('Impossible de préparer la liste des clients.');
        }
        $statement->bindValue(1, $perPage, PDO::PARAM_INT);
        $statement->bindValue(2, $offset, PDO::PARAM_INT);
        $statement->execute();
        $items = $statement->fetchAll(PDO::FETCH_ASSOC);

        return [
            'items' => is_array($items) ? $items : [],
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'total_pages' => $totalPages,
        ];
    }

    /**
     * @return array<string,mixed>|null
     */
    public function clientById(int $id): ?array
    {
        return $this->one(
            "SELECT id, full_name, email, email_verified_at, pending_email, role, is_active, created_at "
            . "FROM users WHERE id = ? AND role = 'utilisateur'",
            [$id]
        );
    }

    public function createClient(string $name, string $email, string $password): int
    {
        // Registration already validates and hashes the password and assigns the least-privileged role.
        return $this->register($name, $email, $password);
    }

    /**
     * @return array{email:string,token:string}|null
     */
    public function updateClient(int $id, string $name, string $email): ?array
    {
        if ($this->clientById($id) === null) {
            throw new InvalidArgumentException('Client introuvable.');
        }
        return $this->updateProfile($id, $name, $email);
    }

    public function deleteClient(int $id): bool
    {
        $statement = $this->run(
            "DELETE FROM users WHERE id = ? AND role = 'utilisateur'",
            [$id]
        );

        return $statement->rowCount() > 0;
    }

    public function updateUserRole(int $targetId, string $role, bool $active, int $actorId = 0): void
    {
        if (!in_array($role, ['utilisateur', 'gestionnaire', 'administrateur'], true)) {
            throw new InvalidArgumentException('Rôle invalide.');
        }
        if ($actorId > 0 && $targetId === $actorId && (!$active || $role !== 'administrateur')) {
            throw new InvalidArgumentException('Vous ne pouvez pas retirer vos propres droits administrateur.');
        }
        $target = $this->one('SELECT role, is_active FROM users WHERE id = ?', [$targetId]);
        if ($target === null) {
            throw new InvalidArgumentException('Compte introuvable.');
        }
        if ($target['role'] === 'administrateur' && (int) $target['is_active'] === 1
            && (!$active || $role !== 'administrateur')) {
            $admins = (int) ($this->one(
                "SELECT COUNT(*) AS n FROM users WHERE role = 'administrateur' AND is_active = 1"
            )['n'] ?? 0);
            if ($admins <= 1) {
                throw new InvalidArgumentException('Il faut conserver au moins un administrateur actif.');
            }
        }
        $this->run(
            'UPDATE users SET role = ?, is_active = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?',
            [$role, $active ? 1 : 0, $targetId]
        );
    }

    private function validatePassword(string $password): void
    {
        if (strlen($password) < 15) {
            throw new InvalidArgumentException('Le mot de passe doit contenir au moins 15 caractères.');
        }
    }

    /**
     * @param array<int,mixed> $params
     * @return array<string,mixed>|null
     */
    private function one(string $sql, array $params = []): ?array
    {
        $row = $this->run($sql, $params)->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * @param array<int,mixed> $params
     * @return array<int,array<string,mixed>>
     */
    private function all(string $sql, array $params = []): array
    {
        $rows = $this->run($sql, $params)->fetchAll(PDO::FETCH_ASSOC);
        return is_array($rows) ? $rows : [];
    }

    /**
     * @param array<int,mixed> $params
     */
    private function run(string $sql, array $params = []): PDOStatement
    {
        $statement = $this->db->prepare($sql);
        if ($statement === false) {
            throw new RuntimeException('Impossible de préparer la requête SQL.');
        }
        $statement->execute($params);
        return $statement;
    }
}
