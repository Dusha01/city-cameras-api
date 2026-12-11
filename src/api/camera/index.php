<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/bootstrap.php';

// Коллекция камер: GET — список, POST — создание
switch (Request::method()) {
    case 'GET':
        // TODO (фаза 5): список камер с поиском, фильтрами (district_id, category_id, status) и пагинацией; доступен всем
        Response::error('Not implemented', 501);

    case 'POST':
        // TODO (фаза 5): создание камеры с category_ids, только администратор: Auth::requireAdmin(); ответ 201
        Response::error('Not implemented', 501);

    default:
        Response::methodNotAllowed(['GET', 'POST']);
}
