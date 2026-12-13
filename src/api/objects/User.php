<?php
declare(strict_types=1);

/**
 * Модель: Пользователи.
 *
 * Пароль хранится только в виде хеша (password_hash), проверяется через password_verify.
 * Методы чтения для ответов API никогда не возвращают password_hash.
 */
class User
{
    public const ROLES = ['user', 'admin'];

    /** Правила для логина и пароля при регистрации */
    public const USERNAME_RULES = ['required', 'string', 'min:3', 'max:50', 'regex:/^[A-Za-z0-9_.-]+$/'];
    public const PASSWORD_RULES = ['required', 'string', 'no_trim', 'min:6', 'max:72'];

    /**
     * Bcrypt-хеш случайной строки. Проверяется, когда логин не найден, чтобы время ответа
     * не выдавало, существует ли такой пользователь.
     */
    private const DUMMY_HASH = '$2y$10$JmNYPtyAAVKy.Gfsmr5RY.pHUv5ryP/lY6vT/dUE1H15PAkyPtTxm';

    /** Поля, которые можно отдавать клиенту */
    private const PUBLIC_COLUMNS = 'id, username, role, created_at';

    private PDO $conn;
    private string $table = 'gubchenko_users';

    public function __construct(PDO $conn)
    {
        $this->conn = $conn;
    }

    /** Регистрация. Пароль сохраняется только как хеш. Возвращает id нового пользователя. */
    public function create(string $username, string $password, string $role = 'user'): int
    {
        if (!in_array($role, self::ROLES, true)) {
            throw new InvalidArgumentException('Недопустимая роль');
        }

        $stmt = $this->conn->prepare(
            "INSERT INTO {$this->table} (username, password_hash, role) VALUES (:username, :password_hash, :role)"
        );
        $stmt->bindValue(':username', $username);
        $stmt->bindValue(':password_hash', password_hash($password, PASSWORD_DEFAULT));
        $stmt->bindValue(':role', $role);
        $stmt->execute();

        return (int) $this->conn->lastInsertId();
    }

    /** Пользователь по логину ВМЕСТЕ с password_hash (только для проверки входа). */
    public function findByUsername(string $username): ?array
    {
        $stmt = $this->conn->prepare(
            "SELECT id, username, password_hash, role, created_at FROM {$this->table} WHERE username = :username"
        );
        $stmt->bindValue(':username', $username);
        $stmt->execute();

        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function verifyPassword(array $user, string $password): bool
    {
        return password_verify($password, (string) ($user['password_hash'] ?? ''));
    }

    /**
     * Проверка логина и пароля. Возвращает пользователя без хеша или null.
     * Для несуществующего логина тоже выполняется password_verify (одинаковое время ответа).
     */
    public function authenticate(string $username, string $password): ?array
    {
        $user = $this->findByUsername($username);

        if ($user === null) {
            password_verify($password, self::DUMMY_HASH);
            return null;
        }

        if (!$this->verifyPassword($user, $password)) {
            return null;
        }

        // Если алгоритм или стоимость хеширования изменились, обновляем хеш
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            $stmt = $this->conn->prepare("UPDATE {$this->table} SET password_hash = :hash WHERE id = :id");
            $stmt->bindValue(':hash', password_hash($password, PASSWORD_DEFAULT));
            $stmt->bindValue(':id', (int) $user['id'], PDO::PARAM_INT);
            $stmt->execute();
        }

        return $this->format($user);
    }

    /** Список пользователей одной страницы (без password_hash). */
    public function read(int $page, int $perPage): array
    {
        $stmt = $this->conn->prepare(
            'SELECT ' . self::PUBLIC_COLUMNS . " FROM {$this->table} ORDER BY id LIMIT :limit OFFSET :offset"
        );
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $stmt->execute();

        return array_map(fn (array $row): array => $this->format($row), $stmt->fetchAll());
    }

    public function count(): int
    {
        $stmt = $this->conn->prepare("SELECT COUNT(*) FROM {$this->table}");
        $stmt->execute();

        return (int) $stmt->fetchColumn();
    }

    /** Один пользователь без password_hash или null. */
    public function readOne(int $id): ?array
    {
        $stmt = $this->conn->prepare('SELECT ' . self::PUBLIC_COLUMNS . " FROM {$this->table} WHERE id = :id");
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch();

        return $row === false ? null : $this->format($row);
    }

    public function updateRole(int $id, string $role): bool
    {
        if (!in_array($role, self::ROLES, true)) {
            throw new InvalidArgumentException('Недопустимая роль');
        }

        $stmt = $this->conn->prepare("UPDATE {$this->table} SET role = :role WHERE id = :id");
        $stmt->bindValue(':role', $role);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);

        return $stmt->execute();
    }

    /** Удаляет пользователя. Его избранное удалится каскадом, у его камер created_by станет NULL. */
    public function delete(int $id): bool
    {
        $stmt = $this->conn->prepare("DELETE FROM {$this->table} WHERE id = :id");
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->rowCount() > 0;
    }

    public function exists(int $id): bool
    {
        $stmt = $this->conn->prepare("SELECT 1 FROM {$this->table} WHERE id = :id");
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchColumn() !== false;
    }

    /** Занят ли логин (без учёта регистра, как у уникального ключа). */
    public function usernameExists(string $username): bool
    {
        $stmt = $this->conn->prepare("SELECT 1 FROM {$this->table} WHERE username = :username LIMIT 1");
        $stmt->bindValue(':username', $username);
        $stmt->execute();

        return $stmt->fetchColumn() !== false;
    }

    /** Только безопасные поля, password_hash отбрасывается. */
    private function format(array $row): array
    {
        return [
            'id'         => (int) $row['id'],
            'username'   => $row['username'],
            'role'       => $row['role'],
            'created_at' => $row['created_at'],
        ];
    }
}
