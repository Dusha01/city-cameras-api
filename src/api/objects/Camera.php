<?php
declare(strict_types=1);

/**
 * Модель: Камеры наблюдения (основная сущность).
 *
 * Весь SQL камер находится здесь и выполняется только через подготовленные запросы
 * (prepare/execute). Модель возвращает массивы, а HTTP-ответ формирует эндпоинт.
 */
class Camera
{
    public const STATUSES = ['active', 'maintenance', 'offline'];
    public const TYPES    = ['dome', 'bullet', 'ptz'];

    /** Сортировка: имя параметра => столбец. В SQL попадает только значение из этого белого списка. */
    public const SORTS = ['id' => 'c.id', 'title' => 'c.title', 'installed_at' => 'c.installed_at'];

    /** Поля, которые записываются при создании и изменении камеры */
    private const WRITABLE = [
        'title', 'address', 'latitude', 'longitude', 'district_id', 'status', 'camera_type',
        'resolution', 'installed_at', 'is_public', 'stream_url', 'description',
    ];

    /** Подключение к базе данных */
    private PDO $conn;

    /** Основная таблица */
    private string $table = 'gubchenko_cameras';

    /** Таблица: связь многие ко многим с категориями */
    private string $categoriesTable = 'gubchenko_camera_categories';

    /** Справочники */
    private string $categoryTable = 'gubchenko_categories';
    private string $districtTable = 'gubchenko_districts';

    public function __construct(PDO $conn)
    {
        $this->conn = $conn;
    }

    /**
     * Список камер одной страницы с поиском и фильтрами.
     *
     * @param array $filters search, district_id, category_id, status (все необязательные)
     * @param bool  $includeHidden true: показывать и служебные камеры (is_public = 0), только для администратора
     */
    public function read(
        array $filters,
        int $page,
        int $perPage,
        bool $includeHidden,
        string $sort = 'id',
        string $order = 'asc'
    ): array {
        [$where, $params] = $this->buildWhere($filters, $includeHidden);
        $orderBy = (self::SORTS[$sort] ?? self::SORTS['id']) . ($order === 'desc' ? ' DESC' : ' ASC');

        $sql = "SELECT c.*, d.name AS district_name
                FROM {$this->table} AS c
                JOIN {$this->districtTable} AS d ON d.id = c.district_id
                {$where}
                ORDER BY {$orderBy}, c.id ASC
                LIMIT :limit OFFSET :offset";

        // LIMIT и OFFSET привязываются как целые числа (PDO::PARAM_INT)
        $params[':limit']  = $perPage;
        $params[':offset'] = ($page - 1) * $perPage;

        $stmt = $this->conn->prepare($sql);
        $this->bindAll($stmt, $params);
        $stmt->execute();

        return $this->withCategories($stmt->fetchAll());
    }

    /** Общее число камер с теми же фильтрами (для блока paging). */
    public function count(array $filters, bool $includeHidden): int
    {
        [$where, $params] = $this->buildWhere($filters, $includeHidden);

        $stmt = $this->conn->prepare("SELECT COUNT(*) FROM {$this->table} AS c {$where}");
        $this->bindAll($stmt, $params);
        $stmt->execute();

        return (int) $stmt->fetchColumn();
    }

    /** Одна камера с районом и категориями или null. Скрытая камера без $includeHidden не находится. */
    public function readOne(int $id, bool $includeHidden = true): ?array
    {
        $visibility = $includeHidden ? '' : ' AND c.is_public = 1';

        $stmt = $this->conn->prepare(
            "SELECT c.*, d.name AS district_name
             FROM {$this->table} AS c
             JOIN {$this->districtTable} AS d ON d.id = c.district_id
             WHERE c.id = :id{$visibility}"
        );
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch();

        return $row === false ? null : $this->withCategories([$row])[0];
    }

