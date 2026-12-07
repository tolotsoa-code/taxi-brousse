<?php

declare(strict_types=1);

namespace App\Utils;

use DateTimeImmutable;
use flight\database\SimplePdo;
use InvalidArgumentException;
use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;

/**
 * Application queries and transactional operations for the taxi-brousse app.
 */
final class TaxiService
{
    private const PAGE_SIZE = 15;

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
            'SELECT id, full_name, email, password_hash, role, is_active FROM users WHERE email = ?',
            [trim($email)]
        );
    }

    /**
     * @return array<string,mixed>|null
     */
    public function userById(int $id): ?array
    {
        return $this->one(
            'SELECT id, full_name, email, role, is_active FROM users WHERE id = ?',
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
        if (strlen($password) < 15) {
            throw new InvalidArgumentException('Le mot de passe doit contenir au moins 15 caractères.');
        }
        if ($this->one('SELECT id FROM users WHERE email = ?', [$email]) !== null) {
            throw new InvalidArgumentException('Cette adresse e-mail est déjà utilisée.');
        }

        $this->run(
            'INSERT INTO users (full_name, email, password_hash, role) VALUES (?, ?, ?, ?)',
            [$name, $email, password_hash($password, PASSWORD_DEFAULT), 'utilisateur']
        );
        $id = (int) $this->db->lastInsertId();
        $this->audit($id, 'inscription', 'user', $id);
        return $id;
    }

    public function updateProfile(int $id, string $name, string $email): void
    {
        $name = trim($name);
        $email = strtolower(trim($email));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 160) {
            throw new InvalidArgumentException('Le nom doit contenir entre 2 et 160 caractères.');
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Adresse e-mail invalide.');
        }
        $duplicate = $this->one('SELECT id FROM users WHERE email = ? AND id != ?', [$email, $id]);
        if ($duplicate !== null) {
            throw new InvalidArgumentException('Cette adresse e-mail est déjà utilisée.');
        }
        $this->run('UPDATE users SET full_name = ?, email = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?', [
            $name,
            $email,
            $id,
        ]);
        $this->audit($id, 'modification_profil', 'user', $id);
    }

    public function changePassword(int $id, string $current, string $new): void
    {
        $row = $this->one('SELECT password_hash FROM users WHERE id = ?', [$id]);
        if ($row === null || !password_verify($current, (string) $row['password_hash'])) {
            throw new InvalidArgumentException('Le mot de passe actuel est incorrect.');
        }
        if (strlen($new) < 15) {
            throw new InvalidArgumentException('Le nouveau mot de passe doit contenir au moins 15 caractères.');
        }
        $this->run('UPDATE users SET password_hash = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?', [
            password_hash($new, PASSWORD_DEFAULT),
            $id,
        ]);
        $this->audit($id, 'modification_mot_de_passe', 'user', $id);
    }

    /**
     * Return a one-time reset token; only its hash is stored.
     *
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
        $hash = hash('sha256', $token);
        $expires = (new DateTimeImmutable('+60 minutes'))->format('Y-m-d H:i:s');
        $this->run('DELETE FROM password_resets WHERE user_id = ?', [(int) $user['id']]);
        $this->run(
            'INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, ?)',
            [(int) $user['id'], $hash, $expires]
        );

        return ['email' => (string) $user['email'], 'token' => $token];
    }

    public function resetPassword(string $token, string $password): void
    {
        if (strlen($password) < 15) {
            throw new InvalidArgumentException('Le mot de passe doit contenir au moins 15 caractères.');
        }
        $reset = $this->one(
            'SELECT id, user_id FROM password_resets '
            . 'WHERE token_hash = ? AND used_at IS NULL AND expires_at > CURRENT_TIMESTAMP',
            [hash('sha256', $token)]
        );
        if ($reset === null) {
            throw new InvalidArgumentException('Ce lien de réinitialisation est invalide ou expiré.');
        }
        $this->db->beginTransaction();
        try {
            $this->run(
                'UPDATE users SET password_hash = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?',
                [password_hash($password, PASSWORD_DEFAULT), (int) $reset['user_id']]
            );
            $this->run('UPDATE password_resets SET used_at = CURRENT_TIMESTAMP WHERE id = ?', [
                (int) $reset['id'],
            ]);
            $this->audit((int) $reset['user_id'], 'reinitialisation_mot_de_passe', 'user', (int) $reset['user_id']);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @param array<string,mixed> $filters
     * @return array{rows:array<int,array<string,mixed>>,total:int,page:int,pages:int,sort:string,direction:string}
     */
    public function listResource(
        string $resource,
        array $filters = [],
        bool $trashed = false,
        int $ownerId = 0
    ): array
    {
        $definitions = $this->listDefinitions($trashed);
        if (!isset($definitions[$resource])) {
            throw new InvalidArgumentException('Rubrique inconnue.');
        }
        $definition = $definitions[$resource];
        $conditions = $definition['base'];
        $params = [];
        if ($resource === 'reservations' && $ownerId > 0) {
            $conditions[] = 'o.created_by = ?';
            $params[] = $ownerId;
        }
        $search = trim((string) ($filters['q'] ?? ''));
        if ($search !== '') {
            $searchColumns = $definition['search'];
            $conditions[] = '(' . implode(' OR ', array_map(
                static function (string $column): string {
                    return "LOWER({$column}) LIKE LOWER(?)";
                },
                $searchColumns
            )) . ')';
            foreach ($searchColumns as $_column) {
                $params[] = '%' . $search . '%';
            }
        }
        if (isset($filters['status']) && $filters['status'] !== '' && isset($definition['status'])) {
            $conditions[] = $definition['status'] . ' = ?';
            $params[] = (string) $filters['status'];
        }
        if (isset($filters['category']) && ctype_digit((string) $filters['category'])
            && $resource === 'lignes') {
            $conditions[] = 'p.category_id = ?';
            $params[] = (int) $filters['category'];
        }
        if (isset($filters['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $filters['date'])
            && in_array($resource, ['departs', 'reservations'], true)) {
            $dateColumn = $resource === 'departs' ? 't.departure_at' : 'o.created_at';
            $conditions[] = $dateColumn . ' LIKE ?';
            $params[] = (string) $filters['date'] . '%';
        }

        $where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);
        $count = $this->one('SELECT COUNT(*) AS total FROM ' . $definition['from'] . $where, $params);
        $total = (int) ($count['total'] ?? 0);
        $page = max(1, (int) ($filters['page'] ?? 1));
        $pages = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = min($page, $pages);
        $sort = (string) ($filters['sort'] ?? $definition['default_sort']);
        if (!isset($definition['sort'][$sort])) {
            $sort = $definition['default_sort'];
        }
        $direction = strtolower((string) ($filters['direction'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';
        $sql = 'SELECT ' . $definition['select'] . ' FROM ' . $definition['from'] . $where
            . ' ORDER BY ' . $definition['sort'][$sort] . ' ' . $direction
            . ' LIMIT ' . self::PAGE_SIZE . ' OFFSET ' . (($page - 1) * self::PAGE_SIZE);

        return [
            'rows' => $this->all($sql, $params),
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'sort' => $sort,
            'direction' => strtolower($direction),
        ];
    }

    /**
     * @return array<string,mixed>|null
     */
    public function resource(string $resource, int $id, bool $trashed = false, int $ownerId = 0): ?array
    {
        $deleted = $trashed ? 'IS NOT NULL' : 'IS NULL';
        switch ($resource) {
            case 'passagers':
                return $this->one(
                    "SELECT c.* FROM customers c WHERE c.id = ? AND c.deleted_at {$deleted}",
                    [$id]
                );
            case 'lignes':
                return $this->one(
                    'SELECT p.*, c.name AS category_name FROM products p '
                    . "JOIN categories c ON c.id = p.category_id WHERE p.id = ? AND p.deleted_at {$deleted}",
                    [$id]
                );
            case 'vehicules':
                return $this->one(
                    "SELECT v.* FROM vehicles v WHERE v.id = ? AND v.deleted_at {$deleted}",
                    [$id]
                );
            case 'departs':
                return $this->one(
                    'SELECT t.*, p.name AS route_name, p.origin_city, p.destination_city, '
                    . 'p.base_price, v.registration, v.model, v.seat_count, '
                    . '(SELECT COALESCE(SUM(ol.quantity), 0) FROM orders o '
                    . 'JOIN order_lines ol ON ol.order_id = o.id '
                    . "WHERE o.trip_id = t.id AND o.status = 'confirmee' AND o.deleted_at IS NULL) AS booked_seats "
                    . 'FROM trips t JOIN products p ON p.id = t.product_id '
                    . 'JOIN vehicles v ON v.id = t.vehicle_id '
                    . "WHERE t.id = ? AND t.deleted_at {$deleted}",
                    [$id]
                );
            case 'reservations':
                $ownerCondition = $ownerId > 0 ? ' AND o.created_by = ?' : '';
                $ownerParams = $ownerId > 0 ? [$id, $ownerId] : [$id];
                return $this->one(
                    'SELECT o.*, c.first_name, c.last_name, c.phone, t.departure_at, '
                    . 'p.name AS route_name, p.origin_city, p.destination_city, '
                    . 'u.full_name AS created_by_name, '
                    . '(SELECT COALESCE(SUM(ol.quantity), 0) FROM order_lines ol WHERE ol.order_id = o.id) AS quantity '
                    . 'FROM orders o JOIN customers c ON c.id = o.customer_id '
                    . 'JOIN trips t ON t.id = o.trip_id JOIN products p ON p.id = t.product_id '
                    . 'JOIN users u ON u.id = o.created_by '
                    . "WHERE o.id = ? AND o.deleted_at {$deleted}" . $ownerCondition,
                    $ownerParams
                );
        }
        throw new InvalidArgumentException('Rubrique inconnue.');
    }

    /**
     * @return array<string,mixed>
     */
    public function formOptions(string $resource, int $id = 0): array
    {
        $record = $id > 0 ? $this->resource($resource, $id) : null;
        if ($id > 0 && $record === null) {
            throw new InvalidArgumentException('Élément introuvable.');
        }
        $options = ['record' => $record];
        if (in_array($resource, ['lignes', 'departs'], true)) {
            $options['categories'] = $this->all('SELECT id, name FROM categories WHERE active = 1 ORDER BY name');
        }
        if ($resource === 'departs') {
            $options['products'] = $this->all(
                'SELECT id, name, base_price FROM products WHERE active = 1 AND deleted_at IS NULL ORDER BY name'
            );
            $options['vehicles'] = $this->all(
                'SELECT id, registration, model, seat_count FROM vehicles '
                . 'WHERE active = 1 AND deleted_at IS NULL ORDER BY registration'
            );
        }
        if ($resource === 'reservations') {
            $options['customers'] = $this->all(
                'SELECT id, first_name, last_name, phone FROM customers WHERE deleted_at IS NULL '
                . 'ORDER BY last_name, first_name'
            );
            $options['trips'] = $this->all(
                'SELECT t.id, t.departure_at, p.name AS route_name, p.base_price, v.seat_count, '
                . '(SELECT COALESCE(SUM(ol.quantity), 0) FROM orders o '
                . 'JOIN order_lines ol ON ol.order_id = o.id '
                . "WHERE o.trip_id = t.id AND o.status = 'confirmee' AND o.deleted_at IS NULL) AS booked_seats "
                . 'FROM trips t JOIN products p ON p.id = t.product_id '
                . 'JOIN vehicles v ON v.id = t.vehicle_id '
                . "WHERE t.status = 'programme' AND t.deleted_at IS NULL ORDER BY t.departure_at"
            );
        }
        return $options;
    }

    /**
     * @param array<string,mixed> $data
     */
    public function saveResource(string $resource, array $data, int $userId, int $id = 0): int
    {
        switch ($resource) {
            case 'passagers':
                return $this->saveCustomer($data, $userId, $id);
            case 'lignes':
                return $this->saveProduct($data, $userId, $id);
            case 'vehicules':
                return $this->saveVehicle($data, $userId, $id);
            case 'departs':
                return $this->saveTrip($data, $userId, $id);
            case 'reservations':
                return $this->saveOrder($data, $userId, $id);
        }
        throw new InvalidArgumentException('Rubrique inconnue.');
    }

    public function deleteResource(string $resource, int $id, int $userId): void
    {
        $table = $this->tableFor($resource);
        $row = $this->one("SELECT id FROM {$table} WHERE id = ? AND deleted_at IS NULL", [$id]);
        if ($row === null) {
            throw new InvalidArgumentException('Élément introuvable.');
        }
        $this->run("UPDATE {$table} SET deleted_at = CURRENT_TIMESTAMP WHERE id = ?", [$id]);
        $this->audit($userId, 'mise_en_corbeille', $resource, $id);
    }

    public function restoreResource(string $resource, int $id, int $userId): void
    {
        $table = $this->tableFor($resource);
        $row = $this->one("SELECT id FROM {$table} WHERE id = ? AND deleted_at IS NOT NULL", [$id]);
        if ($row === null) {
            throw new InvalidArgumentException('Élément introuvable dans la corbeille.');
        }
        $this->run("UPDATE {$table} SET deleted_at = NULL WHERE id = ?", [$id]);
        $this->audit($userId, 'restauration', $resource, $id);
    }

    /**
     * @return array<string,mixed>
     */
    public function dashboard(int $ownerId = 0): array
    {
        $ownerWhere = $ownerId > 0 ? ' AND created_by = ?' : '';
        $ownerParams = $ownerId > 0 ? [$ownerId] : [];
        $stats = [
            'customers' => (int) ($this->one('SELECT COUNT(*) AS n FROM customers WHERE deleted_at IS NULL')['n'] ?? 0),
            'trips' => (int) ($this->one(
                "SELECT COUNT(*) AS n FROM trips WHERE status = 'programme' AND deleted_at IS NULL"
            )['n'] ?? 0),
            'orders' => (int) ($this->one(
                "SELECT COUNT(*) AS n FROM orders WHERE status = 'confirmee' AND deleted_at IS NULL"
                . $ownerWhere,
                $ownerParams
            )['n'] ?? 0),
            'revenue' => (int) ($this->one(
                "SELECT COALESCE(SUM(total_amount), 0) AS n FROM orders "
                . "WHERE status = 'confirmee' AND deleted_at IS NULL "
                . ($this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
                    ? "AND DATE_FORMAT(created_at, '%Y-%m') = DATE_FORMAT(CURRENT_DATE, '%Y-%m')"
                    : "AND strftime('%Y-%m', created_at) = strftime('%Y-%m', 'now')")
                . $ownerWhere,
                $ownerParams
            )['n'] ?? 0),
        ];

        $chartSql = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? "SELECT DATE(created_at) AS label, SUM(total_amount) AS total FROM orders "
                . "WHERE status = 'confirmee' AND deleted_at IS NULL "
                . 'AND created_at >= DATE_SUB(CURRENT_DATE, INTERVAL 6 DAY)' . $ownerWhere
                . ' GROUP BY DATE(created_at) ORDER BY label'
            : "SELECT date(created_at) AS label, SUM(total_amount) AS total FROM orders "
                . "WHERE status = 'confirmee' AND deleted_at IS NULL "
                . "AND created_at >= date('now', '-6 days')" . $ownerWhere
                . ' GROUP BY date(created_at) ORDER BY label';
        $chart = $this->all($chartSql, $ownerParams);

        return ['stats' => $stats, 'chart' => $chart];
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

    public function updateUserRole(int $targetId, string $role, bool $active, int $actorId): void
    {
        $roles = ['utilisateur', 'gestionnaire', 'administrateur'];
        if (!in_array($role, $roles, true)) {
            throw new InvalidArgumentException('Rôle invalide.');
        }
        if ($targetId === $actorId && (!$active || $role !== 'administrateur')) {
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
        $this->run('UPDATE users SET role = ?, is_active = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?', [
            $role,
            $active ? 1 : 0,
            $targetId,
        ]);
        $this->audit($actorId, 'modification_compte', 'user', $targetId, ['role' => $role, 'active' => $active]);
    }

    /**
     * @return array<string,mixed>|null
     */
    public function orderLine(int $orderId): ?array
    {
        return $this->one('SELECT quantity, unit_price FROM order_lines WHERE order_id = ?', [$orderId]);
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function auditLogs(): array
    {
        return $this->all(
            'SELECT a.*, u.full_name FROM audit_logs a '
            . 'LEFT JOIN users u ON u.id = a.user_id ORDER BY a.created_at DESC, a.id DESC LIMIT 100'
        );
    }

    /**
     * @param array<string,mixed> $data
     */
    private function saveCustomer(array $data, int $userId, int $id): int
    {
        $first = trim((string) ($data['first_name'] ?? ''));
        $last = trim((string) ($data['last_name'] ?? ''));
        $phone = trim((string) ($data['phone'] ?? ''));
        $email = trim((string) ($data['email'] ?? ''));
        if ($first === '' || $last === '' || $phone === '') {
            throw new InvalidArgumentException('Prénom, nom et téléphone sont obligatoires.');
        }
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Adresse e-mail invalide.');
        }
        $fields = [$first, $last, $phone, $email !== '' ? $email : null, trim((string) ($data['address'] ?? '')), trim((string) ($data['notes'] ?? ''))];
        if ($id > 0) {
            $this->run(
                'UPDATE customers SET first_name = ?, last_name = ?, phone = ?, email = ?, address = ?, notes = ?, '
                . 'updated_at = CURRENT_TIMESTAMP WHERE id = ? AND deleted_at IS NULL',
                array_merge($fields, [$id])
            );
        } else {
            $this->run(
                'INSERT INTO customers (first_name, last_name, phone, email, address, notes) VALUES (?, ?, ?, ?, ?, ?)',
                $fields
            );
            $id = (int) $this->db->lastInsertId();
        }
        $this->audit($userId, 'enregistrement', 'passagers', $id);
        return $id;
    }

    /**
     * @param array<string,mixed> $data
     */
    private function saveProduct(array $data, int $userId, int $id): int
    {
        $category = (int) ($data['category_id'] ?? 0);
        $name = trim((string) ($data['name'] ?? ''));
        $origin = trim((string) ($data['origin_city'] ?? ''));
        $destination = trim((string) ($data['destination_city'] ?? ''));
        $duration = filter_var($data['duration_minutes'] ?? null, FILTER_VALIDATE_INT);
        $price = filter_var($data['base_price'] ?? null, FILTER_VALIDATE_INT);
        if ($category < 1 || $name === '' || $origin === '' || $destination === ''
            || $duration === false || $duration < 1 || $price === false || $price < 0) {
            throw new InvalidArgumentException('Vérifiez la catégorie, les villes, la durée et le tarif.');
        }
        $values = [$category, $name, $origin, $destination, $duration, $price, !empty($data['active']) ? 1 : 0];
        if ($id > 0) {
            $this->run(
                'UPDATE products SET category_id = ?, name = ?, origin_city = ?, destination_city = ?, '
                . 'duration_minutes = ?, base_price = ?, active = ?, updated_at = CURRENT_TIMESTAMP '
                . 'WHERE id = ? AND deleted_at IS NULL',
                array_merge($values, [$id])
            );
        } else {
            $this->run(
                'INSERT INTO products (category_id, name, origin_city, destination_city, duration_minutes, base_price, active) '
                . 'VALUES (?, ?, ?, ?, ?, ?, ?)',
                $values
            );
            $id = (int) $this->db->lastInsertId();
        }
        $this->audit($userId, 'enregistrement', 'lignes', $id);
        return $id;
    }

    /**
     * @param array<string,mixed> $data
     */
    private function saveVehicle(array $data, int $userId, int $id): int
    {
        $registration = strtoupper(trim((string) ($data['registration'] ?? '')));
        $model = trim((string) ($data['model'] ?? ''));
        $seats = filter_var($data['seat_count'] ?? null, FILTER_VALIDATE_INT);
        if ($registration === '' || $model === '' || $seats === false || $seats < 1) {
            throw new InvalidArgumentException('Immatriculation, modèle et nombre de places sont obligatoires.');
        }
        $values = [$registration, $model, $seats, !empty($data['active']) ? 1 : 0];
        try {
            if ($id > 0) {
                $this->run(
                    'UPDATE vehicles SET registration = ?, model = ?, seat_count = ?, active = ? '
                    . 'WHERE id = ? AND deleted_at IS NULL',
                    array_merge($values, [$id])
                );
            } else {
                $this->run(
                    'INSERT INTO vehicles (registration, model, seat_count, active) VALUES (?, ?, ?, ?)',
                    $values
                );
                $id = (int) $this->db->lastInsertId();
            }
        } catch (PDOException $e) {
            if (strpos(strtolower($e->getMessage()), 'unique') !== false
                || strpos(strtolower($e->getMessage()), 'duplicate') !== false) {
                throw new InvalidArgumentException('Cette immatriculation est déjà enregistrée.');
            }
            throw $e;
        }
        $this->audit($userId, 'enregistrement', 'vehicules', $id);
        return $id;
    }

    /**
     * @param array<string,mixed> $data
     */
    private function saveTrip(array $data, int $userId, int $id): int
    {
        $productId = (int) ($data['product_id'] ?? 0);
        $vehicleId = (int) ($data['vehicle_id'] ?? 0);
        $departure = trim((string) ($data['departure_at'] ?? ''));
        $status = (string) ($data['status'] ?? 'programme');
        if ($productId < 1 || $vehicleId < 1 || $departure === ''
            || !in_array($status, ['programme', 'termine', 'annule'], true)) {
            throw new InvalidArgumentException('Vérifiez la ligne, le véhicule, la date et le statut du départ.');
        }
        $date = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $departure)
            ?: DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $departure);
        if (!$date) {
            throw new InvalidArgumentException('Format de date de départ invalide.');
        }
        $values = [$productId, $vehicleId, $date->format('Y-m-d H:i:s'), $status, trim((string) ($data['notes'] ?? ''))];
        if ($id > 0) {
            $this->run(
                'UPDATE trips SET product_id = ?, vehicle_id = ?, departure_at = ?, status = ?, notes = ? '
                . 'WHERE id = ? AND deleted_at IS NULL',
                array_merge($values, [$id])
            );
        } else {
            $this->run(
                'INSERT INTO trips (product_id, vehicle_id, departure_at, status, notes) VALUES (?, ?, ?, ?, ?)',
                $values
            );
            $id = (int) $this->db->lastInsertId();
        }
        $this->audit($userId, 'enregistrement', 'departs', $id);
        return $id;
    }

    /**
     * @param array<string,mixed> $data
     */
    private function saveOrder(array $data, int $userId, int $id): int
    {
        $customerId = (int) ($data['customer_id'] ?? 0);
        $tripId = (int) ($data['trip_id'] ?? 0);
        $quantity = filter_var($data['quantity'] ?? null, FILTER_VALIDATE_INT);
        $status = (string) ($data['status'] ?? 'confirmee');
        if ($customerId < 1 || $tripId < 1 || $quantity === false || $quantity < 1
            || !in_array($status, ['confirmee', 'annulee'], true)) {
            throw new InvalidArgumentException('Vérifiez le passager, le départ, le nombre de places et le statut.');
        }
        $this->db->beginTransaction();
        try {
            $tripSql = 'SELECT t.product_id, t.status, p.base_price, v.seat_count '
                . 'FROM trips t JOIN products p ON p.id = t.product_id '
                . 'JOIN vehicles v ON v.id = t.vehicle_id WHERE t.id = ? AND t.deleted_at IS NULL';
            if ($this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
                $tripSql .= ' FOR UPDATE';
            }
            $trip = $this->one($tripSql, [$tripId]);
            if ($trip === null || $trip['status'] !== 'programme') {
                throw new InvalidArgumentException('Ce départ n’est plus disponible.');
            }
            $customer = $this->one(
                'SELECT id FROM customers WHERE id = ? AND deleted_at IS NULL',
                [$customerId]
            );
            if ($customer === null) {
                throw new InvalidArgumentException('Passager introuvable.');
            }
            $bookedSql = "SELECT COALESCE(SUM(ol.quantity), 0) AS seats FROM orders o "
                . "JOIN order_lines ol ON ol.order_id = o.id "
                . "WHERE o.trip_id = ? AND o.status = 'confirmee' AND o.deleted_at IS NULL";
            $bookedParams = [$tripId];
            if ($id > 0) {
                $bookedSql .= ' AND o.id != ?';
                $bookedParams[] = $id;
            }
            $booked = (int) ($this->one($bookedSql, $bookedParams)['seats'] ?? 0);
            if ($status === 'confirmee' && $booked + $quantity > (int) $trip['seat_count']) {
                throw new InvalidArgumentException('Il ne reste pas assez de places pour ce départ.');
            }
            $total = $status === 'confirmee' ? (int) $trip['base_price'] * $quantity : 0;
            if ($id > 0) {
                $this->run(
                    'UPDATE orders SET customer_id = ?, trip_id = ?, status = ?, total_amount = ?, '
                    . 'updated_at = CURRENT_TIMESTAMP WHERE id = ? AND deleted_at IS NULL',
                    [$customerId, $tripId, $status, $total, $id]
                );
                $this->run('DELETE FROM order_lines WHERE order_id = ?', [$id]);
            } else {
                $reference = 'TB-' . strtoupper(bin2hex(random_bytes(5)));
                $this->run(
                    'INSERT INTO orders (reference, customer_id, trip_id, status, total_amount, created_by) '
                    . 'VALUES (?, ?, ?, ?, ?, ?)',
                    [$reference, $customerId, $tripId, $status, $total, $userId]
                );
                $id = (int) $this->db->lastInsertId();
            }
            $this->run(
                'INSERT INTO order_lines (order_id, product_id, quantity, unit_price) VALUES (?, ?, ?, ?)',
                [$id, (int) $trip['product_id'], $quantity, (int) $trip['base_price']]
            );
            $this->audit($userId, 'enregistrement', 'reservations', $id, ['quantity' => $quantity]);
            $this->db->commit();
            return $id;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return array<string,array<string,mixed>>
     */
    private function listDefinitions(bool $trashed): array
    {
        $deletedCustomer = $trashed ? 'c.deleted_at IS NOT NULL' : 'c.deleted_at IS NULL';
        $deletedProduct = $trashed ? 'p.deleted_at IS NOT NULL' : 'p.deleted_at IS NULL';
        $deletedVehicle = $trashed ? 'v.deleted_at IS NOT NULL' : 'v.deleted_at IS NULL';
        $deletedTrip = $trashed ? 't.deleted_at IS NOT NULL' : 't.deleted_at IS NULL';
        $deletedOrder = $trashed ? 'o.deleted_at IS NOT NULL' : 'o.deleted_at IS NULL';

        return [
            'passagers' => [
                'select' => 'c.id, c.first_name, c.last_name, c.phone, c.email, c.address, c.created_at',
                'from' => 'customers c',
                'base' => [$deletedCustomer],
                'search' => ['c.first_name', 'c.last_name', 'c.phone', 'c.email'],
                'sort' => ['name' => 'c.last_name', 'phone' => 'c.phone', 'created' => 'c.created_at'],
                'default_sort' => 'created',
            ],
            'lignes' => [
                'select' => 'p.id, p.name, p.origin_city, p.destination_city, p.duration_minutes, '
                    . 'p.base_price, p.active, c.name AS category_name',
                'from' => 'products p JOIN categories c ON c.id = p.category_id',
                'base' => [$deletedProduct],
                'search' => ['p.name', 'p.origin_city', 'p.destination_city'],
                'sort' => ['name' => 'p.name', 'price' => 'p.base_price', 'duration' => 'p.duration_minutes'],
                'default_sort' => 'name',
            ],
            'vehicules' => [
                'select' => 'v.id, v.registration, v.model, v.seat_count, v.active, v.created_at',
                'from' => 'vehicles v',
                'base' => [$deletedVehicle],
                'search' => ['v.registration', 'v.model'],
                'sort' => ['registration' => 'v.registration', 'seats' => 'v.seat_count'],
                'default_sort' => 'registration',
            ],
            'departs' => [
                'select' => 't.id, t.departure_at, t.status, p.name AS route_name, p.origin_city, '
                    . 'p.destination_city, v.registration, v.seat_count, '
                    . '(SELECT COALESCE(SUM(ol.quantity), 0) FROM orders o '
                    . 'JOIN order_lines ol ON ol.order_id = o.id '
                    . "WHERE o.trip_id = t.id AND o.status = 'confirmee' AND o.deleted_at IS NULL) AS booked_seats",
                'from' => 'trips t JOIN products p ON p.id = t.product_id JOIN vehicles v ON v.id = t.vehicle_id',
                'base' => [$deletedTrip],
                'search' => ['p.name', 'p.origin_city', 'p.destination_city', 'v.registration'],
                'status' => 't.status',
                'sort' => ['departure' => 't.departure_at', 'route' => 'p.name'],
                'default_sort' => 'departure',
            ],
            'reservations' => [
                'select' => 'o.id, o.reference, o.status, o.total_amount, o.created_at, '
                    . 'c.first_name, c.last_name, t.departure_at, p.name AS route_name, '
                    . '(SELECT COALESCE(SUM(ol.quantity), 0) FROM order_lines ol WHERE ol.order_id = o.id) AS quantity',
                'from' => 'orders o JOIN customers c ON c.id = o.customer_id '
                    . 'JOIN trips t ON t.id = o.trip_id JOIN products p ON p.id = t.product_id',
                'base' => [$deletedOrder],
                'search' => ['o.reference', 'c.first_name', 'c.last_name', 'p.name'],
                'status' => 'o.status',
                'sort' => ['created' => 'o.created_at', 'departure' => 't.departure_at', 'amount' => 'o.total_amount'],
                'default_sort' => 'created',
            ],
        ];
    }

    private function tableFor(string $resource): string
    {
        $tables = [
            'passagers' => 'customers',
            'lignes' => 'products',
            'vehicules' => 'vehicles',
            'departs' => 'trips',
            'reservations' => 'orders',
        ];
        if (!isset($tables[$resource])) {
            throw new InvalidArgumentException('Rubrique inconnue.');
        }
        return $tables[$resource];
    }

    /**
     * @param array<string,mixed>|null $details
     */
    private function audit(?int $userId, string $action, string $entity, ?int $entityId, ?array $details = null): void
    {
        $this->run(
            'INSERT INTO audit_logs (user_id, action, entity, entity_id, details) VALUES (?, ?, ?, ?, ?)',
            [
                $userId,
                $action,
                $entity,
                $entityId,
                $details === null ? null : json_encode($details, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ]
        );
    }

    /**
     * @param array<int,mixed> $params
     * @return array<string,mixed>|null
     */
    private function one(string $sql, array $params = []): ?array
    {
        $statement = $this->run($sql, $params);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * @param array<int,mixed> $params
     * @return array<int,array<string,mixed>>
     */
    private function all(string $sql, array $params = []): array
    {
        $statement = $this->run($sql, $params);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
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
