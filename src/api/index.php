<?php
declare(strict_types=1);

require_once __DIR__ . '/core/bootstrap.php';

// Корень API: GET /api/ возвращает сведения о сервисе и проверяет подключение к БД
if (Request::method() !== 'GET') {
    Response::methodNotAllowed(['GET']);
}

// Базовый адрес API определяем автоматически (обычно это /api)
$base = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/api/index.php'), '/');

// Проверка БД простейшим запросом. Причину ошибки клиенту не показываем, только в лог.
try {
    db()->query('SELECT 1')->fetchColumn();
    $dbStatus = 'ok';
} catch (Throwable $e) {
    logException($e);
    $dbStatus = 'error';
}

Response::json([
    'name'      => 'City Cameras API',
    'version'   => '1.0.0',
    'status'    => $dbStatus === 'ok' ? 'ok' : 'degraded',
    'db'        => $dbStatus,
    'resources' => [
        'camera'   => $base . '/camera/',
        'category' => $base . '/category/',
        'district' => $base . '/district/',
        'user'     => $base . '/user/',
        'auth'     => [
            'login'  => $base . '/auth/login.php',
            'logout' => $base . '/auth/logout.php',
            'check'  => $base . '/auth/check.php',
        ],
    ],
], $dbStatus === 'ok' ? 200 : 503);
