<?php
declare(strict_types=1);

/**
 * Модель: Категории камер.
 *
 * Весь SQL категорий находится здесь и выполняется только через подготовленные запросы.
 */
class Category
{
    /** Правила проверки тела запроса (POST и PUT: полное описание категории) */
    public const RULES = [
        'name'        => ['required', 'string', 'max:100'],
        'slug'        => ['required', 'string', 'max:100', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
        'description' => ['nullable', 'string', 'max:2000'],
    ];

    private PDO $conn;
    private string $table = 'gubchenko_categories';
    private string $linkTable = 'gubchenko_camera_categories';
    private string $camerasTable = 'gubchenko_cameras';

    public function __construct(PDO $conn)
    {
        $this->conn = $conn;
    }

    /** Все категории с числом камер (для посетителей считаются только публичные камеры). */
    public function read(bool $includeHidden = true): array
    {
        $stmt = $this->conn->prepare(
            $this->selectSql($includeHidden) . ' GROUP BY cat.id, cat.name, cat.slug, cat.description ORDER BY cat.id'
        );
        $stmt->execute();

        return array_map(fn (array $row): array => $this->format($row), $stmt->fetchAll());
    }

    public function readOne(int $id, bool $includeHidden = true): ?array
    {
        $stmt = $this->conn->prepare(
            $this->selectSql($includeHidden) . ' WHERE cat.id = :id GROUP BY cat.id, cat.name, cat.slug, cat.description'
        );
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch();

        return $row === false ? null : $this->format($row);
    }

    public function readBySlug(string $slug, bool $includeHidden = true): ?array
    {
        $stmt = $this->conn->prepare(
            $this->selectSql($includeHidden) . ' WHERE cat.slug = :slug GROUP BY cat.id, cat.name, cat.slug, cat.description'
        );
        $stmt->bindValue(':slug', $slug);
        $stmt->execute();

        $row = $stmt->fetch();

        return $row === false ? null : $this->format($row);
    }

    public function create(array $data): int
    {
        $stmt = $this->conn->prepare(
            "INSERT INTO {$this->table} (name, slug, description) VALUES (:name, :slug, :description)"
        );
        $this->bindData($stmt, $data);
        $stmt->execute();

        return (int) $this->conn->lastInsertId();
    }

    public function update(int $id, array $data): bool
    {
        $stmt = $this->conn->prepare(
            "UPDATE {$this->table} SET name = :name, slug = :slug, description = :description WHERE id = :id"
        );
        $this->bindData($stmt, $data);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);

        return $stmt->execute();
    }

    /** Удаляет категорию. Её связи с камерами удаляются каскадом, сами камеры остаются. */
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

    public function nameExists(string $name, ?int $exceptId = null): bool
    {
        return $this->valueExists('name', $name, $exceptId);
    }

    public function slugExists(string $slug, ?int $exceptId = null): bool
    {
        return $this->valueExists('slug', $slug, $exceptId);
    }

    /** Существуют ли все категории из списка (пустой список считается допустимым). */
    public function allExist(array $ids): bool
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return true;
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $stmt = $this->conn->prepare("SELECT COUNT(*) FROM {$this->table} WHERE id IN ({$placeholders})");
        foreach ($ids as $i => $id) {
            $stmt->bindValue($i + 1, $id, PDO::PARAM_INT);
        }
        $stmt->execute();

        return (int) $stmt->fetchColumn() === count($ids);
    }

    /** Камеры категории одной страницы: ['records' => [...], 'total' => N]. */
    public function readCameras(int $id, int $page, int $perPage, bool $includeHidden): array
    {
        $camera  = new Camera($this->conn);
        $filters = ['category_id' => $id];

        return [
            'records' => $camera->read($filters, $page, $perPage, $includeHidden),
            'total'   => $camera->count($filters, $includeHidden),
        ];
    }

    /** Есть ли значение в столбце name или slug (столбец выбирается из белого списка). */
    private function valueExists(string $column, string $value, ?int $exceptId): bool
    {
        if (!in_array($column, ['name', 'slug'], true)) {
            throw new InvalidArgumentException("Недопустимый столбец {$column}");
        }

        $stmt = $this->conn->prepare(
            "SELECT 1 FROM {$this->table} WHERE {$column} = :value AND id <> :except_id LIMIT 1"
        );
        $stmt->bindValue(':value', $value);
        $stmt->bindValue(':except_id', $exceptId ?? 0, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchColumn() !== false;
    }

    private function bindData(PDOStatement $stmt, array $data): void
    {
        $stmt->bindValue(':name', $data['name']);
        $stmt->bindValue(':slug', $data['slug']);
        $stmt->bindValue(':description', $data['description'], $data['description'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    }

    private function selectSql(bool $includeHidden): string
    {
        $visibility = $includeHidden ? '' : ' AND c.is_public = 1';

        return "SELECT cat.id, cat.name, cat.slug, cat.description, COUNT(c.id) AS cameras_count
                FROM {$this->table} AS cat
                LEFT JOIN {$this->linkTable} AS cc ON cc.category_id = cat.id
                LEFT JOIN {$this->camerasTable} AS c ON c.id = cc.camera_id{$visibility}";
    }

    private function format(array $row): array
    {
        return [
            'id'            => (int) $row['id'],
            'name'          => $row['name'],
            'slug'          => $row['slug'],
            'description'   => $row['description'],
            'cameras_count' => (int) $row['cameras_count'],
        ];
    }
}
