<?php
declare(strict_types=1);

/**
 * Чтение данных запроса: HTTP-метод, тело JSON, параметры адреса (?id=5&page=2).
 *
 * Если данные неверные, методы сами отвечают клиенту ошибкой через Response,
 * поэтому в эндпоинтах не нужно проверять результат на false или null.
 */
final class Request
{
    /** Максимальный размер тела запроса, 1 МБ (для API камер этого более чем достаточно) */
    private const MAX_BODY_BYTES = 1024 * 1024;

    /** Наибольший допустимый номер страницы (защита от переполнения OFFSET) */
    private const MAX_PAGE = 100000;

    /** Разобранное тело запроса (php://input можно прочитать один раз, поэтому кешируем) */
    private static ?array $json = null;

    /** HTTP-метод запроса в верхнем регистре: GET, POST, PUT, DELETE... */
    public static function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    /**
     * Тело запроса как массив. Ответы-ошибки:
     *   415: заголовок Content-Type не application/json;
     *   413: тело слишком большое;
     *   400: тело пустое, JSON битый или это не JSON-объект.
     *
     * Требование Content-Type: application/json заодно защищает от подделки запросов
     * с чужих сайтов (CSRF): обычная HTML-форма не может отправить такой заголовок.
     */
    public static function json(): array
    {
        if (self::$json !== null) {
            return self::$json;
        }

        $type = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
        if ($type !== 'application/json') {
            Response::error('Ожидается заголовок Content-Type: application/json', 415);
        }

        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            Response::error('Тело запроса пустое', 400);
        }
        if (strlen($raw) > self::MAX_BODY_BYTES) {
            Response::error('Тело запроса слишком большое', 413);
        }

        try {
            $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            // Битый JSON: json_decode без THROW вернул бы null (чек-лист, пункт 8)
            Response::error('Некорректный JSON в теле запроса', 400);
        }

        // Допускаем только объект {...}; число, строка или список [...] не подходят
        if (!is_array($data) || ($data !== [] && array_is_list($data))) {
            Response::error('Ожидается JSON-объект', 400);
        }

        return self::$json = $data;
    }

    /**
     * Положительное целое число из параметра адреса.
     * Параметра нет или он пустой: вернёт $default. Значение неверное: ответ 400.
     */
    public static function queryInt(string $name, ?int $default = null): ?int
    {
        $value = $_GET[$name] ?? null;

        if ($value === null || $value === '') {
            return $default;
        }

        $number = is_string($value)
            ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false; // массив вида ?id[]=1 не подходит

        if ($number === false) {
            Response::error("Параметр «{$name}» должен быть положительным целым числом", 400);
        }

        return $number;
    }

    /**
     * Строка из параметра адреса без пробелов по краям (для поиска и фильтров).
     * Параметра нет или он пустой: вернёт $default. Слишком длинная строка: ответ 400.
     */
    public static function queryString(string $name, ?string $default = null, int $maxLength = 255): ?string
    {
        $value = $_GET[$name] ?? null;

        if ($value === null) {
            return $default;
        }
        if (!is_string($value)) {
            Response::error("Параметр «{$name}» должен быть строкой", 400);
        }

        $value = trim($value);

        if ($value === '') {
            return $default;
        }
        if (mb_strlen($value) > $maxLength) {
            Response::error("Параметр «{$name}» не длиннее {$maxLength} символов", 400);
        }

        return $value;
    }

    /**
     * Значение параметра из заданного списка (например, status=active).
     * Параметра нет: null. Значение не из списка: ответ 400.
     *
     * @param string[] $allowed
     */
    public static function queryEnum(string $name, array $allowed): ?string
    {
        $value = self::queryString($name);

        if ($value !== null && !in_array($value, $allowed, true)) {
            Response::error("Параметр «{$name}» допускает значения: " . implode(', ', $allowed), 400);
        }

        return $value;
    }

    /** Идентификатор ресурса из ?id=. Обязателен: нет или неверный id даёт ответ 400. */
    public static function id(): int
    {
        $id = self::queryInt('id');

        if ($id === null) {
            Response::error('Не указан параметр «id»', 400);
        }

        return $id;
    }

    /** Номер страницы из ?page= (по умолчанию 1). Нуль, минус, текст или слишком большое число дают 400. */
    public static function page(): int
    {
        $page = self::queryInt('page', 1);

        if ($page > self::MAX_PAGE) {
            Response::error('Параметр «page» не больше ' . self::MAX_PAGE, 400);
        }

        return $page;
    }

    /** Размер страницы из ?per_page= (по умолчанию 10, не больше $max). */
    public static function perPage(int $default = 10, int $max = 50): int
    {
        $perPage = self::queryInt('per_page', $default);

        if ($perPage > $max) {
            Response::error("Параметр «per_page» не больше {$max}", 400);
        }

        return $perPage;
    }

    /** IP-адрес клиента. Заголовку X-Forwarded-For не доверяем: его легко подделать. */
    public static function clientIp(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    }
}