    /**
     * Создаёт камеру вместе со связями с категориями в одной транзакции.
     * Возвращает id новой камеры.
     */
    public function create(array $data, array $categoryIds, ?int $userId): int
    {
        $columns      = implode(', ', self::WRITABLE);
        $placeholders = implode(', ', array_map(static fn (string $c): string => ':' . $c, self::WRITABLE));

        $this->conn->beginTransaction();
        try {
            $stmt = $this->conn->prepare(
                "INSERT INTO {$this->table} ({$columns}, created_by) VALUES ({$placeholders}, :created_by)"
            );
            $this->bindAll($stmt, $this->fieldParams($data) + [':created_by' => $userId]);
            $stmt->execute();

            $id = (int) $this->conn->lastInsertId();
            $this->replaceCategories($id, $categoryIds);

            $this->conn->commit();

            return $id;
        } catch (Throwable $e) {
            $this->conn->rollBack();
            throw $e;
        }
    }

    /**
     * Полностью изменяет камеру. Если передан $categoryIds, связи с категориями пересобираются.
     * Всё выполняется в одной транзакции.
     */
    public function update(int $id, array $data, ?array $categoryIds): bool
    {
        $set = implode(', ', array_map(static fn (string $c): string => "{$c} = :{$c}", self::WRITABLE));

        $this->conn->beginTransaction();
        try {
            $stmt = $this->conn->prepare("UPDATE {$this->table} SET {$set} WHERE id = :id");
            $this->bindAll($stmt, $this->fieldParams($data) + [':id' => $id]);
            $stmt->execute();

            if ($categoryIds !== null) {
                $this->replaceCategories($id, $categoryIds);
            }

            $this->conn->commit();

            return true;
        } catch (Throwable $e) {
            $this->conn->rollBack();
            throw $e;
        }
    }

    /** Удаляет камеру. Связи с категориями и избранное удаляются каскадом (ON DELETE CASCADE). */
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

    /** Заменяет категории камеры: удаляет старые связи и вставляет новые (в транзакции). */
    public function setCategories(int $cameraId, array $categoryIds): void
    {
        $ownTransaction = !$this->conn->inTransaction();
        if ($ownTransaction) {
            $this->conn->beginTransaction();
        }

        try {
            $this->replaceCategories($cameraId, $categoryIds);
            if ($ownTransaction) {
                $this->conn->commit();
            }
        } catch (Throwable $e) {
            if ($ownTransaction) {
                $this->conn->rollBack();
            }
            throw $e;
        }
    }

    /** Экранирует символы шаблона LIKE (% и _), чтобы они искались как обычные символы. */
    public static function escapeLike(string $value): string
    {
        // Символ экранирования "!" задан явно (ESCAPE '!'), так результат не зависит от sql_mode
        return strtr($value, ['!' => '!!', '%' => '!%', '_' => '!_']);
    }

    // --- Вспомогательные методы -----------------------------------------------------------

    /** Условие WHERE и параметры для фильтров списка. */
    private function buildWhere(array $filters, bool $includeHidden): array
    {
        $conditions = [];
        $params     = [];

        if (!$includeHidden) {
            $conditions[] = 'c.is_public = 1';
        }

        if (isset($filters['search'])) {
            $like = '%' . self::escapeLike((string) $filters['search']) . '%';
            // С настоящими подготовленными запросами одно имя параметра нельзя использовать дважды
            $conditions[] = "(c.title LIKE :search_title ESCAPE '!' OR c.address LIKE :search_address ESCAPE '!')";
            $params[':search_title']   = $like;
            $params[':search_address'] = $like;
        }

        if (isset($filters['district_id'])) {
            $conditions[] = 'c.district_id = :district_id';
            $params[':district_id'] = (int) $filters['district_id'];
        }

        if (isset($filters['category_id'])) {
            $conditions[] = "EXISTS (SELECT 1 FROM {$this->categoriesTable} AS f
                                     WHERE f.camera_id = c.id AND f.category_id = :category_id)";
            $params[':category_id'] = (int) $filters['category_id'];
        }

        if (isset($filters['status'])) {
            $conditions[] = 'c.status = :status';
            $params[':status'] = (string) $filters['status'];
        }

