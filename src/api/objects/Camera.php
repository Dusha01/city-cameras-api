<?php
declare(strict_types=1);

/**
 * Модель: Камеры наблюдения (основная сущность).
 *
 * Это заготовка (фаза 3). Весь SQL этой сущности будет написан в фазе 4
 * и только здесь, всегда через подготовленные запросы (prepare/execute).
 * Модель возвращает массивы, а HTTP-ответ формирует эндпоинт.
 */
class Camera
{
    /** Подключение к базе данных */
    private PDO $conn;

    /** Основная таблица */
    private string $table = 'gubchenko_cameras';

    /** Таблица: связь многие ко многим с категориями */
    private string $categoriesTable = 'gubchenko_camera_categories';

    /** Таблица: избранные камеры пользователей (приоритет 2) */
    private string $favoritesTable = 'gubchenko_favorites';

    public function __construct(PDO $conn)
    {
        $this->conn = $conn;
    }

    /*
     * TODO (фаза 4): методы модели
     * - read(array $filters, int $page, int $perPage): array — список с поиском (LIKE по title и address), фильтрами district_id, category_id, status и пагинацией (LIMIT/OFFSET)
     * - count(array $filters): int — общее число записей для блока paging
     * - readOne(int $id): ?array — одна камера с названием района и массивом категорий
     * - create(array $data, array $categoryIds, ?int $userId): int — вставка камеры и связей в одной транзакции
     * - update(int $id, array $data, ?array $categoryIds): bool — изменение камеры и пересборка связей в транзакции
     * - delete(int $id): bool — удаление камеры (связи удалятся каскадом)
     * - setCategories(int $cameraId, array $categoryIds): void — в транзакции удалить старые связи и вставить новые
     * - exists(int $id): bool
     * - favorites (приоритет 2): addFavorite / removeFavorite / readFavorites для пользователя
     */
}
