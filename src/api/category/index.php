<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/bootstrap.php';

// Коллекция категорий: GET — список, POST — создание
switch (Request::method()) {
    case 'GET':
        // TODO (фаза 6): список категорий; доступен всем
        Response::error('Not implemented', 501);

    case 'POST':
        // TODO (фаза 6): создание категории, только администратор; 409 при повторе name или slug
        Response::error('Not implemented', 501);

    default:
        Response::methodNotAllowed(['GET', 'POST']);
}
