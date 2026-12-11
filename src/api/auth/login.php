<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/bootstrap.php';

// Вход: POST /api/auth/login.php с JSON {"username": "...", "password": "..."}
switch (Request::method()) {
    case 'POST':
        // TODO (фаза 7): проверка логина и пароля (User::findByUsername, password_verify), затем Auth::login($user); 401 при неверных данных; ограничить число попыток входа
        Response::error('Not implemented', 501);

    default:
        Response::methodNotAllowed(['POST']);
}
