<?php
declare(strict_types=1);

/**
 * Модель: Пользователи.
 *
 * Это заготовка (фаза 3). Весь SQL этой сущности будет написан в фазе 4
 * и только здесь, всегда через подготовленные запросы (prepare/execute).
 * Модель возвращает массивы, а HTTP-ответ формирует эндпоинт.
 */
class User
{
    /** Подключение к базе данных */
    private PDO $conn;

    /** Основная таблица */
    private string $table = 'gubchenko_users';

    public function __construct(PDO $conn)
    {
        $this->conn = $conn;
    }

    /*
     * TODO (фаза 4): методы модели
     * - create(string $username, string $password): int — регистрация: роль user, пароль только через password_hash()
     * - findByUsername(string $username): ?array — для входа (вместе с password_hash)
     * - verifyPassword(array $user, string $password): bool — через password_verify()
     * - read(int $page, int $perPage): array — список пользователей (для администратора, без password_hash)
     * - readOne(int $id): ?array — без password_hash
     * - updateRole(int $id, string $role): bool
     * - delete(int $id): bool
     * - usernameExists(string $username): bool — занятый логин даёт ответ 409
     */
}
