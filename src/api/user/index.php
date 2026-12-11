<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/bootstrap.php';

// Коллекция пользователей: GET — список (администратор), POST — регистрация (всем)
switch (Request::method()) {
    case 'GET':
        // TODO (фаза 7): список пользователей, только администратор
        Response::error('Not implemented', 501);

    case 'POST':
        // TODO (фаза 7): регистрация нового пользователя с ролью user; 409, если логин занят; ответ 201
        Response::error('Not implemented', 501);

    default:
        Response::methodNotAllowed(['GET', 'POST']);
}
