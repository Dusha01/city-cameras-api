<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/bootstrap.php';

// Одна категория (?id=N): GET — чтение (с камерами категории), PUT — изменение, DELETE — удаление
switch (Request::method()) {
    case 'GET':
        // TODO (фаза 6): категория и её камеры; 404, если не найдена
        Response::error('Not implemented', 501);

    case 'PUT':
        // TODO (фаза 6): изменение категории, только администратор
        Response::error('Not implemented', 501);

    case 'DELETE':
        // TODO (фаза 6): удаление категории, только администратор
        Response::error('Not implemented', 501);

    default:
        Response::methodNotAllowed(['GET', 'PUT', 'DELETE']);
}
