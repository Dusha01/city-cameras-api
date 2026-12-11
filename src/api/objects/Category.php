<?php
declare(strict_types=1);

/**
 * Модель: Категории камер.
 *
 * Это заготовка (фаза 3). Весь SQL этой сущности будет написан в фазе 4
 * и только здесь, всегда через подготовленные запросы (prepare/execute).
 * Модель возвращает массивы, а HTTP-ответ формирует эндпоинт.
 */
class Category
{
    /** Подключение к базе данных */
    private PDO $conn;

    /** Основная таблица */
    private string $table = 'gubchenko_categories';

    /** Таблица: связь с камерами */
    private string $linkTable = 'gubchenko_camera_categories';

    public function __construct(PDO $conn)
    {
        $this->conn = $conn;
    }

    /*
     * TODO (фаза 4): методы модели
     * - read(): array — все категории (можно с числом камер в каждой)
     * - readOne(int $id): ?array
     * - readBySlug(string $slug): ?array
     * - create(array $data): int — name и slug уникальны, проверить дубликаты (409)
     * - update(int $id, array $data): bool
     * - delete(int $id): bool — связи с камерами удалятся каскадом
     * - readCameras(int $id, int $page, int $perPage): array — камеры этой категории
     * - exists(int $id): bool, allExist(array $ids): bool — проверка, что все category_ids существуют
     */
}
