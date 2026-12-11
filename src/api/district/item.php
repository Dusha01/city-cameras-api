<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/bootstrap.php';

// Один район (?id=N): GET — чтение (с камерами района), PUT — изменение, DELETE — удаление
switch (Request::method()) {
    case 'GET':
        // TODO (фаза 6): район и его камеры; 404, если не найден
        Response::error('Not implemented', 501);

    case 'PUT':
        // TODO (фаза 6): изменение района, только администратор
        Response::error('Not implemented', 501);

    case 'DELETE':
        // TODO (фаза 6): удаление района, только администратор; 409, если в районе есть камеры
        Response::error('Not implemented', 501);

    default:
        Response::methodNotAllowed(['GET', 'PUT', 'DELETE']);
}
