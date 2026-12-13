<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/bootstrap.php';

// Выход: POST /api/auth/logout.php
switch (Request::method()) {
    case 'POST':
        Auth::requireLogin();
        Auth::logout();

        Response::json(['message' => 'Выход выполнен']);

    default:
        Response::methodNotAllowed(['POST']);
}
