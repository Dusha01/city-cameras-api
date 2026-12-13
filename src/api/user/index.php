<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/bootstrap.php';

// Коллекция пользователей: GET — список (администратор), POST — регистрация (всем)
switch (Request::method()) {
    case 'GET':
        Auth::requireAdmin();
        $page    = Request::page();
        $perPage = Request::perPage();
        $user    = new User(db());

        Response::json([
            'records' => $user->read($page, $perPage),
            'paging'  => Pagination::build($page, $perPage, $user->count()),
        ]);

    case 'POST':
        // Регистрация всегда создаёт роль user; поле role из тела игнорируется
        $clean = Validator::validateOrFail(Request::json(), [
            'username' => User::USERNAME_RULES,
            'password' => User::PASSWORD_RULES,
        ]);

        $user = new User(db());
        if ($user->usernameExists($clean['username'])) {
            Response::error('Логин уже занят', 409, ['username' => 'Логин уже занят']);
        }

        try {
            $id = $user->create($clean['username'], $clean['password']);
        } catch (PDOException $e) {
            if (!isDuplicateKeyError($e)) {
                throw $e;
            }
            Response::error('Логин уже занят', 409, ['username' => 'Логин уже занят']);
        }

        Response::created(
            ['message' => 'Пользователь зарегистрирован', 'record' => $user->readOne($id)],
            apiUrl('user/item.php?id=' . $id)
        );

    default:
        Response::methodNotAllowed(['GET', 'POST']);
}
