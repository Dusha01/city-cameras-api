<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/../core/DictionaryHelpers.php';

// Одна запись (?id=N): GET — чтение вместе с камерами (постранично), PUT — изменение, DELETE — удаление
switch (Request::method()) {
    case 'GET':
        $includeHidden = Auth::isAdmin();
        $model = new Category(db());

        // Категорию можно запросить по id или по slug: item.php?id=2 или item.php?slug=parking
        $slug   = Request::queryString('slug', null, 100);
        $record = $slug !== null ? $model->readBySlug($slug, $includeHidden) : $model->readOne(Request::id(), $includeHidden);

        if ($record === null) {
            Response::error('Категория не найдена', 404);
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
        $model = new Category(db());

        if (!$model->exists($id)) {
            Response::error('Категория не найдена', 404);
        }

        $data   = categoryInput();
        $errors = categoryConflicts($model, $data, $id);
        if ($errors !== []) {
            Response::error('Категория с таким названием или slug уже существует', 409, $errors);
        }

        try {
            $model->update($id, $data);
        } catch (PDOException $e) {
            if (!isDuplicateKeyError($e)) {
                throw $e;
            }
            Response::error('Категория с таким названием или slug уже существует', 409);
        }

        Response::json(['message' => 'Категория изменена', 'record' => $model->readOne($id)]);

    case 'DELETE':
        Auth::requireAdmin();
        $id    = Request::id();
        $model = new Category(db());

        // Связи с камерами удаляются каскадом (ON DELETE CASCADE), сами камеры остаются
        if (!$model->delete($id)) {
            Response::error('Категория не найдена', 404);
        }

        Response::json(['message' => 'Категория удалена']);

    default:
        Response::methodNotAllowed(['GET', 'PUT', 'DELETE']);
}
