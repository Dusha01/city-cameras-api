<?php
declare(strict_types=1);

/**
 * Модель: Районы города.
 *
 * Весь SQL районов находится здесь и выполняется только через подготовленные запросы.
 */
class District
{
    /** Правила проверки тела запроса (POST и PUT: полное описание района) */
    public const RULES = [
        'name'        => ['required', 'string', 'max:100'],
        'description' => ['nullable', 'string', 'max:2000'],
    ];

    private PDO $conn;
    private string $table = 'gubchenko_districts';
    private string $camerasTable = 'gubchenko_cameras';

    public function __construct(PDO $conn)
    {
        $this->conn = $conn;
    }

    /** Все районы с числом камер (для посетителей считаются только публичные камеры). */
    public function read(bool $includeHidden = true): array
    {
        $stmt = $this->conn->prepare(
            $this->selectSql($includeHidden) . ' GROUP BY d.id, d.name, d.description ORDER BY d.id'
        );
        $stmt->execute();

        return array_map(fn (array $row): array => $this->format($row), $stmt->fetchAll());
    }

    public function readOne(int $id, bool $includeHidden = true): ?array
    {
        $stmt = $this->conn->prepare(
            $this->selectSql($includeHidden) . ' WHERE d.id = :id GROUP BY d.id, d.name, d.description'
        );
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch();

        return $row === false ? null : $this->format($row);
    }

    public function create(array $data): int
    {
        $stmt = $this->conn->prepare(
            "INSERT INTO {$this->table} (name, description) VALUES (:name, :description)"
        );
        $stmt->bindValue(':name', $data['name']);
        $stmt->bindValue(':description', $data['description'], $data['description'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->execute();

        return (int) $this->conn->lastInsertId();
    }

    public function update(int $id, array $data): bool
    {
        $stmt = $this->conn->prepare(
            "UPDATE {$this->table} SET name = :name, description = :description WHERE id = :id"
        );
        $stmt->bindValue(':name', $data['name']);
        $stmt->bindValue(':description', $data['description'], $data['description'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);

        return $stmt->execute();
    }

    /** Удаляет район. Если в нём есть камеры, БД не даст удалить (ON DELETE RESTRICT). */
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

    /** Занято ли название (кроме района $exceptId). Сравнение без учёта регистра, как у уникального ключа. */
    public function nameExists(string $name, ?int $exceptId = null): bool
    {
        $stmt = $this->conn->prepare("SELECT 1 FROM {$this->table} WHERE name = :name AND id <> :except_id LIMIT 1");
        $stmt->bindValue(':name', $name);
        $stmt->bindValue(':except_id', $exceptId ?? 0, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchColumn() !== false;
    }

    /** Есть ли в районе камеры (включая служебные). */
    public function hasCameras(int $id): bool
    {
        $stmt = $this->conn->prepare("SELECT 1 FROM {$this->camerasTable} WHERE district_id = :id LIMIT 1");
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchColumn() !== false;
    }

    /** Камеры района одной страницы: ['records' => [...], 'total' => N]. */
    public function readCameras(int $id, int $page, int $perPage, bool $includeHidden): array
    {
        $camera  = new Camera($this->conn);
        $filters = ['district_id' => $id];

        return [
            'records' => $camera->read($filters, $page, $perPage, $includeHidden),
            'total'   => $camera->count($filters, $includeHidden),
        ];
    }

    private function selectSql(bool $includeHidden): string
    {
        $visibility = $includeHidden ? '' : ' AND c.is_public = 1';

        return "SELECT d.id, d.name, d.description, COUNT(c.id) AS cameras_count
                FROM {$this->table} AS d
                LEFT JOIN {$this->camerasTable} AS c ON c.district_id = d.id{$visibility}";
    }

    private function format(array $row): array
    {
        return [
            'id'            => (int) $row['id'],
            'name'          => $row['name'],
            'description'   => $row['description'],
            'cameras_count' => (int) $row['cameras_count'],
        ];
    }
}
