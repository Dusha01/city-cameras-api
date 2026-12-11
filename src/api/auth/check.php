<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/bootstrap.php';

// Проверка сессии: GET /api/auth/check.php
// Возвращает текущего пользователя или {"authenticated": false}. Модели не нужны.
if (Request::method() !== 'GET') {
    Response::methodNotAllowed(['GET']);
}

$user = Auth::user();

if ($user === null) {
    Response::json(['authenticated' => false]);
}

Response::json(['authenticated' => true, 'user' => $user]);
