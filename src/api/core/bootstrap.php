<?php
declare(strict_types=1);

/**
 * Общая начальная настройка API. Каждый эндпоинт начинается со строки:
 *   require_once __DIR__ . '/../core/bootstrap.php';
 *
 * Здесь подключаются классы ядра, задаются заголовки, обработка ошибок,
 * функция db() для доступа к базе данных и автозагрузка моделей.
 */

// --- Ошибки: на экран не выводим, пишем в лог (чек-лист, пункт 3) -----------------------
ini_set('display_errors', '0');
// Не добавлять аргументы функций в трассировку: так пароль БД не попадёт в лог
ini_set('zend.exception_ignore_args', '1');
error_reporting(E_ALL);

// --- Подключение ядра -------------------------------------------------------------------
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/Response.php';
require_once __DIR__ . '/Request.php';
require_once __DIR__ . '/Validator.php';
require_once __DIR__ . '/Auth.php';

// --- Заголовки ответа -------------------------------------------------------------------
header('Content-Type: application/json; charset=UTF-8');
// Браузер не должен угадывать тип содержимого
header('X-Content-Type-Options: nosniff');
// Ответы API зависят от сессии, поэтому их нельзя кешировать
header('Cache-Control: no-store');
header_remove('X-Powered-By');

// CORS: заголовки Access-Control-* намеренно НЕ отправляются. Сайт и API находятся на
// одном адресе (same-origin), и браузер сам разрешает такие запросы. Заголовок
// "Access-Control-Allow-Origin: *" в связке с cookie-сессиями использовать нельзя.
// Если фронтенд появится на другом адресе, нужно добавить проверку по списку разрешённых
// адресов (чек-лист, пункт 4).

// --- Обработка ошибок -------------------------------------------------------------------

// Предупреждения и уведомления PHP превращаем в исключения, чтобы они не ломали JSON
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false; // ошибка подавлена оператором @
    }
    if ($severity & (E_DEPRECATED | E_USER_DEPRECATED)) {
        error_log("[api] Deprecated: {$message} in {$file}:{$line}");
        return true;
    }

    throw new ErrorException($message, 0, $severity, $file, $line);
});

/**
 * Записывает исключение в лог (stderr контейнера, см. docker logs).
 * Вместе с исключением пишется его первопричина, например настоящая ошибка подключения к БД.
 */
function logException(Throwable $e): void
{
    error_log(sprintf(
        "[api] %s: %s in %s:%d\n%s",
        get_class($e),
        $e->getMessage(),
        $e->getFile(),
        $e->getLine(),
        $e->getTraceAsString()
    ));

    if ($e->getPrevious() !== null) {
        error_log(sprintf('[api] Причина: %s: %s', get_class($e->getPrevious()), $e->getPrevious()->getMessage()));
    }
}

// Любое необработанное исключение: подробности в лог, клиенту нейтральный ответ 500
set_exception_handler(static function (Throwable $e): void {
    logException($e);

    if (headers_sent()) {
        exit(1);
    }

    Response::error('Внутренняя ошибка сервера', 500);
});

// --- Доступ к базе данных ---------------------------------------------------------------

/**
 * Возвращает подключение PDO. Подключение создаётся один раз за запрос
 * и только при первом вызове, так что эндпоинтам без БД оно не нужно.
 */
function db(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $pdo = (new Database())->getConnection();
    }

    return $pdo;
}

// --- Автозагрузка моделей ---------------------------------------------------------------

// new Camera(db()) сам подключит файл api/objects/Camera.php, include вручную не нужен
spl_autoload_register(static function (string $class): void {
    // Только буквы в имени класса: так нельзя подставить путь вроде ../../файл
    if (preg_match('/^[A-Za-z]+$/', $class) !== 1) {
        return;
    }

    $file = __DIR__ . '/../objects/' . $class . '.php';

    if (is_file($file)) {
        require_once $file;
    }
});
