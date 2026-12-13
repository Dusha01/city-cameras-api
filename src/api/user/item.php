<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/bootstrap.php';

// Один пользователь (?id=N): GET — чтение, PUT — смена роли, DELETE — удаление (всё только для администратора)
switch (Request::method()) {
    case 'GET':
        Auth::requireAdmin();
        $record = (new User(db()))->readOne(Request::id());

        if ($record === null) {
            Response::error('Пользователь не найден', 404);
        }

        Response::json($record);

    case 'PUT':
        $admin = Auth::requireAdmin();
        $id    = Request::id();
        $user  = new User(db());

        if (!$user->exists($id)) {
            Response::error('Пользователь не найден', 404);
        }

        $clean = Validator::validateOrFail(Request::json(), [
            'role' => ['required', 'enum:' . implode(',', User::ROLES)],
        ]);

        // Администратор не может сам себя лишить прав: иначе можно остаться без администраторов
        if ($id === $admin['id'] && $clean['role'] !== 'admin') {
            Response::error('Нельзя снять роль администратора с самого себя', 409);
        }

        $user->updateRole($id, $clean['role']);

        Response::json(['message' => 'Роль пользователя изменена', 'record' => $user->readOne($id)]);

    case 'DELETE':
        $admin = Auth::requireAdmin();
        $id    = Request::id();

        if ($id === $admin['id']) {
            Response::error('Нельзя удалить собственную учётную запись', 409);
        }

        if (!(new User(db()))->delete($id)) {
            Response::error('Пользователь не найден', 404);
        }

        Response::json(['message' => 'Пользователь удалён']);

    default:
        Response::methodNotAllowed(['GET', 'PUT', 'DELETE']);
}
