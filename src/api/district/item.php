<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/../core/DictionaryHelpers.php';

// Одна запись (?id=N): GET — чтение вместе с камерами (постранично), PUT — изменение, DELETE — удаление
switch (Request::method()) {
    case 'GET':
        $includeHidden = Auth::isAdmin();
        $model = new District(db());

        $record = $model->readOne(Request::id(), $includeHidden);

        if ($record === null) {
            Response::error('Район не найден', 404);
        }

        $page    = Request::page();
        $perPage = Request::perPage();
        $cameras = $model->readCameras($record['id'], $page, $perPage, $includeHidden);

        $record['cameras'] = [
            'records' => $cameras['records'],
            'paging'  => Pagination::build($page, $perPage, $cameras['total']),
        ];

        Response::json($record);

    case 'PUT':
        Auth::requireAdmin();
        $id    = Request::id();
        $model = new District(db());

        if (!$model->exists($id)) {
            Response::error('Район не найден', 404);
        }

        $data   = districtInput();
        $errors = districtConflicts($model, $data, $id);
        if ($errors !== []) {
            Response::error('Район с таким названием уже существует', 409, $errors);
        }

        try {
            $model->update($id, $data);
        } catch (PDOException $e) {
            if (!isDuplicateKeyError($e)) {
                throw $e;
            }
            Response::error('Район с таким названием уже существует', 409);
        }

        Response::json(['message' => 'Район изменён', 'record' => $model->readOne($id)]);

    case 'DELETE':
        Auth::requireAdmin();
        $id    = Request::id();
        $model = new District(db());

        if (!$model->exists($id)) {
            Response::error('Район не найден', 404);
        }
        // В БД стоит ON DELETE RESTRICT: район с камерами удалить нельзя
        if ($model->hasCameras($id)) {
            Response::error('В районе есть камеры: сначала удалите их или перенесите в другой район', 409);
        }

        try {
            $model->delete($id);
        } catch (PDOException $e) {
            // Камеру добавили в район между проверкой и удалением
            if (!isForeignKeyError($e)) {
                throw $e;
            }
            Response::error('В районе есть камеры', 409);
        }

        Response::json(['message' => 'Район удалён']);

    default:
        Response::methodNotAllowed(['GET', 'PUT', 'DELETE']);
}
