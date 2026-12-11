<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/bootstrap.php';

// Одна камера (?id=N): GET — чтение, PUT — изменение, DELETE — удаление
switch (Request::method()) {
    case 'GET':
        // TODO (фаза 5): камера с районом и категориями; 404, если не найдена; доступно всем
        Response::error('Not implemented', 501);

    case 'PUT':
        // TODO (фаза 5): изменение камеры, только администратор
        Response::error('Not implemented', 501);

    case 'DELETE':
        // TODO (фаза 5): удаление камеры, только администратор
        Response::error('Not implemented', 501);

    default:
        Response::methodNotAllowed(['GET', 'PUT', 'DELETE']);
}
