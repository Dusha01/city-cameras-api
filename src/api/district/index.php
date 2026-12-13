<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/../core/DictionaryHelpers.php';

// Коллекция: GET — список с числом камер (доступен всем), POST — создание (администратор)
switch (Request::method()) {
    case 'GET':
        Response::json(['records' => (new District(db()))->read(Auth::isAdmin())]);

    case 'POST':
        Auth::requireAdmin();
        $model = new District(db());
        $data  = districtInput();

        $errors = districtConflicts($model, $data);
        if ($errors !== []) {
            Response::error('Район с таким названием уже существует', 409, $errors);
        }

        try {
            $id = $model->create($data);
        } catch (PDOException $e) {
            // Параллельный запрос успел занять то же значение: уникальный ключ БД
            if (!isDuplicateKeyError($e)) {
                throw $e;
            }
            Response::error('Район с таким названием уже существует', 409);
        }

        Response::created(
            ['message' => 'Район создан', 'record' => $model->readOne($id)],
            apiUrl('district/item.php?id=' . $id)
        );

    default:
        Response::methodNotAllowed(['GET', 'POST']);
}