        $where = $conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions);

        return [$where, $params];
    }

    /** Удаляет старые связи камеры и вставляет новые (вызывается внутри транзакции). */
    private function replaceCategories(int $cameraId, array $categoryIds): void
    {
        $delete = $this->conn->prepare("DELETE FROM {$this->categoriesTable} WHERE camera_id = :camera_id");
        $delete->bindValue(':camera_id', $cameraId, PDO::PARAM_INT);
        $delete->execute();

        if ($categoryIds === []) {
            return;
        }

        $insert = $this->conn->prepare(
            "INSERT INTO {$this->categoriesTable} (camera_id, category_id) VALUES (:camera_id, :category_id)"
        );
        foreach (array_unique(array_map('intval', $categoryIds)) as $categoryId) {
            $insert->bindValue(':camera_id', $cameraId, PDO::PARAM_INT);
            $insert->bindValue(':category_id', $categoryId, PDO::PARAM_INT);
            $insert->execute();
        }
    }

    /** Параметры для записываемых полей: [':title' => ..., ...]. */
    private function fieldParams(array $data): array
    {
        $params = [];
        foreach (self::WRITABLE as $column) {
            if (!array_key_exists($column, $data)) {
                throw new InvalidArgumentException("Нет значения для поля {$column}");
            }
            $params[':' . $column] = $data[$column];
        }

        return $params;
    }

    /** Привязывает параметры с типом по значению: int, null или строка. */
    private function bindAll(PDOStatement $stmt, array $params): void
    {
        foreach ($params as $name => $value) {
            $type = match (true) {
                is_int($value)  => PDO::PARAM_INT,
                is_bool($value) => PDO::PARAM_BOOL,
                $value === null => PDO::PARAM_NULL,
                default         => PDO::PARAM_STR,
            };
            $stmt->bindValue($name, is_float($value) ? (string) $value : $value, $type);
        }
    }

    /**
     * Добавляет к строкам камер их категории. Категории загружаются одним запросом
     * и собираются в PHP-массивы (без склейки JSON в SQL).
     */
    private function withCategories(array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $ids          = array_map(static fn (array $row): int => (int) $row['id'], $rows);
        $placeholders = implode(', ', array_fill(0, count($ids), '?'));

        $stmt = $this->conn->prepare(
            "SELECT cc.camera_id, cat.id, cat.name, cat.slug
             FROM {$this->categoriesTable} AS cc
             JOIN {$this->categoryTable} AS cat ON cat.id = cc.category_id
             WHERE cc.camera_id IN ({$placeholders})
             ORDER BY cat.name"
        );
        foreach ($ids as $i => $id) {
            $stmt->bindValue($i + 1, $id, PDO::PARAM_INT);
        }
        $stmt->execute();

        $byCamera = [];
        foreach ($stmt->fetchAll() as $link) {
            $byCamera[(int) $link['camera_id']][] = [
                'id'   => (int) $link['id'],
                'name' => $link['name'],
                'slug' => $link['slug'],
            ];
        }

        return array_map(
            fn (array $row): array => $this->format($row, $byCamera[(int) $row['id']] ?? []),
            $rows
        );
    }

    /** Строка БД в ответ API: типы приводятся, район вложенный, категории списком. */
    private function format(array $row, array $categories): array
    {
        return [
            'id'           => (int) $row['id'],
            'title'        => $row['title'],
            'address'      => $row['address'],
            'latitude'     => $row['latitude'] === null ? null : (float) $row['latitude'],
            'longitude'    => $row['longitude'] === null ? null : (float) $row['longitude'],
            'district'     => ['id' => (int) $row['district_id'], 'name' => $row['district_name']],
            'status'       => $row['status'],
            'camera_type'  => $row['camera_type'],
            'resolution'   => $row['resolution'],
            'installed_at' => $row['installed_at'],
            'is_public'    => (bool) $row['is_public'],
            'stream_url'   => $row['stream_url'],
            'description'  => $row['description'],
            'categories'   => $categories,
            'created_by'   => $row['created_by'] === null ? null : (int) $row['created_by'],
            'created_at'   => $row['created_at'],
            'updated_at'   => $row['updated_at'],
        ];
    }
}
