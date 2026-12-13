<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/bootstrap.php';

// Одна камера (?id=N): GET — чтение, PUT — полное изменение, DELETE — удаление
switch (Request::method()) {
    case 'GET':
        // Служебная камера для посетителей выглядит как несуществующая (404)
        $record = (new Camera(db()))->readOne(Request::id(), Auth::isAdmin());

        if ($record === null) {
            Response::error('Камера не найдена', 404);
        }

        Response::json($record);

    case 'PUT':
        Auth::requireAdmin();
        $id     = Request::id();
        $camera = new Camera(db());

        if (!$camera->exists($id)) {
            Response::error('Камера не найдена', 404);
        }

        // PUT — полное обновление: все обязательные поля и category_ids должны быть в теле
        [$data, $categoryIds] = CameraInput::fromRequest(true);

        try {
            $camera->update($id, $data, $categoryIds);
        } catch (PDOException $e) {
            if (!isForeignKeyError($e)) {
                throw $e;
            }
            Response::error('Связанная запись не найдена', 400);
        }

        Response::json(['message' => 'Камера изменена', 'record' => $camera->readOne($id)]);

    case 'DELETE':
        Auth::requireAdmin();

        // Связи с категориями и избранное удаляются каскадом (ON DELETE CASCADE)
        if (!(new Camera(db()))->delete(Request::id())) {
            Response::error('Камера не найдена', 404);
        }

        Response::json(['message' => 'Камера удалена']);

    default:
        Response::methodNotAllowed(['GET', 'PUT', 'DELETE']);
}
