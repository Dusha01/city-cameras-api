<?php
declare(strict_types=1);

/**
 * Подключение к базе данных.
 *
 * Параметры берутся из переменных окружения контейнера (см. docker-compose.yml):
 * DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASSWORD (DB_PORT необязательна, по умолчанию 3306).
 * Паролей в коде нет, поэтому файл можно безопасно отправлять в архив и в git.
 */
class Database
{
    /**
     * Создаёт новое подключение PDO.
     *
     * При ошибке выбрасывает исключение с нейтральным текстом. Исходная причина
     * сохраняется внутри исключения: её запишет в лог обработчик из bootstrap.php.
     * Клиенту API текст ошибки БД никогда не показывается (чек-лист, пункт 3).
     *
     * @throws RuntimeException
     */
    public function getConnection(): PDO
    {
        $host     = $this->env('DB_HOST');
        $port     = $this->env('DB_PORT', '3306');
        $name     = $this->env('DB_NAME');
        $user     = $this->env('DB_USER');
        $password = $this->env('DB_PASSWORD');

        // Кодировку указываем прямо в DSN, отдельный "SET NAMES" не нужен
        $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";

        try {
            return new PDO($dsn, $user, $password, [
                // Ошибки SQL превращаются в исключения PDOException
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                // Строки результата возвращаются как ассоциативные массивы
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                // Настоящие подготовленные запросы на стороне сервера MySQL (защита от SQL-инъекций)
                PDO::ATTR_EMULATE_PREPARES   => false,
                // Не ждать подключения дольше 5 секунд
                PDO::ATTR_TIMEOUT            => 5,
            ]);
        } catch (PDOException $e) {
            throw new RuntimeException('Не удалось подключиться к базе данных', 0, $e);
        }
    }

    /**
     * Читает переменную окружения. Если её нет и значения по умолчанию тоже нет,
     * выбрасывает исключение (в тексте только имя переменной, не значение).
     */
    private function env(string $name, ?string $default = null): string
    {
        $value = getenv($name);

        if ($value === false || $value === '') {
            if ($default !== null) {
                return $default;
            }
            throw new RuntimeException("Не задана переменная окружения {$name}");
        }

        return $value;
    }
}
