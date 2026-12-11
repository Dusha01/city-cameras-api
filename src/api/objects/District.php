<?php
declare(strict_types=1);

/**
 * Модель: Районы города.
 *
 * Это заготовка (фаза 3). Весь SQL этой сущности будет написан в фазе 4
 * и только здесь, всегда через подготовленные запросы (prepare/execute).
 * Модель возвращает массивы, а HTTP-ответ формирует эндпоинт.
 */
class District
{
    /** Подключение к базе данных */
    private PDO $conn;

    /** Основная таблица */
    private string $table = 'gubchenko_districts';

    public function __construct(PDO $conn)
    {
        $this->conn = $conn;
    }

    /*
     * TODO (фаза 4): методы модели
     * - read(): array — все районы (можно с числом камер)
     * - readOne(int $id): ?array
     * - create(array $data): int — name уникальное, проверить дубликаты (409)
     * - update(int $id, array $data): bool
     * - delete(int $id): bool — если в районе есть камеры, вернуть 409 (в БД стоит RESTRICT)
     * - readCameras(int $id, int $page, int $perPage): array — камеры района
     * - exists(int $id): bool — проверка существования района перед вставкой камеры
     */
}
