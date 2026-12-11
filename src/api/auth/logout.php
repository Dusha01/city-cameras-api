<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/bootstrap.php';

// Выход: POST /api/auth/logout.php
switch (Request::method()) {
    case 'POST':
        // TODO (фаза 7): Auth::logout() и ответ 200
        Response::error('Not implemented', 501);

    default:
        Response::methodNotAllowed(['POST']);
}
