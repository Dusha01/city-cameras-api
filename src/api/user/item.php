<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/bootstrap.php';

// Один пользователь (?id=N): GET — чтение, PUT — смена роли, DELETE — удаление (все только для администратора)
switch (Request::method()) {
    case 'GET':
        // TODO (фаза 7): данные пользователя без password_hash
        Response::error('Not implemented', 501);

    case 'PUT':
        // TODO (фаза 7): смена роли
        Response::error('Not implemented', 501);

    case 'DELETE':
        // TODO (фаза 7): удаление пользователя
        Response::error('Not implemented', 501);

    default:
        Response::methodNotAllowed(['GET', 'PUT', 'DELETE']);
}
